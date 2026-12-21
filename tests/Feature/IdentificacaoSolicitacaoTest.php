<?php

use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

function dadosIdentificacao(): array
{
    return [
        'acao' => 'avancar',
        'nome_solicitante' => 'Maria da Silva',
        'cpf' => '52998224725',
        'email' => 'maria@example.com',
        'departamento' => 'Financeiro',
        'justificativa' => 'Deslocamento para reunião.',
    ];
}

test('visitante não pode salvar identificação', function () {
    $protocolo = strtolower((string) Str::ulid());

    $this->post(route('solicitacoes.salvar-identificacao', $protocolo), dadosIdentificacao())
        ->assertRedirect(route('login'));

    $this->assertDatabaseMissing('solicitacoes_reembolso', ['protocolo' => $protocolo]);
});

test('abrir nova solicitação gera protocolo sem criar um rascunho vazio', function () {
    $usuario = User::factory()->create();

    $this->actingAs($usuario)
        ->get(route('solicitacoes.nova'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('solicitacoes/nova')
            ->where('protocolo', fn (string $protocolo): bool => Str::isUlid($protocolo))
            ->where('identificacao.nome_solicitante', $usuario->name)
            ->where('identificacao.email', $usuario->email)
            ->where('identificacao.cpf', null)
        );

    $this->assertDatabaseMissing('solicitacoes_reembolso', ['usuario_id' => $usuario->id]);
});

test('avançar grava identificação válida e direciona para despesas', function () {
    Queue::fake();
    $usuario = User::factory()->create();
    $protocolo = strtolower((string) Str::ulid());

    $this->actingAs($usuario)
        ->post(route('solicitacoes.salvar-identificacao', $protocolo), dadosIdentificacao())
        ->assertRedirect(route('solicitacoes.despesas', $protocolo));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'protocolo' => $protocolo,
        'usuario_id' => $usuario->id,
        'nome_solicitante' => 'Maria da Silva',
        'cpf' => '52998224725',
        'email' => 'maria@example.com',
        'departamento' => 'Financeiro',
        'justificativa' => 'Deslocamento para reunião.',
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'etapa_atual' => EtapaSolicitacao::DESPESAS->value,
    ]);

    Queue::assertNothingPushed();

    $this->get(route('solicitacoes.continuar', $protocolo))
        ->assertRedirect(route('solicitacoes.despesas', $protocolo));

    $this->get(route('solicitacoes.despesas', $protocolo))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('solicitacoes/despesas')
            ->where('protocolo', $protocolo)
        );
});

test('salva identificação parcial e recupera o rascunho na listagem do titular', function () {
    $usuario = User::factory()->create();
    SolicitacaoReembolso::factory()->create();
    $protocolo = strtolower((string) Str::ulid());

    $this->actingAs($usuario)
        ->post(route('solicitacoes.salvar-identificacao', $protocolo), [
            'acao' => 'salvar',
            'nome_solicitante' => ' Maria da Silva ',
            'cpf' => '',
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'protocolo' => $protocolo,
        'usuario_id' => $usuario->id,
        'nome_solicitante' => 'Maria da Silva',
        'cpf' => null,
        'email' => null,
        'departamento' => null,
        'justificativa' => null,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO->value,
    ]);

    $this->get(route('dashboard'))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('dashboard')
            ->has('solicitacoes', 1)
            ->where('solicitacoes.0.protocolo', $protocolo)
            ->where('solicitacoes.0.url', route('solicitacoes.continuar', $protocolo))
        );

    $this->get(route('solicitacoes.continuar', $protocolo))
        ->assertRedirect(route('solicitacoes.identificacao', $protocolo));

    $this->get(route('solicitacoes.identificacao', $protocolo))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('solicitacoes/nova')
            ->where('protocolo', $protocolo)
            ->where('editando', true)
            ->where('identificacao.nome_solicitante', 'Maria da Silva')
            ->where('identificacao.email', null)
        );

    $this->get(route('solicitacoes.despesas', $protocolo))
        ->assertRedirect(route('solicitacoes.identificacao', $protocolo));
});

