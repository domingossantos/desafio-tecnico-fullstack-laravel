<?php

use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('fluxo de listagem: filtros, período, estado vazio, paginação e polling condicional', function () {
    $user = User::factory()->create();

    for ($index = 1; $index <= 10; $index++) {
        $request = ReimbursementRequest::factory()
            ->forUser($user)
            ->processed()
            ->create([
                'protocol' => sprintf('REQ-E2E-%02d', $index),
                'total_requested_cents' => $index * 1000,
            ]);

        $request->forceFill([
            'created_at' => sprintf('2026-11-%02d 10:00:00', $index),
        ])->saveQuietly();
    }

    $pending = ReimbursementRequest::factory()
        ->forUser($user)
        ->pending()
        ->create([
            'protocol' => 'REQ-E2E-PEND',
            'total_requested_cents' => 15000,
        ]);
    $pending->forceFill(['created_at' => '2026-11-20 10:00:00'])->saveQuietly();

    $draft = ReimbursementRequest::factory()
        ->forUser($user)
        ->draft()
        ->create(['total_requested_cents' => 0]);
    $draft->forceFill(['created_at' => '2026-11-21 10:00:00'])->saveQuietly();

    $this->actingAs($user);

    $page = visit(route('reimbursement-requests.index', [], false));

    $page->assertPathIs('/reimbursement-requests')
        ->assertSee('Solicitações de reembolso')
        ->assertSee('12 solicitações encontradas')
        ->assertSee('Mostrando 1 a 10 de 12')
        ->assertSee('REQ-E2E-PEND')
        ->assertSee('REQ-E2E-03')
        ->assertDontSee('REQ-E2E-01')
        ->assertAttribute('[data-slot="polling-indicator"]', 'data-active', 'true');

    $page->script('window.__e2ePollingMarker = 1');
    $page->assertSee('Atualizado agora')
        ->assertScript('window.__e2ePollingMarker === 1')
        ->assertAttribute('[data-slot="polling-indicator"]', 'data-active', 'true');

    $page->click('#filter-status')
        ->assertVisible('[role="option"]:has-text("Aguardando processamento")')
        ->click('[role="option"]:has-text("Aguardando processamento")')
        ->click('button:has-text("Filtrar")')
        ->assertQueryStringHas('status', 'pending')
        ->assertSee('1 solicitação encontrada')
        ->assertSee('REQ-E2E-PEND')
        ->assertDontSee('REQ-E2E-10')
        ->assertAttribute('[data-slot="polling-indicator"]', 'data-active', 'true');

    $page->click('button:has-text("Limpar filtros")')
        ->assertQueryStringMissing('status')
        ->assertSee('12 solicitações encontradas')
        ->assertSee('REQ-E2E-10');

    $page->fill('#filter-from', '2026-11-01')
        ->fill('#filter-to', '2026-11-05')
        ->click('button:has-text("Filtrar")')
        ->assertQueryStringHas('from', '2026-11-01')
        ->assertQueryStringHas('to', '2026-11-05')
        ->assertSee('5 solicitações encontradas')
        ->assertSee('REQ-E2E-01')
        ->assertSee('REQ-E2E-05')
        ->assertDontSee('REQ-E2E-06')
        ->assertScript("document.querySelector('[data-slot=\"polling-indicator\"]') === null");

    $page->click('button:has-text("Limpar filtros")')
        ->assertQueryStringMissing('from')
        ->assertSee('12 solicitações encontradas');

    $page->click('#filter-status')
        ->assertVisible('[role="option"]:has-text("Falha")')
        ->click('[role="option"]:has-text("Falha")')
        ->click('button:has-text("Filtrar")')
        ->assertQueryStringHas('status', 'failed')
        ->assertSee('Nenhuma solicitação encontrada')
        ->assertSee('Tente ajustar a situação ou o período informado.')
        ->assertScript("document.querySelector('[data-slot=\"polling-indicator\"]') === null");

    $page->click('[data-slot="empty-state"] button:has-text("Limpar filtros")')
        ->assertQueryStringMissing('status')
        ->assertSee('12 solicitações encontradas');

    $page->click('a[aria-label="Próxima página"]')
        ->assertQueryStringHas('page', '2')
        ->assertSee('Mostrando 11 a 12 de 12')
        ->assertSee('REQ-E2E-01')
        ->assertDontSee('REQ-E2E-10')
        ->assertScript("document.querySelector('[data-slot=\"polling-indicator\"]') === null");

    $page->click('a[aria-label="Página anterior"]')
        ->assertSee('Mostrando 1 a 10 de 12')
        ->assertAttribute('[data-slot="polling-indicator"]', 'data-active', 'true');
});
