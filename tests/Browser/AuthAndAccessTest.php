<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('fluxo de autenticação e isolamento de acesso entre usuários demo', function () {
    $this->seed();

    $page = visit('/reimbursement-requests');

    $page->assertPathIs('/login')
        ->assertSee('Entrar na sua conta')
        ->assertSee('Endereço de e-mail')
        ->assertScript("document.documentElement.lang === 'pt-BR'")
        ->assertScript("document.documentElement.classList.contains('dark')")
        ->assertScript("document.querySelector('#email').required && document.querySelector('#password').required")
        ->assertScript("document.querySelector('form').noValidate === true")
        ->click('@login-button')
        ->assertPathIs('/login')
        ->assertSee('O campo e-mail é obrigatório.')
        ->assertSee('O campo senha é obrigatório.')
        ->assertScript("document.querySelector('#email').getAttribute('aria-invalid') === 'true'")
        ->assertScript("document.querySelector('#email').getAttribute('aria-describedby') === 'login-email-error'")
        ->assertScript("document.activeElement?.id === 'email'")
        ->fill('#email', 'demo@example.com')
        ->click('@login-button')
        ->assertSee('O campo senha é obrigatório.')
        ->assertScript("document.activeElement?.id === 'password'")
        ->fill('#password', 'senha-incorreta')
        ->click('@login-button')
        ->assertSee('Essas credenciais não correspondem aos nossos registros.')
        ->fill('#password', 'password')
        ->click('@login-button')
        ->assertPathIs('/reimbursement-requests')
        ->assertSee('REQ-2026-0001')
        ->assertSee('REQ-2026-0003')
        ->assertDontSee('REQ-2026-0004')
        ->assertSee('Pular para o conteúdo principal')
        ->click('Painel')
        ->assertPathIs('/dashboard')
        ->assertSee('Painel')
        ->assertSee('Maria Fernanda Lima')
        ->assertSee('Total de solicitações')
        ->assertSee('Rascunhos')
        ->assertSee('Em andamento')
        ->assertSee('Processadas')
        ->assertSee('Falhas')
        ->assertSee('Total solicitado')
        ->assertSee('Últimas solicitações')
        ->assertSee('REQ-2026-0013')
        ->assertSee('REQ-2026-0010')
        ->click('Solicitações')
        ->assertPathIs('/reimbursement-requests')
        ->assertSee('REQ-2026-0001');

    $page->click('@sidebar-menu-button')
        ->assertVisible('@logout-button')
        ->click('@logout-button')
        ->assertPathIs('/login');

    $page = visit('/');

    $page->assertPathIs('/login')
        ->assertSee('Entrar na sua conta');

    $page = visit('/login');

    $page->assertSee('Entrar na sua conta')
        ->fill('#email', 'outro@example.com')
        ->fill('#password', 'password')
        ->click('@login-button')
        ->assertPathIs('/dashboard')
        ->assertSee('João Pedro Almeida');

    $page = visit('/');

    $page->assertPathIs('/dashboard')
        ->assertSee('Painel')
        ->assertSee('João Pedro Almeida')
        ->click('Solicitações')
        ->assertPathIs('/reimbursement-requests')
        ->assertSee('REQ-2026-0004')
        ->assertDontSee('REQ-2026-0001');
});
