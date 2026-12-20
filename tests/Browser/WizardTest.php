<?php

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('fluxo do wizard: validação, máscaras, salvamento automático, retomada de etapa e envio', function () {
    $user = User::factory()->create([
        'name' => 'Ana Teste',
        'email' => 'ana@example.com',
    ]);

    $this->actingAs($user);

    $page = visit(route('reimbursement-requests.create', [], false));

    $page->assertPathIs('/reimbursement-requests/create')
        ->assertSee('Nova solicitação')
        ->assertSee('Campos obrigatórios')
        ->assertValue('#requester_name', 'Ana Teste')
        ->assertValue('#email', 'ana@example.com')
        ->assertScript("document.querySelector('label[for=cpf]').textContent.includes('*')")
        ->assertScript("document.querySelector('label[for=justification]').textContent.includes('*')")
        ->click('Avançar')
        ->assertSee('O campo CPF é obrigatório.')
        ->assertSee('O campo departamento é obrigatório.')
        ->assertSee('O campo justificativa é obrigatório.')
        ->fill('#cpf', '52998224725')
        ->assertValue('#cpf', '529.982.247-25')
        ->fill('#department', 'Financeiro')
        ->fill('#justification', 'Viagem a trabalho para reunião comercial.')
        ->click('Avançar')
        ->assertSee('Despesa 1');

    $draft = ReimbursementRequest::query()
        ->where('user_id', $user->uuid)
        ->firstOrFail();

    expect(ReimbursementRequest::query()->where('user_id', $user->uuid)->count())->toBe(1)
        ->and($draft->status)->toBe(RequestStatus::Draft)
        ->and($draft->expenses()->count())->toBe(0);

    $page->assertPathIs("/reimbursement-requests/{$draft->uuid}/edit")
        ->assertQueryStringHas('step', '2')
        ->click('Revisar')
        ->assertSee('Adicione pelo menos uma despesa para continuar.')
        ->click('#expense-expense-initial-0-category')
        ->assertVisible('[role="option"]:has-text("Alimentação")')
        ->click('[role="option"]:has-text("Alimentação")')
        ->assertSee('Alimentação')
        ->fill('[name="expenses[0][description]"]', 'Almoço em viagem')
        ->fill('[name="expenses[0][spent_on]"]', '01122026')
        ->assertValue('[name="expenses[0][spent_on]"]', '01/12/2026')
        ->assertVisible('[aria-label="Selecionar data"]')
        ->fill('[name="expenses[0][amount]"]', '15000')
        ->assertValue('[name="expenses[0][amount]"]', '150,00')
        ->assertSee('150,00')
        ->fill('[name="expenses[0][receipt_number]"]', 'REC-E2E-001')
        ->fill('[name="expenses[0][notes]"]', 'Observação E2E')
        ->click('Revisar')
        ->assertSee('Confira os dados do solicitante.')
        ->assertSee('529.982.247-25')
        ->assertSee('Almoço em viagem')
        ->assertSee('01/12/2026')
        ->assertSee('REC-E2E-001')
        ->assertSee('Observação E2E')
        ->assertScript("document.body.textContent.includes('150,00')")
        ->assertPathIs("/reimbursement-requests/{$draft->uuid}/edit")
        ->assertQueryStringHas('step', '3');

    $updatedDraft = $draft->fresh();

    expect(ReimbursementRequest::query()->where('user_id', $user->uuid)->count())->toBe(1)
        ->and($updatedDraft->status)->toBe(RequestStatus::Draft)
        ->and($updatedDraft->expenses()->count())->toBe(1)
        ->and($updatedDraft->total_requested_cents)->toBe(15000);

    $page->click('Salvar rascunho')
        ->assertSee('Rascunho atualizado com sucesso.')
        ->assertPathIs("/reimbursement-requests/{$draft->uuid}/edit")
        ->assertQueryStringHas('step', '3');

    expect(ReimbursementRequest::query()->where('user_id', $user->uuid)->count())->toBe(1);

    $page = visit("/reimbursement-requests/{$draft->uuid}/edit?step=3");

    $page->assertSee('Editar rascunho')
        ->assertSee('Confira os dados do solicitante.')
        ->assertSee('529.982.247-25')
        ->assertSee('Almoço em viagem')
        ->assertSee('150,00')
        ->click('Enviar para processamento')
        ->assertSee('Confirmar envio?')
        ->click('Confirmar e enviar')
        ->assertPathIs("/reimbursement-requests/{$draft->uuid}")
        ->assertSee('Solicitação enviada para processamento.')
        ->assertSee('Aguardando processamento')
        ->assertSee('Processamento em andamento')
        ->assertAttribute('[data-slot="polling-indicator"]', 'data-active', 'true');

    $submitted = $draft->fresh();

    expect($submitted->status)->toBe(RequestStatus::Pending)
        ->and($submitted->protocol)->not->toBeNull()
        ->and($submitted->expenses()->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(1);

    $page->assertSee($submitted->protocol);
});
