<?php

use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('fluxo de erros e responsividade: 404 no design system e navegação mobile sem overflow', function () {
    $this->seed();

    $demo = User::query()->where('email', DemoUserSeeder::DEMO_EMAIL)->firstOrFail();

    $this->actingAs($demo);

    $page = visit('/reimbursement-requests/00000000-0000-0000-0000-000000000000');

    $page->assertTitleContains('Página não encontrada')
        ->assertSee('404')
        ->assertSee('Página não encontrada')
        ->assertSee('O endereço que você tentou acessar não existe ou foi movido.')
        ->assertSee('Voltar ao início')
        ->assertSee('Pular para o conteúdo principal')
        ->assertScript("document.documentElement.lang === 'pt-BR'")
        ->assertScript("document.documentElement.classList.contains('dark')")
        ->assertScript("document.querySelector('[data-slot=\"error-page\"]') !== null")
        ->assertScript("document.querySelector('a[href=\"#main-content\"]')?.textContent.trim() === 'Pular para o conteúdo principal'")
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $page = visit(route('reimbursement-requests.index', [], false))->on()->mobile();

    $page = $page->assertSee('Solicitações de reembolso')
        ->assertSee('REQ-2026-0001')
        ->assertScript('window.innerWidth <= 375')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript("document.querySelector('table') === null || document.querySelector('table').offsetParent === null")
        ->assertVisible('[data-slot="sidebar-trigger"]')
        ->click('[data-slot="sidebar-trigger"]')
        ->assertVisible('[data-slot="sidebar"][data-mobile="true"]')
        ->assertSeeIn('[data-slot="sidebar"][data-mobile="true"]', 'Painel')
        ->assertSeeIn('[data-slot="sidebar"][data-mobile="true"]', 'Solicitações')
        ->assertSeeIn('[data-slot="sidebar"][data-mobile="true"]', 'Maria Fernanda Lima')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[data-slot="sidebar"][data-mobile="true"] a:has-text("Painel")')
        ->assertPathIs('/dashboard')
        ->assertSee('Painel')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $page = visit(route('reimbursement-requests.create', [], false))->on()->mobile();

    $page = $page->assertSee('Nova solicitação')
        ->assertSee('Identificação')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
});