test('novo salvamento com o mesmo protocolo atualiza o rascunho existente', function () {
    $usuario = User::factory()->create();
    $protocolo = strtolower((string) Str::ulid());
    $dados = dadosIdentificacao();

    $this->actingAs($usuario)
        ->post(route('solicitacoes.salvar-identificacao', $protocolo), $dados)
        ->assertRedirect(route('solicitacoes.despesas', $protocolo));

    $solicitacao = $usuario->solicitacoesReembolso()->sole();

    $this->post(route('solicitacoes.salvar-identificacao', $protocolo), $dados)
        ->assertRedirect(route('solicitacoes.despesas', $protocolo));

    $this->post(route('solicitacoes.salvar-identificacao', $protocolo), array_replace($dados, [
        'acao' => 'salvar',
        'cpf' => '529.982.247-25',
        'departamento' => 'Comercial',
    ]))->assertRedirect(route('dashboard'));

    expect($usuario->solicitacoesReembolso()->sole()->id)->toBe($solicitacao->id);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'protocolo' => $protocolo,
        'cpf' => '52998224725',
        'departamento' => 'Comercial',
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO->value,
    ]);
});

test('avançar exige todos os campos da identificação', function () {
    $usuario = User::factory()->create();
    $protocolo = strtolower((string) Str::ulid());

    $this->actingAs($usuario)
        ->from(route('solicitacoes.nova'))
        ->post(route('solicitacoes.salvar-identificacao', $protocolo), ['acao' => 'avancar'])
        ->assertRedirect(route('solicitacoes.nova'))
        ->assertSessionHasErrors([
            'nome_solicitante', 'cpf', 'email', 'departamento', 'justificativa',
        ]);

    $this->assertDatabaseMissing('solicitacoes_reembolso', ['protocolo' => $protocolo]);
});

test('campos preenchidos inválidos impedem o salvamento mesmo como rascunho', function (array $dados, string $campo) {
    $usuario = User::factory()->create();
    $protocolo = strtolower((string) Str::ulid());

    $this->actingAs($usuario)
        ->from(route('solicitacoes.nova'))
        ->post(route('solicitacoes.salvar-identificacao', $protocolo), array_merge(['acao' => 'salvar'], $dados))
        ->assertRedirect(route('solicitacoes.nova'))
        ->assertSessionHasErrors([$campo]);

    $this->assertDatabaseMissing('solicitacoes_reembolso', ['protocolo' => $protocolo]);
})->with([
    'CPF com dígito incorreto' => [['cpf' => '52998224726'], 'cpf'],
    'CPF com dígitos repetidos' => [['cpf' => '11111111111'], 'cpf'],
    'CPF incompleto' => [['cpf' => '123456'], 'cpf'],
    'CPF com caracteres inválidos' => [['cpf' => '529a98224725'], 'cpf'],
    'e-mail inválido' => [['email' => 'email-invalido'], 'email'],
    'nome acima do limite' => [['nome_solicitante' => str_repeat('a', 256)], 'nome_solicitante'],
    'departamento acima do limite' => [['departamento' => str_repeat('a', 256)], 'departamento'],
    'justificativa inválida' => [['justificativa' => ['texto']], 'justificativa'],
    'ação inválida' => [['acao' => 'enviar'], 'acao'],
]);

test('identificação inválida não altera dados já persistidos', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'cpf' => '52998224725',
        'etapa_atual' => EtapaSolicitacao::DESPESAS,
    ]);

    $this->actingAs($solicitacao->usuario)
        ->from(route('solicitacoes.identificacao', $solicitacao->protocolo))
        ->post(route('solicitacoes.salvar-identificacao', $solicitacao->protocolo), [
            'acao' => 'salvar',
            'cpf' => '52998224726',
        ])
        ->assertSessionHasErrors(['cpf' => 'Informe um CPF válido.']);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'cpf' => '52998224725',
        'etapa_atual' => EtapaSolicitacao::DESPESAS->value,
    ]);
});

test('outro usuário não pode abrir nem alterar um rascunho', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create();
    $usuario = User::factory()->create();

    $this->actingAs($usuario);

    foreach (['identificacao', 'continuar', 'despesas'] as $rota) {
        $this->get(route('solicitacoes.'.$rota, $solicitacao->protocolo))
            ->assertNotFound();
    }

    $this->post(route('solicitacoes.salvar-identificacao', $solicitacao->protocolo), dadosIdentificacao())
        ->assertNotFound();

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'usuario_id' => $solicitacao->usuario_id,
        'nome_solicitante' => $solicitacao->nome_solicitante,
    ]);
});

