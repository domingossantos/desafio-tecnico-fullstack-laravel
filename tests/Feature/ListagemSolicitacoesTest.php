<?php

use App\Enums\SituacaoSolicitacao;
use App\Models\SolicitacaoReembolso;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

test('lista somente as solicitações do usuário com o nome registrado no reembolso e ordem estável', function () {
    $usuario = User::factory()->create(['name' => 'Nome da conta']);
    $antiga = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'nome_solicitante' => 'Mariana Souza',
        'created_at' => '2026-12-19 09:00:00',
    ]);
    $recente = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'nome_solicitante' => 'Rafael Silva',
        'created_at' => '2026-12-20 09:00:00',
        'situacao' => SituacaoSolicitacao::PROCESSADA,
        'total_solicitado_centavos' => 60000,
        'total_aprovado_centavos' => 0,
        'total_reprovado_centavos' => 60000,
    ]);
    $rascunho = SolicitacaoReembolso::factory()->incompleta()->for($usuario, 'usuario')->create([
        'created_at' => '2026-12-20 09:00:00',
    ]);
    SolicitacaoReembolso::factory()->create(['created_at' => '2026-12-20 10:00:00']);

    $this->actingAs($usuario)->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina->component('dashboard')
            ->has('solicitacoes', 3)
            ->where('solicitacoes.0.protocolo', $rascunho->protocolo)
            ->where('solicitacoes.0.nome_solicitante', null)
            ->where('solicitacoes.0.total_solicitado_centavos', 0)
            ->where('solicitacoes.0.total_aprovado_centavos', null)
            ->where('solicitacoes.1.protocolo', $recente->protocolo)
            ->where('solicitacoes.1.nome_solicitante', 'Rafael Silva')
            ->where('solicitacoes.1.total_solicitado_centavos', 60000)
            ->where('solicitacoes.1.total_aprovado_centavos', 0)
            ->where('solicitacoes.2.protocolo', $antiga->protocolo)
            ->where('solicitacoes.2.nome_solicitante', 'Mariana Souza')
            ->where('paginacao.total_registros', 3));
});

test('filtra por situação e pelos limites inclusivos da data de criação', function (array $filtros, array $indicesEsperados) {
    $usuario = User::factory()->create();
    $solicitacoes = collect([
        ['2026-12-19 23:59:59', SituacaoSolicitacao::PROCESSADA],
        ['2026-12-20 00:00:00', SituacaoSolicitacao::PROCESSADA],
        ['2026-12-20 12:00:00', SituacaoSolicitacao::RASCUNHO],
        ['2026-12-20 23:59:59', SituacaoSolicitacao::PROCESSADA],
        ['2026-12-21 00:00:00', SituacaoSolicitacao::PROCESSADA],
    ])->map(fn (array $dados) => SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'created_at' => $dados[0],
        'situacao' => $dados[1],
    ]));
    SolicitacaoReembolso::factory()->create([
        'created_at' => '2026-12-20 12:00:00',
        'situacao' => SituacaoSolicitacao::PROCESSADA,
    ]);

    $this->actingAs($usuario)->get(route('dashboard', $filtros))
        ->assertOk()
        ->assertInertia(function (Assert $pagina) use ($solicitacoes, $indicesEsperados): void {
            $pagina->has('solicitacoes', count($indicesEsperados))
                ->where('paginacao.total_registros', count($indicesEsperados));

            foreach ($indicesEsperados as $posicao => $indice) {
                $pagina->where("solicitacoes.{$posicao}.protocolo", $solicitacoes[$indice]->protocolo);
            }
        });
})->with([
    'situação' => [['situacao' => 'processada'], [4, 3, 1, 0]],
    'data inicial' => [['inicio' => '2026-12-20'], [4, 3, 2, 1]],
    'data final' => [['fim' => '2026-12-20'], [3, 2, 1, 0]],
    'período e situação' => [['situacao' => 'processada', 'inicio' => '2026-12-20', 'fim' => '2026-12-20'], [3, 1]],
    'sem resultados' => [['situacao' => 'falha', 'inicio' => '2026-12-20'], []],
]);

