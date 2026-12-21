<?php

namespace Tests\Feature;

use App\DTOs\ReimbursementDTO;
use App\Enums\AttemptStatus;
use App\Enums\ExpenseStatus;
use App\Enums\RequestStatus;
use App\DTOs\ExpenseAnalysisDTO;
use App\Jobs\ProcessReimbursementJob;
use App\Models\Department;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use App\Services\Contracts\ReimbursementServiceInterface;
use App\Services\Implementation\ExpenseAnalyzerService;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ReimbursementTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Department $department;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->department = Department::create(['name' => 'TI']);
        $this->actingAs($this->user);
    }

    // ---------------------------------------------------------------- helpers

    private function createDraft(array $data = []): int
    {
        $response = $this->postJson('/reimbursements', $data + [
            'department_id' => $this->department->id,
            'justification' => 'Viagem a trabalho',
        ]);
        $response->assertCreated();

        return $response->json('id');
    }

    private function addExpense(int $requestId, array $overrides = [])
    {
        return $this->postJson('/expenses', array_merge([
            'reimbursement_request_id' => $requestId,
            'category' => 'Alimentação',
            'description' => 'Almoço com cliente',
            'expense_date' => now()->subDay()->toDateString(),
            'amount' => '100.00',
            'receipt_number' => uniqid('NF'),
        ], $overrides));
    }

    /** Cria um rascunho com as despesas informadas (valores) e envia. */
    private function submitted(array $amounts = ['100.00']): int
    {
        $id = $this->createDraft();
        foreach ($amounts as $amount) {
            $this->addExpense($id, ['amount' => $amount])->assertCreated();
        }
        $this->postJson("/reimbursements/{$id}/submit")->assertStatus(202);

        return $id;
    }

    /** Executa o Job como o worker faria. */
    private function runJob(int $id): void
    {
        app()->call([new ProcessReimbursementJob($id), 'handle']);
    }

    // ------------------------------------------------- validação dos dados

    public function test_rascunho_vazio_e_aceito(): void
    {
        $response = $this->postJson('/reimbursements', []);

        $response->assertCreated();
        $this->assertDatabaseHas('reimbursement_requests', [
            'id' => $response->json('id'),
            'user_id' => $this->user->id,
            'status' => 'draft',
        ]);
    }

    public function test_nao_envia_solicitacao_incompleta(): void
    {
        $id = $this->postJson('/reimbursements', [])->json('id');

        $this->postJson("/reimbursements/{$id}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['department_id', 'justification', 'expenses']);

        $this->assertDatabaseHas('reimbursement_requests', ['id' => $id, 'status' => 'draft']);
    }

    public function test_nao_envia_solicitacao_sem_despesas(): void
    {
        Queue::fake();
        $id = $this->createDraft();

        $this->postJson("/reimbursements/{$id}/submit")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['expenses']);

        Queue::assertNothingPushed();
    }

    public function test_despesa_exige_os_campos_obrigatorios(): void
    {
        $id = $this->createDraft();

        $this->postJson('/expenses', ['reimbursement_request_id' => $id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['category', 'description', 'expense_date', 'amount', 'receipt_number']);
    }

    public function test_despesa_exige_valor_positivo_com_ate_duas_casas(): void
    {
        $id = $this->createDraft();

        foreach (['-5', '0', '10.999', 'abc'] as $amount) {
            $this->addExpense($id, ['amount' => $amount])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['amount']);
        }

        $this->addExpense($id, ['amount' => '10.99'])->assertCreated();
    }

    public function test_regras_de_reprovacao_nao_impedem_o_cadastro_nem_o_envio(): void
    {
        Queue::fake();
        $id = $this->createDraft();

        // valor > 500, data futura e comprovante repetido são regras da ANÁLISE (RF04)
        $this->addExpense($id, ['amount' => '900.00', 'expense_date' => now()->addDays(10)->toDateString(), 'receipt_number' => 'DUP'])->assertCreated();
        $this->addExpense($id, ['receipt_number' => 'DUP'])->assertCreated();

        $this->postJson("/reimbursements/{$id}/submit")->assertStatus(202);
    }

    // ------------------------------------ cadastro com múltiplas despesas

    public function test_cadastra_solicitacao_com_multiplas_despesas(): void
    {
        $id = $this->createDraft();
        $this->addExpense($id, ['amount' => '150.00'])->assertCreated();
        $this->addExpense($id, ['amount' => '250.00'])->assertCreated();
        $this->addExpense($id, ['amount' => '75.50'])->assertCreated();

        $this->assertDatabaseCount('expenses', 3);
        $this->getJson("/expenses?reimbursement_request_id={$id}")->assertOk()->assertJsonCount(3);

        Queue::fake();
        $this->postJson("/reimbursements/{$id}/submit")
            ->assertStatus(202)
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('total_requested', '475.50');
    }

    // ---------------------------------------- persistência e retomada de rascunho

    public function test_salva_e_retoma_rascunho_incompleto(): void
    {
        // etapa 1 incompleta: só a justificativa
        $id = $this->postJson('/reimbursements', ['justification' => 'Em andamento'])->json('id');

        // "sai da aplicação" e volta: nova consulta como o mesmo usuário
        $this->flushSession();
        $this->actingAs($this->user);

        $this->getJson("/reimbursements/{$id}")
            ->assertOk()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('justification', 'Em andamento')
            ->assertJsonPath('department_id', null);

        // continua de onde parou
        $this->putJson("/reimbursements/{$id}", ['department_id' => $this->department->id])->assertOk();
        $this->addExpense($id)->assertCreated();

        $this->assertDatabaseHas('reimbursement_requests', [
            'id' => $id,
            'status' => 'draft',
            'department_id' => $this->department->id,
            'justification' => 'Em andamento',
        ]);
        $this->getJson('/reimbursements?status=draft')->assertOk()->assertJsonCount(1);
    }

    // --------------------------------------------------- envio para a fila

    public function test_envio_despacha_o_job_sem_processar_na_requisicao(): void
    {
        Queue::fake();
        $id = $this->createDraft();
        $this->addExpense($id, ['amount' => '100.00'])->assertCreated();

        $this->postJson("/reimbursements/{$id}/submit")
            ->assertStatus(202)
            ->assertJsonPath('status', 'pending');

        Queue::assertPushed(ProcessReimbursementJob::class, fn ($job) => $job->reimbursementId === $id);
        $this->assertDatabaseHas('reimbursement_requests', [
            'id' => $id,
            'status' => 'pending',
            'processed_at' => null,
        ]);
        $this->assertDatabaseCount('processing_attempts', 0); // nada rodou ainda: só o worker processa
    }

    public function test_impede_envio_duplicado(): void
    {
        Queue::fake();
        $id = $this->submitted();

        $this->postJson("/reimbursements/{$id}/submit")->assertStatus(409);

        Queue::assertPushed(ProcessReimbursementJob::class, 1);
    }

    public function test_impede_alteracao_apos_o_envio(): void
    {
        Queue::fake();
        $id = $this->submitted();
        $expenseId = \App\Models\Expense::first()->id;

        $this->putJson("/reimbursements/{$id}", ['justification' => 'mudou'])->assertStatus(409);
        $this->deleteJson("/reimbursements/{$id}")->assertStatus(409);
        $this->addExpense($id)->assertStatus(409);
        $this->putJson("/expenses/{$expenseId}", ['category' => 'Material'])->assertStatus(409);
        $this->deleteJson("/expenses/{$expenseId}")->assertStatus(409);
    }

    public function test_solicitacao_nao_troca_de_dono_nem_recebe_resultado_manual(): void
    {
        $id = $this->createDraft();
        $other = User::factory()->create();

        foreach ([['user_id' => $other->id], ['status' => 'processed'], ['total_approved' => '999.00']] as $data) {
            // recusado pelo UpdateReimbursementRequest (422)
            $this->putJson("/reimbursements/{$id}", $data)->assertStatus(422);
        }

        $this->assertDatabaseHas('reimbursement_requests', ['id' => $id, 'user_id' => $this->user->id, 'status' => 'draft']);
    }

    public function test_valor_acima_do_limite_da_coluna_e_recusado_com_422(): void
    {
        $id = $this->createDraft();

        $this->addExpense($id, ['amount' => '99999999999999'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount']);
    }

    public function test_filtros_vazios_da_listagem_sao_ignorados(): void
    {
        $this->createDraft();

        $this->getJson('/reimbursements?status=&department_id=&perPage=')->assertOk();
        $this->getJson('/expenses?reimbursement_request_id=')->assertStatus(422)->assertJsonValidationErrors(['reimbursement_request_id']);
    }

    public function test_data_futura_considera_o_dia_do_usuario_no_fuso_do_brasil(): void
    {
        $this->assertSame('America/Sao_Paulo', config('app.timezone'));

        // 20/12 às 22h em Brasília já é 21/12 em UTC: despesa de "amanhã" (21/12) é data futura.
        Carbon::setTestNow(Carbon::create(2026, 12, 21, 1, 0, 0, 'UTC')->setTimezone(config('app.timezone')));
        Queue::fake();

        $id = $this->createDraft();
        $amanha = $this->addExpense($id, ['expense_date' => '2026-12-21'])->assertCreated()->json('id');
        $hoje = $this->addExpense($id, ['expense_date' => '2026-12-20'])->assertCreated()->json('id');
        $this->postJson("/reimbursements/{$id}/submit")->assertStatus(202);
        $this->runJob($id);

        $this->assertSame(['future_date'], Expense::find($amanha)->rejection_reasons);
        $this->assertSame(ExpenseStatus::APPROVED, Expense::find($hoje)->status);

        Carbon::setTestNow();
    }

    public function test_seeders_populam_o_banco_de_demonstracao(): void
    {
        $this->seed();
        $this->seed(); // idempotente: rodar de novo não duplica

        $this->assertTrue(User::where('email', 'admin@example.com')->exists(), 'usuário do painel Horizon');
        $this->assertSame(1, User::where('email', 'admin@example.com')->count());
        $ana = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame(5, ReimbursementRequest::whereIn('user_id', User::whereIn('email', ['ana@example.com', 'bruno@example.com'])->pluck('id'))->count());

        // exemplo do README: 1350 / 650 / 700, 3 aprovadas e 1 reprovada
        $exemplo = ReimbursementRequest::where('user_id', $ana->id)->where('status', RequestStatus::PROCESSED)->firstOrFail();
        $this->assertSame(['1350.00', '650.00', '700.00', 3, 1], [
            $exemplo->total_requested, $exemplo->total_approved, $exemplo->total_rejected,
            $exemplo->approved_count, $exemplo->rejected_count,
        ]);
    }

    // ----------------------------- regras de negócio e cálculo dos totais

    public function test_processamento_aplica_as_regras_e_calcula_os_totais_do_readme(): void
    {
        Queue::fake();
        $id = $this->submitted(['150.00', '250.00', '700.00', '250.00']);

        $this->runJob($id);

        $request = ReimbursementRequest::with('expenses')->find($id);
        $this->assertSame(RequestStatus::PROCESSED, $request->status);
        $this->assertSame('1350.00', $request->total_requested);
        $this->assertSame('650.00', $request->total_approved);
        $this->assertSame('700.00', $request->total_rejected);
        $this->assertSame(3, $request->approved_count);
        $this->assertSame(1, $request->rejected_count);
        $this->assertNotNull($request->processed_at);

        $rejected = $request->expenses->firstWhere('amount', '700.00');
        $this->assertSame(ExpenseStatus::REJECTED, $rejected->status);
        $this->assertSame(['amount_exceeded'], $rejected->rejection_reasons);
        $this->assertSame(3, $request->expenses->where('status', ExpenseStatus::APPROVED)->count());
    }

    public function test_processamento_reprova_por_data_futura_e_comprovante_duplicado(): void
    {
        Queue::fake();
        $id = $this->createDraft();
        $this->addExpense($id, ['receipt_number' => 'DUP'])->assertCreated();
        $this->addExpense($id, ['receipt_number' => 'DUP'])->assertCreated();
        $this->addExpense($id, ['receipt_number' => 'FUT', 'expense_date' => now()->addDays(3)->toDateString()])->assertCreated();
        $this->addExpense($id, ['receipt_number' => 'OK'])->assertCreated();
        $this->postJson("/reimbursements/{$id}/submit")->assertStatus(202);

        $this->runJob($id);

        $reasons = ReimbursementRequest::find($id)->expenses->map(fn ($e) => [$e->receipt_number, $e->status->value, $e->rejection_reasons]);

        $this->assertSame(2, $reasons->where(0, 'DUP')->where(1, 'rejected')->count());
        $this->assertSame(['duplicate_receipt'], $reasons->firstWhere(0, 'DUP')[2]);
        $this->assertSame(['future_date'], $reasons->firstWhere(0, 'FUT')[2]);
        $this->assertSame('approved', $reasons->firstWhere(0, 'OK')[1]);
    }

    // ----------------------------- prevenção de processamento duplicado

    public function test_repetir_o_job_nao_duplica_resultado_nem_tentativa(): void
    {
        Queue::fake();
        $id = $this->submitted(['100.00', '600.00']);

        $this->runJob($id);
        $snapshot = fn () => ReimbursementRequest::find($id)->only(["total_requested", "total_approved", "total_rejected"])
            + ["processed_at" => ReimbursementRequest::find($id)->processed_at->toDateTimeString()];
        $first = $snapshot();

        $this->runJob($id);
        $this->runJob($id);

        $this->assertSame($first, $snapshot());
        $this->assertSame(1, ProcessingAttempt::where('reimbursement_request_id', $id)->count());
    }

    public function test_job_ignora_solicitacao_que_outro_worker_ja_reservou(): void
    {
        Queue::fake();
        $id = $this->submitted();
        ReimbursementRequest::whereKey($id)->update(['status' => 'processing']); // outro worker em execução

        $this->runJob($id);

        $this->assertSame(0, ProcessingAttempt::where('reimbursement_request_id', $id)->count());
        $this->assertDatabaseHas('reimbursement_requests', ['id' => $id, 'status' => 'processing']);
    }

    // ------------------------------------------- restrições de acesso

    public function test_exige_autenticacao(): void
    {
        auth()->forgetGuards();
        $this->flushSession();

        $this->getJson('/reimbursements')->assertUnauthorized();
        $this->postJson('/reimbursements', [])->assertUnauthorized();
        $this->postJson('/expenses', [])->assertUnauthorized();
    }

    public function test_usuario_nao_acessa_solicitacao_nem_despesa_de_outro(): void
    {
        Queue::fake();
        $id = $this->createDraft();
        $expenseId = $this->addExpense($id)->json('id');
        $submittedId = $this->submitted();

        $this->actingAs(User::factory()->create());

        $this->getJson("/reimbursements/{$id}")->assertNotFound();
        $this->putJson("/reimbursements/{$id}", ['justification' => 'invasão'])->assertNotFound();
        $this->deleteJson("/reimbursements/{$id}")->assertNotFound();
        $this->postJson("/reimbursements/{$id}/submit")->assertNotFound();
        $this->postJson("/reimbursements/{$submittedId}/reprocess")->assertNotFound();

        $this->getJson("/expenses/{$expenseId}")->assertNotFound();
        $this->putJson("/expenses/{$expenseId}", ['category' => 'Material'])->assertNotFound();
        $this->deleteJson("/expenses/{$expenseId}")->assertNotFound();
        $this->addExpense($id)->assertNotFound();
        $this->getJson("/expenses?reimbursement_request_id={$id}")->assertNotFound();

        // a listagem mostra só as próprias solicitações
        $this->getJson('/reimbursements')->assertOk()->assertJsonCount(0);

        $this->assertDatabaseHas('reimbursement_requests', ['id' => $id, 'justification' => 'Viagem a trabalho']);
    }

    // -------------------------------------------- respostas para a interface

    public function test_criar_devolve_os_defaults_do_banco(): void
    {
        $this->postJson('/reimbursements', [])
            ->assertCreated()
            ->assertJsonPath('status', 'draft')
            ->assertJsonPath('total_requested', '0.00');

        $id = $this->createDraft();
        $this->addExpense($id)->assertCreated()->assertJsonPath('status', 'pending');
    }

    public function test_detalhes_trazem_o_historico_de_tentativas_em_ordem(): void
    {
        Queue::fake();
        $id = $this->submitted(['100.00']);
        $this->getJson("/reimbursements/{$id}")->assertOk()->assertJsonPath('attempts', []);

        $this->app->bind(ExpenseAnalyzerService::class, fn () => new class extends ExpenseAnalyzerService {
            public function analyze(iterable $expenses, CarbonInterface $processedAt): ExpenseAnalysisDTO
            {
                throw new RuntimeException('erro técnico');
            }
        });
        try {
            app()->call([new ProcessReimbursementJob($id), 'handle']);
        } catch (RuntimeException) {
        }
        $this->app->bind(ExpenseAnalyzerService::class, fn () => new ExpenseAnalyzerService());
        $this->runJob($id);

        $response = $this->getJson("/reimbursements/{$id}")->assertOk()
            ->assertJsonCount(2, 'attempts')
            ->assertJsonPath('attempts.0.attempt', 1)
            ->assertJsonPath('attempts.0.status', 'failed')
            ->assertJsonPath('attempts.0.error_message', 'erro técnico')
            ->assertJsonPath('attempts.1.attempt', 2)
            ->assertJsonPath('attempts.1.status', 'succeeded');
        $this->assertNotNull($response->json('attempts.1.finished_at'));
    }

    public function test_job_e_resolvido_pelo_container_como_no_worker(): void
    {
        $id = $this->createDraft();
        $this->addExpense($id)->assertCreated();
        $this->postJson("/reimbursements/{$id}/submit")->assertStatus(202);

        // o worker não injeta a classe concreta: ele resolve as dependências do handle() pelo container
        app()->call([new ProcessReimbursementJob($id), 'handle']);

        $this->assertDatabaseHas('reimbursement_requests', ['id' => $id, 'status' => 'processed']);
    }

    // ----------------------------------------------- validação por etapa do wizard

    public function test_etapa_1_exige_departamento_e_justificativa_salvos(): void
    {
        $id = $this->postJson('/reimbursements', [])->json('id');

        $this->postJson("/reimbursements/{$id}/steps/1")
            ->assertStatus(422)
            ->assertJsonValidationErrors(['department_id', 'justification']);

        $this->putJson("/reimbursements/{$id}", ['department_id' => $this->department->id, 'justification' => 'Viagem'])->assertOk();
        $this->postJson("/reimbursements/{$id}/steps/1")->assertOk();
    }

    public function test_etapa_2_exige_pelo_menos_uma_despesa_valida(): void
    {
        $id = $this->createDraft();

        $this->postJson("/reimbursements/{$id}/steps/2")->assertStatus(422)->assertJsonValidationErrors(['expenses']);

        $this->addExpense($id)->assertCreated();
        $this->postJson("/reimbursements/{$id}/steps/2")->assertOk();
    }

    public function test_etapa_2_nao_cobra_os_dados_da_etapa_1(): void
    {
        $id = $this->postJson('/reimbursements', [])->json('id');
        $this->addExpense($id)->assertCreated();

        $this->postJson("/reimbursements/{$id}/steps/2")->assertOk();
        $this->postJson("/reimbursements/{$id}/steps/3")->assertStatus(422)->assertJsonValidationErrors(['department_id', 'justification']);
    }

    public function test_etapa_nao_altera_nada_e_respeita_acesso_e_estado(): void
    {
        Queue::fake();
        $id = $this->createDraft();
        $this->addExpense($id)->assertCreated();

        $this->postJson("/reimbursements/{$id}/steps/3")->assertOk();
        $this->assertDatabaseHas('reimbursement_requests', ['id' => $id, 'status' => 'draft']);
        Queue::assertNothingPushed();

        $this->postJson("/reimbursements/{$id}/steps/4")->assertNotFound();

        $this->postJson("/reimbursements/{$id}/submit")->assertStatus(202);
        $this->postJson("/reimbursements/{$id}/steps/1")->assertStatus(409);

        $this->actingAs(User::factory()->create());
        $this->postJson("/reimbursements/{$id}/steps/1")->assertNotFound();
    }

    // -------------------------------------- falha técnica e reprocessamento

    public function test_falha_tecnica_registra_tentativas_e_permite_reprocessar(): void
    {
        Queue::fake();
        $id = $this->submitted(['100.00', '600.00']);

        // analisador quebra: erro técnico, não despesa reprovada
        $this->app->bind(ExpenseAnalyzerService::class, fn () => new class extends ExpenseAnalyzerService {
            public function analyze(iterable $expenses, CarbonInterface $processedAt): ExpenseAnalysisDTO
            {
                throw new RuntimeException('falha técnica simulada');
            }
        });

        $job = new ProcessReimbursementJob($id);
        for ($attempt = 1; $attempt <= $job->tries; $attempt++) {
            try {
                app()->call([$job, 'handle']);
                $this->fail('O Job deveria lançar a exceção.');
            } catch (RuntimeException) {
                // volta para a fila de tentativas
                $this->assertSame(RequestStatus::PENDING, ReimbursementRequest::find($id)->status);
            }
        }
        $job->failed(new RuntimeException('falha técnica simulada')); // o Laravel chama ao esgotar as tentativas

        $request = ReimbursementRequest::find($id);
        $this->assertSame(RequestStatus::FAILED, $request->status);
        $this->assertSame(3, $request->attempts()->where('status', AttemptStatus::Failed->value)->count());
        $this->assertSame('falha técnica simulada', $request->attempts()->first()->error_message);
        $this->assertNull($request->total_approved, 'rollback: nenhum resultado parcial gravado');
        $this->assertSame(0, $request->expenses()->where('status', '!=', 'pending')->count());

        // Falha definitiva não permite editar...
        $this->putJson("/reimbursements/{$id}", ['justification' => 'x'])->assertStatus(409);

        // ...mas permite reprocessar manualmente
        $this->postJson("/reimbursements/{$id}/reprocess")
            ->assertStatus(202)
            ->assertJsonPath('status', 'pending');
        Queue::assertPushed(ProcessReimbursementJob::class, 2); // envio + reprocesso

        $this->app->bind(ExpenseAnalyzerService::class, fn () => new ExpenseAnalyzerService()); // problema técnico resolvido
        $this->runJob($id);

        $request = ReimbursementRequest::find($id);
        $this->assertSame(RequestStatus::PROCESSED, $request->status);
        $this->assertSame('100.00', $request->total_approved);
        $this->assertSame(4, $request->attempts()->count());
        $this->assertSame(AttemptStatus::Succeeded, $request->attempts()->reorder('attempt', 'desc')->first()->status);
    }

    public function test_so_reprocessa_solicitacao_com_falha(): void
    {
        Queue::fake();
        $id = $this->submitted(); // pending

        $this->postJson("/reimbursements/{$id}/reprocess")->assertStatus(409);

        $this->runJob($id); // processed
        $this->postJson("/reimbursements/{$id}/reprocess")->assertStatus(409);

        Queue::assertPushed(ProcessReimbursementJob::class, 1);
    }
}