test('solicitação enviada não pode ter sua identificação editada', function (SituacaoSolicitacao $situacao) {
    $solicitacao = SolicitacaoReembolso::factory()->create(['situacao' => $situacao]);

    $this->actingAs($solicitacao->usuario)
        ->get(route('solicitacoes.identificacao', $solicitacao->protocolo))
        ->assertForbidden();

    $this->post(route('solicitacoes.salvar-identificacao', $solicitacao->protocolo), dadosIdentificacao())
        ->assertForbidden();

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'situacao' => $situacao->value,
        'nome_solicitante' => $solicitacao->nome_solicitante,
    ]);
})->with([
    SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
    SituacaoSolicitacao::PROCESSANDO,
    SituacaoSolicitacao::PROCESSADA,
    SituacaoSolicitacao::FALHA,
]);

test('permite ir diretamente da identificação à revisão com despesas completas salvas', function () {
    Queue::fake();
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO,
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 25050,
    ]);
    $rota = route('solicitacoes.identificacao', $solicitacao->protocolo);

    $this->actingAs($solicitacao->usuario)
        ->get($rota)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('solicitacoes/nova')
            ->where('revisaoDisponivel', true)
        );

    $this->from($rota)
        ->post(route('solicitacoes.salvar-identificacao', $solicitacao->protocolo), array_replace(dadosIdentificacao(), [
            'acao' => 'revisar',
            'departamento' => 'Comercial',
        ]))
        ->assertRedirect(route('solicitacoes.revisao', $solicitacao->protocolo));

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'departamento' => 'Comercial',
        'etapa_atual' => EtapaSolicitacao::REVISAO->value,
        'situacao' => SituacaoSolicitacao::RASCUNHO->value,
        'total_solicitado_centavos' => 25050,
    ]);
    $this->assertModelExists($despesa);
    expect($solicitacao->despesas()->count())->toBe(1);
    Queue::assertNothingPushed();
});

test('mantém a revisão indisponível e rejeita o avanço direto sem despesas completas', function (string $tipo) {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO,
        'departamento' => 'Departamento original',
    ]);

    if ($tipo === 'incompleta') {
        Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();
        Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
            'categoria_id' => null,
        ]);
    }

    $rota = route('solicitacoes.identificacao', $solicitacao->protocolo);

    $this->actingAs($solicitacao->usuario)
        ->get($rota)
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('revisaoDisponivel', false)
        );

    $this->from($rota)
        ->post(route('solicitacoes.salvar-identificacao', $solicitacao->protocolo), array_replace(dadosIdentificacao(), [
            'acao' => 'revisar',
            'departamento' => 'Comercial',
        ]))
        ->assertRedirect($rota)
        ->assertSessionHasErrors('acao');

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO->value,
        'departamento' => 'Departamento original',
    ]);
})->with(['sem despesas', 'incompleta']);

test('exige identificação completa ao avançar diretamente para revisão', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO,
        'cpf' => '52998224725',
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create();

    $this->actingAs($solicitacao->usuario)
        ->post(route('solicitacoes.salvar-identificacao', $solicitacao->protocolo), [
            'acao' => 'revisar',
        ])
        ->assertSessionHasErrors(['nome_solicitante', 'cpf', 'email', 'departamento', 'justificativa']);

    $this->assertDatabaseHas('solicitacoes_reembolso', [
        'id' => $solicitacao->id,
        'etapa_atual' => EtapaSolicitacao::IDENTIFICACAO->value,
        'cpf' => '52998224725',
    ]);
});

test('não cria novo rascunho ao tentar ir diretamente à revisão sem despesas', function () {
    $usuario = User::factory()->create();
    $protocolo = strtolower((string) Str::ulid());

    $this->actingAs($usuario)
        ->post(route('solicitacoes.salvar-identificacao', $protocolo), array_replace(dadosIdentificacao(), [
            'acao' => 'revisar',
        ]))
        ->assertSessionHasErrors('acao');

    $this->assertDatabaseMissing('solicitacoes_reembolso', ['protocolo' => $protocolo]);
});