test('pagina os resultados filtrados em grupos de quinze e preserva os critérios', function () {
    $usuario = User::factory()->create();
    $solicitacoes = SolicitacaoReembolso::factory()->count(16)->for($usuario, 'usuario')->create([
        'situacao' => SituacaoSolicitacao::PROCESSADA,
        'created_at' => '2026-12-20 12:00:00',
        'nome_solicitante' => 'Mariana Souza',
    ]);
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'situacao' => SituacaoSolicitacao::RASCUNHO,
        'created_at' => '2026-12-20 12:00:00',
        'nome_solicitante' => 'Mariana Souza',
    ]);
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'situacao' => SituacaoSolicitacao::PROCESSADA,
        'created_at' => '2026-12-20 12:00:00',
        'nome_solicitante' => 'Rafael Silva',
    ]);
    $filtros = ['nome_solicitante' => 'souza', 'situacao' => 'processada', 'inicio' => '2026-12-20', 'fim' => '2026-12-20'];
    $this->actingAs($usuario);

    $this->get(route('dashboard', $filtros))->assertInertia(fn (Assert $pagina) => $pagina
        ->has('solicitacoes', 15)
        ->where('solicitacoes.0.protocolo', $solicitacoes->last()->protocolo)
        ->where('solicitacoes.14.protocolo', $solicitacoes[1]->protocolo)
        ->where('filtros', ['protocolo' => '', ...$filtros])
        ->where('paginacao', [
            'pagina_atual' => 1, 'total_paginas' => 2, 'total_registros' => 16,
            'primeiro_registro' => 1, 'ultimo_registro' => 15,
        ]));

    $this->get(route('dashboard', [...$filtros, 'pagina' => 2]))->assertInertia(fn (Assert $pagina) => $pagina
        ->has('solicitacoes', 1)
        ->where('solicitacoes.0.protocolo', $solicitacoes->first()->protocolo)
        ->where('filtros', ['protocolo' => '', ...$filtros])
        ->where('paginacao', [
            'pagina_atual' => 2, 'total_paginas' => 2, 'total_registros' => 16,
            'primeiro_registro' => 16, 'ultimo_registro' => 16,
        ]));

    $this->get(route('solicitacoes.detalhes', $solicitacoes->first()->protocolo))->assertOk();
    $this->get(route('dashboard'))
        ->assertRedirect(route('dashboard', [...$filtros, 'pagina' => 2]));

    $this->get(route('dashboard', [...$filtros, 'pagina' => 3]))
        ->assertRedirect(route('dashboard', [...$filtros, 'pagina' => 2]));
});

test('limpa os filtros da sessão ao solicitar a limpeza ou iniciar uma nova solicitação', function (bool $nova) {
    $usuario = User::factory()->create();
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'situacao' => SituacaoSolicitacao::PROCESSADA,
    ]);
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'situacao' => SituacaoSolicitacao::RASCUNHO,
    ]);
    $filtros = ['situacao' => 'processada'];
    $this->actingAs($usuario)->get(route('dashboard', $filtros))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('solicitacoes', 1));
    $this->get(route('profile.edit'))->assertOk();
    $this->get(route('dashboard'))->assertRedirect(route('dashboard', $filtros));

    if ($nova) {
        $this->get(route('solicitacoes.nova'))->assertOk();
    } else {
        $this->get(route('dashboard', ['limpar_filtros' => true]))->assertRedirect(route('dashboard'));
    }

    $this->get(route('dashboard'))->assertInertia(fn (Assert $pagina) => $pagina
        ->has('solicitacoes', 2)
        ->where('filtros.situacao', 'todas')
        ->where('paginacao.pagina_atual', 1));
})->with([
    'botão Limpar' => false,
    'nova solicitação' => true,
]);

test('restaura somente os filtros do titular da sessão e preserva os erros de validação', function () {
    $usuario = User::factory()->create();
    $outro = User::factory()->create();
    $filtros = ['nome_solicitante' => 'Mariana'];
    $this->actingAs($usuario)->get(route('dashboard', $filtros))->assertOk();

    $this->get(route('dashboard', ['protocolo' => 'abc']))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors('protocolo');

    $this->get(route('dashboard'))->assertRedirect(route('dashboard', $filtros));
    $this->get(route('dashboard', $filtros))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('filtros.nome_solicitante', 'Mariana')
        ->where('errors.protocolo', 'Informe um protocolo válido de 26 caracteres.'));

    $this->actingAs($outro)->get(route('dashboard'))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('filtros.nome_solicitante', ''));
});

