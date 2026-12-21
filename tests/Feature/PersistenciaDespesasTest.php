<?php

use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

function dadosDespesa(CategoriaDespesa $categoria, array $alteracoes = []): array
{
    return array_replace([
        'id' => null,
        'categoria_id' => $categoria->id,
        'descricao' => 'Deslocamento para reunião',
        'data_despesa' => '2027-01-15',
        'valor_centavos' => 12550,
        'numero_comprovante' => '000123',
        'observacoes' => null,
    ], $alteracoes);
}

test('navega pelas três etapas e retoma os dados persistidos após sair e entrar novamente', function () {
    Queue::fake();
    $usuario = User::factory()->create();
    $categoria = CategoriaDespesa::factory()->create();
    $protocolo = strtolower((string) Str::ulid());
    $identificacao = [
        'acao' => 'avancar',
        'nome_solicitante' => 'Maria da Silva',
        'cpf' => '52998224725',
        'email' => 'maria@example.com',
        'departamento' => 'Financeiro',
        'justificativa' => 'Viagem de trabalho',
    ];
    $rotaIdentificacao = route('solicitacoes.identificacao', $protocolo);
    $rotaDespesas = route('solicitacoes.despesas', $protocolo);
    $rotaRevisao = route('solicitacoes.revisao', $protocolo);
    $salvarIdentificacao = route('solicitacoes.salvar-identificacao', $protocolo);
    $salvarDespesas = route('solicitacoes.salvar-despesas', $protocolo);

    $this->actingAs($usuario)
        ->post($salvarIdentificacao, $identificacao)
        ->assertRedirect($rotaDespesas);

    $this->post($salvarDespesas, [
        'acao' => 'avancar',
        'despesas' => [dadosDespesa($categoria)],
    ])->assertRedirect($rotaRevisao);

    $solicitacao = SolicitacaoReembolso::query()->where('protocolo', $protocolo)->sole();
    $despesa = $solicitacao->despesas()->sole();

    $this->get($rotaIdentificacao)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('identificacao.departamento', 'Financeiro')
            ->where('revisaoDisponivel', true)
        );

    $this->from($rotaIdentificacao)
        ->post($salvarIdentificacao, [
            ...$identificacao,
            'acao' => 'revisar',
            'email' => 'invalido',
        ])
        ->assertRedirect($rotaIdentificacao)
        ->assertSessionHasErrors('email');

    $this->post($salvarIdentificacao, [
        ...$identificacao,
        'acao' => 'revisar',
        'departamento' => 'Comercial',
    ])->assertRedirect($rotaRevisao);

    $this->get($rotaDespesas)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('despesas.0.id', $despesa->id)
            ->where('despesas.0.valor_centavos', 12550)
        );

    $this->post($salvarDespesas, [
        'acao' => 'voltar',
        'despesas' => [dadosDespesa($categoria, ['id' => $despesa->id, 'valor_centavos' => 20000])],
    ])->assertRedirect($rotaIdentificacao);

    $this->get($rotaIdentificacao)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('identificacao.departamento', 'Comercial')
            ->where('revisaoDisponivel', true)
        );

    $this->post($salvarIdentificacao, [
        ...$identificacao,
        'acao' => 'revisar',
        'departamento' => 'Comercial',
    ])->assertRedirect($rotaRevisao);

    $this->post(route('logout'))->assertRedirect(route('home'));
    $this->assertGuest();
    $this->get(route('solicitacoes.continuar', $protocolo))->assertRedirect(route('login'));

    $this->post(route('login.store'), [
        'email' => $usuario->email,
        'password' => 'password',
    ])->assertRedirect();
    $this->assertAuthenticatedAs($usuario);
    $this->get(route('solicitacoes.continuar', $protocolo))->assertRedirect($rotaRevisao);

    $this->get($rotaRevisao)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('identificacao.email', 'maria@example.com')
            ->where('identificacao.departamento', 'Comercial')
            ->has('despesas', 1)
            ->where('despesas.0.id', $despesa->id)
            ->where('despesas.0.valor_centavos', 20000)
            ->where('totalCentavos', 20000)
        );

    Queue::assertNothingPushed();
});

