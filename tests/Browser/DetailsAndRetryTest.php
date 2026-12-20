<?php

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('fluxo de detalhes: processada com resultados/motivos, falha com tentativas e reprocessamento', function () {
    $this->seed();

    $demo = User::query()->where('email', DemoUserSeeder::DEMO_EMAIL)->firstOrFail();
    $processed = ReimbursementRequest::query()->where('protocol', 'REQ-2026-0001')->firstOrFail();
    $failed = ReimbursementRequest::query()->where('protocol', 'REQ-2026-0003')->firstOrFail();
    $other = ReimbursementRequest::query()->where('protocol', 'REQ-2026-0004')->firstOrFail();

    $this->actingAs($demo);

    $page = visit(route('reimbursement-requests.show', $processed->uuid, false));

    $page->assertPathIs("/reimbursement-requests/{$processed->uuid}")
        ->assertSee('REQ-2026-0001')
        ->assertSee('Processada')
        ->assertSee('1.350,00')
        ->assertSee('650,00')
        ->assertSee('700,00')
        ->assertSee('Aprovada')
        ->assertSee('Reprovada')
        ->assertSee('Valor acima de R$ 500,00')
        ->assertSee('Histórico de tentativas')
        ->assertSee('Tentativa 1')
        ->assertSee('Concluída');

    $page = visit(route('reimbursement-requests.show', $failed->uuid, false));

    $page->assertPathIs("/reimbursement-requests/{$failed->uuid}")
        ->assertSee('REQ-2026-0003')
        ->assertSee('Falha técnica no processamento')
        ->assertSee('Falha técnica durante o processamento. Os detalhes foram registrados nos logs.')
        ->assertDontSee('Erro técnico simulado: tempo esgotado')
        ->assertSee('Histórico de tentativas')
        ->assertSee('Tentativa 1')
        ->assertSee('Tentativa 2')
        ->assertSee('Tentativa 3')
        ->assertSee('Falhou')
        ->assertVisible('@retry-request-button')
        ->click('@retry-request-button')
        ->assertSee('Reprocessar solicitação?')
        ->click('@confirm-retry-button')
        ->assertSee('Solicitação reenviada para processamento.')
        ->assertSee('Aguardando processamento')
        ->assertSee('Processamento em andamento')
        ->assertAttribute('[data-slot="polling-indicator"]', 'data-active', 'true')
        ->assertSee('Tentativa 3');

    $retried = $failed->fresh();

    expect($retried->status)->toBe(RequestStatus::Pending)
        ->and($retried->processingAttempts()->count())->toBe(3)
        ->and(DB::table('jobs')->count())->toBe(1);

    $page = visit(route('reimbursement-requests.show', $other->uuid, false));

    $page->assertPathIs("/reimbursement-requests/{$other->uuid}")
        ->assertSee('Acesso negado')
        ->assertSee('403')
        ->assertDontSee('REQ-2026-0004');
});
