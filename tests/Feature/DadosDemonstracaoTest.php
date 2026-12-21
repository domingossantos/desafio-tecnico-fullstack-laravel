<?php

use App\Enums\SituacaoSolicitacao;
use App\Models\SolicitacaoReembolso;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

test('gera os dados fictícios pela configuração para cada usuário autenticado sem duplicar registros', function () {
    config(['logging.default' => 'null']);
    $usuario = User::factory()->create();
    $outro = User::factory()->create();
    $manual = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create();
    $manualOutro = SolicitacaoReembolso::factory()->for($outro, 'usuario')->create();
    $usuariosAntes = User::query()->count();
    $url = route('dados-demonstracao.gerar');

    $this->actingAs($usuario)->get(route('dados-demonstracao.editar'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('settings/dados-demonstracao')
            ->where('dadosDemonstracaoDisponiveis', true));

    $this->post($url, ['confirmacao' => true])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('mensagem_confirmacao', '150 solicitações fictícias foram criadas na sua conta.');

    $protocolos = $usuario->solicitacoesReembolso()->orderBy('id')->pluck('protocolo')->all();
    expect($protocolos)->toHaveCount(151);
    expect($outro->solicitacoesReembolso()->count())->toBe(1);
    $this->assertModelExists($manual);

    $this->get(route('dashboard', ['situacao' => SituacaoSolicitacao::PROCESSADA->value]))
        ->assertInertia(fn (Assert $pagina) => $pagina->component('dashboard')
            ->has('solicitacoes', 15)
            ->where('paginacao.total_registros', 70)
            ->where('paginacao.total_paginas', 5));
    $processada = $usuario->solicitacoesReembolso()->where('situacao', SituacaoSolicitacao::PROCESSADA)->firstOrFail();
    $urlDetalhes = route('solicitacoes.detalhes', $processada->protocolo);
    $this->get($urlDetalhes)->assertOk();

    $this->post($url, ['confirmacao' => true])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('mensagem_confirmacao', 'Os dados de demonstração já estão disponíveis na sua conta.');
    expect($usuario->solicitacoesReembolso()->orderBy('id')->pluck('protocolo')->all())->toBe($protocolos);

    $this->actingAs($outro)->post($url, ['confirmacao' => true])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHas('mensagem_confirmacao', '150 solicitações fictícias foram criadas na sua conta.');
    expect($outro->solicitacoesReembolso()->count())->toBe(151);
    expect($usuario->solicitacoesReembolso()->orderBy('id')->pluck('protocolo')->all())->toBe($protocolos);
    expect(User::query()->count())->toBe($usuariosAntes);
    $this->assertModelExists($manualOutro);
    $this->get($urlDetalhes)->assertNotFound();
});

test('exige confirmação e rejeita a tentativa de escolher outro titular na requisição', function () {
    $usuario = User::factory()->create();
    $outro = User::factory()->create();
    $this->actingAs($usuario)->from(route('dados-demonstracao.editar'));

    $this->post(route('dados-demonstracao.gerar'), ['confirmacao' => false])
        ->assertRedirect(route('dados-demonstracao.editar'))
        ->assertSessionHasErrors(['confirmacao' => 'Confirme a geração dos dados fictícios.']);

    $this->post(route('dados-demonstracao.gerar'), ['confirmacao' => true, 'usuario_id' => $outro->id])
        ->assertRedirect(route('dados-demonstracao.editar'))
        ->assertSessionHasErrors(['usuario_id' => 'Os dados fictícios são gerados para o usuário autenticado.']);

    expect($usuario->solicitacoesReembolso()->count())->toBe(0);
    expect($outro->solicitacoesReembolso()->count())->toBe(0);
});

test('exige autenticação para acessar a geração de dados fictícios', function () {
    $this->get(route('dados-demonstracao.editar'))->assertRedirect(route('login'));
    $this->post(route('dados-demonstracao.gerar'), ['confirmacao' => true])->assertRedirect(route('login'));
});

test('indisponibiliza a geração de dados de demonstração em produção', function () {
    $usuario = User::factory()->create();
    $this->app->instance('env', 'production');
    $this->actingAs($usuario);

    $this->get(route('profile.edit'))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('dadosDemonstracaoDisponiveis', false));
    $this->get(route('dados-demonstracao.editar'))->assertForbidden();
    $token = Str::random(40);
    $this->withSession(['_token' => $token])->post(route('dados-demonstracao.gerar'), [
        'confirmacao' => true,
        '_token' => $token,
    ])->assertForbidden();
    expect($usuario->solicitacoesReembolso()->count())->toBe(0);
});