test('visitante não pode salvar despesas', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);

    $this->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
        'acao' => 'salvar',
        'despesas' => [['descricao' => 'Despesa']],
    ])->assertRedirect(route('login'));

    $this->assertDatabaseMissing('despesas', ['solicitacao_reembolso_id' => $solicitacao->id]);
});

test('salva despesas parciais e recupera campos, identificadores e total ao retomar o rascunho', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [
                ['descricao' => '  Despesa parcial  ', 'valor_centavos' => 1050],
                ['observacoes' => 'Falta o comprovante'],
            ],
        ])
        ->assertRedirect(route('dashboard'));

    $despesa = $solicitacao->despesas()->orderBy('id')->firstOrFail();

    $this->assertDatabaseHas('despesas', [
        'id' => $despesa->id,
        'solicitacao_reembolso_id' => $solicitacao->id,
        'descricao' => 'Despesa parcial',
        'categoria_id' => null,
        'valor_centavos' => 1050,
        'numero_comprovante' => null,
        'resultado' => null,
    ]);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'etapa_atual' => EtapaSolicitacao::DESPESAS->value,
        'total_solicitado_centavos' => 1050,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
    ]);

    $this->get(route('solicitacoes.continuar', $solicitacao->protocolo))
        ->assertRedirect(route('solicitacoes.despesas', $solicitacao->protocolo));

    $this->get(route('solicitacoes.despesas', $solicitacao->protocolo))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('solicitacoes/despesas')
            ->has('despesas', 2)
            ->where('despesas.0.id', $despesa->id)
            ->where('despesas.0.descricao', 'Despesa parcial')
            ->where('despesas.0.valor_centavos', 1050)
            ->where('despesas.0.categoria_id', null)
            ->where('despesas.1.observacoes', 'Falta o comprovante')
        );
});

test('avança para revisão com despesas completas, data futura, comprovantes repetidos e valor acima de quinhentos reais', function () {
    Queue::fake();
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);
    $categoria = CategoriaDespesa::factory()->create();
    $dataFutura = now()->addYear()->toDateString();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'avancar',
            'despesas' => [
                dadosDespesa($categoria, ['valor_centavos' => 50000, 'data_despesa' => $dataFutura, 'observacoes' => 'Gasto durante reunião']),
                dadosDespesa($categoria, ['valor_centavos' => 70199, 'data_despesa' => $dataFutura]),
            ],
        ])
        ->assertRedirect(route('solicitacoes.revisao', $solicitacao->protocolo));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'etapa_atual' => EtapaSolicitacao::REVISAO->value,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'total_solicitado_centavos' => 120199,
    ]);
    expect($solicitacao->despesas()->where('numero_comprovante', '000123')->count())->toBe(2);
    Queue::assertNothingPushed();

    $this->get(route('solicitacoes.continuar', $solicitacao->protocolo))
        ->assertRedirect(route('solicitacoes.revisao', $solicitacao->protocolo));

    $this->get(route('solicitacoes.revisao', $solicitacao->protocolo))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('solicitacoes/revisao')
            ->where('protocolo', $solicitacao->protocolo)
            ->where('identificacao.nome_solicitante', $solicitacao->nome_solicitante)
            ->where('identificacao.cpf', $solicitacao->cpf)
            ->where('identificacao.email', $solicitacao->email)
            ->where('identificacao.departamento', $solicitacao->departamento)
            ->where('identificacao.justificativa', $solicitacao->justificativa)
            ->has('despesas', 2)
            ->where('despesas.0.categoria_nome', $categoria->nome)
            ->where('despesas.0.descricao', 'Deslocamento para reunião')
            ->where('despesas.0.data_despesa', $dataFutura)
            ->where('despesas.0.valor_centavos', 50000)
            ->where('despesas.0.numero_comprovante', '000123')
            ->where('despesas.0.observacoes', 'Gasto durante reunião')
            ->where('despesas.1.valor_centavos', 70199)
            ->where('totalCentavos', 120199)
        );

    $this->get(route('solicitacoes.despesas', $solicitacao->protocolo))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->has('despesas', 2)
            ->where('despesas.0.data_despesa', $dataFutura)
            ->where('despesas.0.numero_comprovante', '000123')
        );
});

