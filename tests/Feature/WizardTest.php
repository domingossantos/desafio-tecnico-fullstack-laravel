<?php

namespace Tests\Feature;

use App\Enums\ReimbursementStatus;
use App\Jobs\ProcessReimbursement;
use App\Livewire\ReimbursementWizard;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class WizardTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    private function expense(string $receipt, string $amount = '150,00'): array
    {
        return [
            'key' => $receipt, 'category' => 'Transporte', 'description' => 'Táxi',
            'expense_date' => '2026-01-10', 'amount' => $amount, 'receipt_number' => $receipt, 'notes' => '',
        ];
    }

    private function identified()
    {
        return Livewire::test(ReimbursementWizard::class)
            ->set('form.cpf', '529.982.247-25')
            ->set('form.department', 'TI')
            ->set('form.justification', 'Reunião com cliente')
            ->call('next');
    }

    public function test_nao_avanca_com_identificacao_invalida(): void
    {
        Livewire::test(ReimbursementWizard::class)
            ->set('form.cpf', '123')
            ->set('form.email', 'x')
            ->call('next')
            ->assertHasErrors(['form.cpf', 'form.email', 'form.department', 'form.justification'])
            ->assertSet('step', 1);

        $this->assertDatabaseCount('reimbursements', 0);
    }

    public function test_nao_avanca_sem_despesa_ou_com_valor_invalido(): void
    {
        $this->identified()
            ->set('expenses', [])
            ->call('next')
            ->assertHasErrors('expenses')
            ->set('expenses', [$this->expense('A', '1,999')])
            ->call('next')
            ->assertHasErrors('expenses.0.amount')
            ->assertSet('step', 2);
    }

    public function test_cadastra_varias_despesas_e_envia_para_a_fila(): void
    {
        Queue::fake();

        $this->identified()
            ->set('expenses', [$this->expense('A'), $this->expense('B', '700,00')])
            ->assertSee('R$ 850,00')
            ->call('next')
            ->assertSet('step', 3)
            ->call('submit')
            ->assertHasNoErrors();

        $reimbursement = Reimbursement::sole();
        $this->assertSame(ReimbursementStatus::Pending, $reimbursement->status);
        $this->assertSame(85000, $reimbursement->total_cents);
        $this->assertCount(2, $reimbursement->expenses);
        Queue::assertPushed(ProcessReimbursement::class, 1);
    }

    public function test_salva_e_retoma_rascunho(): void
    {
        Livewire::test(ReimbursementWizard::class)
            ->set('form.department', 'Compras')
            ->call('saveDraft')
            ->assertHasNoErrors();

        $draft = Reimbursement::sole();
        $this->assertTrue($draft->isDraft());

        Livewire::test(ReimbursementWizard::class, ['reimbursement' => $draft])
            ->assertSet('form.department', 'Compras')
            ->assertSet('step', 1);
    }

    public function test_preserva_dados_ao_voltar(): void
    {
        $this->identified()
            ->set('expenses', [$this->expense('A')])
            ->call('back')
            ->assertSet('form.department', 'TI')
            ->call('next')
            ->assertSet('expenses.0.receipt_number', 'A');
    }

    public function test_solicitacao_incompleta_nao_e_enviada(): void
    {
        Queue::fake();

        Livewire::test(ReimbursementWizard::class)->call('submit');

        $this->assertDatabaseCount('reimbursements', 0);
        Queue::assertNothingPushed();
    }
}