test('encontra o protocolo completo e combina a pesquisa com os outros filtros sem expor solicitações de terceiros', function () {
    $usuario = User::factory()->create();
    $solicitacao = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'nome_solicitante' => 'Mariana Souza',
        'situacao' => SituacaoSolicitacao::PROCESSADA,
        'created_at' => '2026-12-20 12:00:00',
    ]);
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'nome_solicitante' => 'Mariana Souza',
        'situacao' => SituacaoSolicitacao::PROCESSADA,
        'created_at' => '2026-12-20 12:00:00',
    ]);
    $outra = SolicitacaoReembolso::factory()->create();
    $this->actingAs($usuario);
    $filtros = [
        'protocolo' => strtoupper($solicitacao->protocolo),
        'nome_solicitante' => 'mariana',
        'situacao' => 'processada',
        'inicio' => '2026-12-20',
        'fim' => '2026-12-20',
    ];

    $this->get(route('dashboard', $filtros))->assertInertia(fn (Assert $pagina) => $pagina
        ->has('solicitacoes', 1)
        ->where('solicitacoes.0.protocolo', $solicitacao->protocolo)
        ->where('filtros.protocolo', $solicitacao->protocolo)
        ->where('filtros.nome_solicitante', 'mariana')
        ->where('paginacao.total_registros', 1));

    $this->get(route('dashboard', [...$filtros, 'nome_solicitante' => 'Rafael']))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('solicitacoes', 0));

    $this->get(route('dashboard', ['protocolo' => $outra->protocolo]))
        ->assertInertia(fn (Assert $pagina) => $pagina->has('solicitacoes', 0));

    $this->get(route('dashboard', [...$filtros, 'pagina' => 2]))
        ->assertRedirect(route('dashboard', [...$filtros, 'protocolo' => $solicitacao->protocolo, 'pagina' => 1]));
});

test('busca por parte do nome do solicitante sem distinção de maiúsculas e interpreta caracteres especiais literalmente', function () {
    $usuario = User::factory()->create(['name' => 'Mariana Souza']);
    $primeira = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create(['nome_solicitante' => 'Maria Souza']);
    $segunda = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create(['nome_solicitante' => 'Mariana Silva']);
    $literal = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create(['nome_solicitante' => 'Rafael 100% Silva']);
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create(['nome_solicitante' => 'Rafael 100X Silva']);
    SolicitacaoReembolso::factory()->incompleta()->for($usuario, 'usuario')->create();
    SolicitacaoReembolso::factory()->create(['nome_solicitante' => 'Maria Souza']);
    $this->actingAs($usuario);

    $this->get(route('dashboard', ['nome_solicitante' => 'MARIA']))->assertInertia(fn (Assert $pagina) => $pagina
        ->has('solicitacoes', 2)
        ->where('solicitacoes.0.protocolo', $segunda->protocolo)
        ->where('solicitacoes.1.protocolo', $primeira->protocolo)
        ->where('paginacao.total_registros', 2));

    $this->get(route('dashboard', ['nome_solicitante' => '100%']))->assertInertia(fn (Assert $pagina) => $pagina
        ->has('solicitacoes', 1)
        ->where('solicitacoes.0.protocolo', $literal->protocolo));
});

test('rejeita filtros inválidos com mensagens e retorno à listagem', function (array $filtros, string $campo, string $mensagem) {
    $this->actingAs(User::factory()->create())->get(route('dashboard', $filtros))
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors([$campo => $mensagem]);
})->with([
    'protocolo' => [['protocolo' => 'abc'], 'protocolo', 'Informe um protocolo válido de 26 caracteres.'],
    'nome muito longo' => [['nome_solicitante' => str_repeat('a', 256)], 'nome_solicitante', 'O nome do solicitante deve ter até 255 caracteres.'],
    'nome em formato inválido' => [['nome_solicitante' => ['Maria']], 'nome_solicitante', 'Informe um nome de solicitante válido.'],
    'situação' => [['situacao' => 'inexistente'], 'situacao', 'Selecione uma situação válida.'],
    'data inicial' => [['inicio' => '2026-02-30'], 'inicio', 'Informe uma data inicial válida.'],
    'data final' => [['fim' => '20/12/2026'], 'fim', 'Informe uma data final válida.'],
    'período invertido' => [['inicio' => '2026-12-21', 'fim' => '2026-12-20'], 'fim', 'A data final deve ser igual ou posterior à data inicial.'],
    'página inválida' => [['pagina' => 0], 'pagina', 'Informe uma página válida.'],
]);