test('sincroniza itens editados, novos e removidos preservando o identificador de despesas existentes', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);
    $categoria = CategoriaDespesa::factory()->create();
    $mantida = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->for($categoria, 'categoria')->create();
    $removida = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->for($categoria, 'categoria')->create();
    $dados = [
        'acao' => 'salvar',
        'despesas' => [
            dadosDespesa($categoria, ['id' => $mantida->id, 'valor_centavos' => 1005, 'descricao' => 'Despesa atualizada']),
            dadosDespesa($categoria, ['valor_centavos' => 230]),
        ],
    ];

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), $dados)
        ->assertRedirect(route('dashboard'));

    $this->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), $dados)
        ->assertRedirect(route('dashboard'));

    expect($solicitacao->despesas()->count())->toBe(2);
    $this->assertDatabaseHas('despesas', [
        'id' => $mantida->id,
        'descricao' => 'Despesa atualizada',
        'valor_centavos' => 1005,
    ]);
    $this->assertModelMissing($removida);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'total_solicitado_centavos' => 1235,
    ]);
});

test('permite remover todas as despesas ao salvar um rascunho e atualiza o total para zero', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::DESPESAS,
        'total_solicitado_centavos' => 1250,
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['valor_centavos' => 1250]);

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [],
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseMissing('despesas', ['solicitacao_reembolso_id' => $solicitacao->id]);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'total_solicitado_centavos' => 0,
    ]);
});

test('volta para identificação preservando as despesas parciais e impede acesso à revisão antes de revalidar a identificação', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'voltar',
            'despesas' => [['descricao' => 'Dados preservados']],
        ])
        ->assertRedirect(route('solicitacoes.identificacao', $solicitacao->protocolo));

    $this->assertDatabaseHas('despesas', [
        'solicitacao_reembolso_id' => $solicitacao->id,
        'descricao' => 'Dados preservados',
    ]);
    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO->value,
    ]);

    $this->get(route('solicitacoes.revisao', $solicitacao->protocolo))
        ->assertRedirect(route('solicitacoes.identificacao', $solicitacao->protocolo));

    $this->post(route('solicitacoes.salvar-identificacao', $solicitacao->protocolo), [
        'acao' => 'avancar',
        'nome_solicitante' => 'Solicitante',
        'cpf' => '52998224725',
        'email' => 'solicitante@example.com',
        'departamento' => 'Financeiro',
        'justificativa' => 'Reembolso',
    ])->assertRedirect(route('solicitacoes.despesas', $solicitacao->protocolo));

    $this->get(route('solicitacoes.despesas', $solicitacao->protocolo))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('despesas.0.descricao', 'Dados preservados')
        );
});

test('não avança sem ao menos uma despesa completa', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'avancar',
            'despesas' => [],
        ])
        ->assertSessionHasErrors('despesas');

    $this->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
        'acao' => 'avancar',
        'despesas' => [[]],
    ])->assertSessionHasErrors([
        'despesas.0.categoria_id',
        'despesas.0.descricao',
        'despesas.0.data_despesa',
        'despesas.0.valor_centavos',
        'despesas.0.numero_comprovante',
    ]);

    $this->assertDatabaseMissing('despesas', ['solicitacao_reembolso_id' => $solicitacao->id]);
});

test('rejeita dados estruturalmente inválidos mesmo ao salvar rascunho', function (array $alteracoes, string $campo) {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);
    $categoria = CategoriaDespesa::factory()->create();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [dadosDespesa($categoria, $alteracoes)],
        ])
        ->assertSessionHasErrors('despesas.0.'.$campo);

    $this->assertDatabaseMissing('despesas', ['solicitacao_reembolso_id' => $solicitacao->id]);
})->with([
    'valor zero' => [['valor_centavos' => 0], 'valor_centavos'],
    'valor negativo' => [['valor_centavos' => -1], 'valor_centavos'],
    'valor em texto' => [['valor_centavos' => 'invalido'], 'valor_centavos'],
    'valor fracionado em centavos' => [['valor_centavos' => 0.5], 'valor_centavos'],
    'valor fora do limite' => [['valor_centavos' => 1000000000000], 'valor_centavos'],
    'data inválida' => [['data_despesa' => '2026-02-30'], 'data_despesa'],
    'ano zero' => [['data_despesa' => '0000-01-01'], 'data_despesa'],
    'descrição inválida' => [['descricao' => ['texto']], 'descricao'],
    'categoria inválida' => [['categoria_id' => 0], 'categoria_id'],
    'comprovante numérico' => [['numero_comprovante' => 123], 'numero_comprovante'],
    'comprovante longo' => [['numero_comprovante' => str_repeat('a', 256)], 'numero_comprovante'],
    'observações inválidas' => [['observacoes' => ['texto']], 'observacoes'],
]);

