<?php

namespace Tests\Feature;

use App\Actions\ReprocessReimbursement;
use App\Actions\SubmitReimbursement;
use App\Enums\ReimbursementStatus;
use App\Jobs\ProcessReimbursement;
use App\Models\Expense;
use App\Models\Reimbursement;
use App\Services\ReimbursementProcessor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProcessingTest extends TestCase
{
    use RefreshDatabase;

    private function reimbursement(array $amounts = [15000, 25000, 70000, 25000]): Reimbursement
    {
        $reimbursement = Reimbursement::factory()->create();

        foreach ($amounts as $amount) {
            Expense::factory()->for($reimbursement)->create(['amount_cents' => $amount]);
        }

        return $reimbursement;
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['--once' => true, '--sleep' => 0]);
    }

    public function test_envio_grava_job_e_worker_processa(): void
    {
        $r = $this->reimbursement();

        $this->assertTrue(app(SubmitReimbursement::class)->handle($r));
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame(ReimbursementStatus::Pending, $r->fresh()->status);

        $this->work();
        $r->refresh();

        $this->assertSame(ReimbursementStatus::Processed, $r->status);
        $this->assertSame(135000, $r->total_cents);
        $this->assertSame(65000, $r->approved_cents);
        $this->assertSame(70000, $r->rejected_cents);
        $this->assertSame(3, $r->approved_count);
        $this->assertSame(1, $r->rejected_count);
        $this->assertNotNull($r->processed_at);
    }

    public function test_envio_duplicado_gera_um_unico_job(): void
    {
        $r = $this->reimbursement();
        $submit = app(SubmitReimbursement::class);

        $this->assertTrue($submit->handle($r));
        $this->assertFalse($submit->handle($r));
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_envio_sem_despesas_e_recusado(): void
    {
        Queue::fake();
        $r = $this->reimbursement([]);

        try {
            app(SubmitReimbursement::class)->handle($r);
            $this->fail('Deveria ter falhado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('expenses', $e->errors());
        }

        $this->assertTrue($r->fresh()->isDraft());
        Queue::assertNothingPushed();
    }

    public function test_job_repetido_nao_reprocessa(): void
    {
        Queue::fake();
        $r = $this->reimbursement();
        app(SubmitReimbursement::class)->handle($r);
        $job = new ProcessReimbursement($r->id, $r->fresh()->run_uuid);

        app()->call([$job, 'handle']);
        $processedAt = $r->fresh()->processed_at;

        $this->travel(1)->minutes();
        app()->call([$job, 'handle']);

        $this->assertDatabaseCount('processing_attempts', 1);
        $this->assertEquals($processedAt, $r->fresh()->processed_at);
    }

    public function test_execucao_interrompida_e_recuperada(): void
    {
        Queue::fake();
        $r = $this->reimbursement();
        app(SubmitReimbursement::class)->handle($r);
        $runUuid = $r->fresh()->run_uuid;

        // Simula um worker que morreu depois de assumir a solicitação.
        $r->refresh()->forceFill(['status' => 'processing'])->save();
        $r->attempts()->create([
            'attempt_number' => 1, 'run_uuid' => $runUuid, 'token' => (string) str()->uuid(),
            'status' => 'running', 'started_at' => now(),
        ]);

        app(ReimbursementProcessor::class)->process($r->id, $runUuid);

        $this->assertSame(ReimbursementStatus::Processed, $r->fresh()->status);
        $this->assertSame(['failed', 'succeeded'], $r->attempts()->pluck('status')->all());
    }

    public function test_falha_tecnica_faz_rollback_e_permite_reprocessar(): void
    {
        config(['reimbursements.simulate_failure' => true]);
        $r = $this->reimbursement();
        app(SubmitReimbursement::class)->handle($r);

        foreach (range(1, 3) as $attempt) {
            $this->work();
            $this->travel(20)->seconds(); // vence o backoff
        }

        $r->refresh();
        $this->assertSame(ReimbursementStatus::Failed, $r->status);
        $this->assertSame(3, $r->attempts()->where('status', 'failed')->count());
        $this->assertSame(0, $r->expenses()->whereNotNull('result')->count());
        $this->assertNull($r->approved_cents);
        $this->assertSame(1, DB::table('failed_jobs')->count());

        $oldRun = $r->run_uuid;
        config(['reimbursements.simulate_failure' => false]);

        $this->assertTrue(app(ReprocessReimbursement::class)->handle($r));

        // Um job antigo que reapareça não tem efeito.
        app(ReimbursementProcessor::class)->process($r->id, $oldRun);
        $this->assertSame(ReimbursementStatus::Pending, $r->fresh()->status);

        $this->work();
        $this->assertSame(ReimbursementStatus::Processed, $r->fresh()->status);
    }
}