test('rejeita categoria que foi excluída antes do salvamento', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);
    $categoria = CategoriaDespesa::factory()->create();
    $dados = dadosDespesa($categoria);
    $categoria->delete();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [$dados],
        ])
        ->assertSessionHasErrors('despesas.0.categoria_id');

    $this->assertDatabaseMissing('despesas', ['solicitacao_reembolso_id' => $solicitacao->id]);
});

test('rejeita identificador de despesa de outra solicitação e preserva os registros existentes', function () {
    $usuario = User::factory()->create();
    $solicitacao = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $outra = Despesa::factory()->create();

    $this->actingAs($usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [dadosDespesa($outra->categoria, ['id' => $outra->id, 'descricao' => 'Inválida'])],
        ])
        ->assertSessionHasErrors('despesas.0.id');

    $this->assertModelExists($despesa);
    $this->assertDatabaseHas('despesas', [
        'id' => $outra->id,
        'descricao' => $outra->descricao,
    ]);
});

test('rejeita repetir o identificador de uma despesa existente', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $dados = dadosDespesa($despesa->categoria, ['id' => $despesa->id]);

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [$dados, $dados],
        ])
        ->assertSessionHasErrors('despesas.0.id');

    expect($solicitacao->despesas()->count())->toBe(1);
});

test('impede total acima da capacidade de armazenamento preservando as despesas e o valor anterior', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::DESPESAS,
        'total_solicitado_centavos' => 10,
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['valor_centavos' => 10]);
    $categoria = $despesa->categoria;

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [
                dadosDespesa($categoria, ['id' => $despesa->id, 'valor_centavos' => 999999999999]),
                dadosDespesa($categoria, ['valor_centavos' => 1]),
            ],
        ])
        ->assertSessionHasErrors('despesas');

    $this->assertDatabaseHas('despesas', ['id' => $despesa->id, 'valor_centavos' => 10]);
    $this->assertDatabaseHas('solicitacoes_reembolso', ['id' => $solicitacao->id, 'total_solicitado_centavos' => 10]);
    expect($solicitacao->despesas()->count())->toBe(1);
});

test('outro usuário não pode salvar despesas de um rascunho', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);
    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [['descricao' => 'Sem autorização']],
        ])
        ->assertNotFound();

    $this->assertDatabaseMissing('despesas', ['solicitacao_reembolso_id' => $solicitacao->id]);
});

test('bloqueia alteração das despesas de solicitação enviada', function (SituacaoSolicitacao $situacao) {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'situacao' => $situacao,
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [],
        ])
        ->assertForbidden();

    $this->assertModelExists($despesa);
})->with([
    SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
    SituacaoSolicitacao::PROCESSANDO,
    SituacaoSolicitacao::PROCESSADA,
    SituacaoSolicitacao::FALHA,
]);

test('impede avanço direto das despesas sem concluir identificação', function () {
    $solicitacao = SolicitacaoReembolso::factory()->incompleta()->create();
    $categoria = CategoriaDespesa::factory()->create();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'avancar',
            'despesas' => [dadosDespesa($categoria)],
        ])
        ->assertSessionHasErrors('despesas');

    $this->assertDatabaseMissing('despesas', ['solicitacao_reembolso_id' => $solicitacao->id]);
});

test('categoria utilizada por uma despesa salva passa a ficar bloqueada na gestão do catálogo', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['etapa_atual' => EtapaSolicitacao::DESPESAS]);
    $categoria = CategoriaDespesa::factory()->create();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-despesas', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'despesas' => [dadosDespesa($categoria)],
        ])
        ->assertRedirect(route('dashboard'));

    $this->delete(route('categorias.excluir', $categoria->id))
        ->assertSessionHasErrors('categoria');

    $this->assertModelExists($categoria);
});

test('outro usuário não pode consultar a revisão de um rascunho', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::REVISAO,
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->get(route('solicitacoes.revisao', $solicitacao->protocolo))
        ->assertNotFound();
});
