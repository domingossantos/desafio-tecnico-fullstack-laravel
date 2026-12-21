<?php

use App\Enums\CodigoMotivoReprovacao;
use App\Enums\EtapaSolicitacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Models\Despesa;
use App\Models\MotivoReprovacao;
use App\Models\SolicitacaoReembolso;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

test('mostra o link de detalhes e os resultados persistidos de uma solicitação processada', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'nome_solicitante' => 'Maria Oliveira',
        'situacao' => SituacaoSolicitacao::PROCESSADA,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 80000,
        'total_aprovado_centavos' => 20000,
        'total_reprovado_centavos' => 60000,
        'quantidade_aprovada' => 1,
        'quantidade_reprovada' => 1,
        'enviada_em' => '2026-12-20 09:00:00',
        'concluida_em' => '2026-12-20 10:00:00',
    ]);
    $aprovada = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'resultado' => ResultadoDespesa::APROVADA,
        'valor_centavos' => 20000,
    ]);
    $reprovada = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'resultado' => ResultadoDespesa::REPROVADA,
        'valor_centavos' => 60000,
    ]);
    foreach ([CodigoMotivoReprovacao::VALOR_ACIMA_LIMITE, CodigoMotivoReprovacao::DATA_FUTURA] as $motivo) {
        MotivoReprovacao::factory()->for($reprovada)->create([
            'codigo' => $motivo->value,
            'mensagem' => $motivo->mensagem(),
        ]);
    }
    Despesa::factory()->create();
    $url = route('solicitacoes.detalhes', $solicitacao->protocolo);
    $this->actingAs($solicitacao->usuario);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('solicitacoes.0.url', $url)
        ->where('solicitacoes.0.total_solicitado_centavos', 80000)
        ->where('solicitacoes.0.total_aprovado_centavos', 20000)
        ->where('solicitacoes.0.nome_solicitante', 'Maria Oliveira'));

    $this->get($url)->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->component('solicitacoes/detalhes')
        ->where('solicitacao.protocolo', $solicitacao->protocolo)
        ->where('solicitacao.ciclo_processamento', 1)
        ->where('solicitacao.identificacao.nome_solicitante', 'Maria Oliveira')
        ->where('solicitacao.identificacao.cpf', $solicitacao->cpf)
        ->where('solicitacao.situacao', 'processada')
        ->where('solicitacao.concluida_em', $solicitacao->concluida_em->toISOString())
        ->where('solicitacao.total_solicitado_centavos', 80000)
        ->where('solicitacao.total_aprovado_centavos', 20000)
        ->where('solicitacao.total_reprovado_centavos', 60000)
        ->where('solicitacao.quantidade_aprovada', 1)
        ->where('solicitacao.quantidade_reprovada', 1)
        ->has('solicitacao.despesas', 2)
        ->where('solicitacao.despesas.0.id', $aprovada->id)
        ->where('solicitacao.despesas.0.categoria_nome', $aprovada->categoria->nome)
        ->where('solicitacao.despesas.0.resultado', 'aprovada')
        ->where('solicitacao.despesas.0.valor_centavos', 20000)
        ->has('solicitacao.despesas.0.motivos_reprovacao', 0)
        ->where('solicitacao.despesas.1.id', $reprovada->id)
        ->where('solicitacao.despesas.1.resultado', 'reprovada')
        ->where('solicitacao.despesas.1.valor_centavos', 60000)
        ->where('solicitacao.despesas.1.motivos_reprovacao', [
            ['codigo' => 'valor_acima_limite', 'mensagem' => 'Valor superior ao limite de R$ 500,00.'],
            ['codigo' => 'data_futura', 'mensagem' => 'Data da despesa posterior à data do processamento.'],
        ]));
});

test('impede que outro usuário consulte os detalhes da solicitação', function (SituacaoSolicitacao $situacao) {
    $solicitacao = SolicitacaoReembolso::factory()->create(['situacao' => $situacao]);

    $this->actingAs(User::factory()->create())->get(route('solicitacoes.detalhes', $solicitacao->protocolo))
        ->assertNotFound();
})->with(SituacaoSolicitacao::cases());

test('exige autenticação para visualizar detalhes', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['situacao' => SituacaoSolicitacao::PROCESSADA]);

    $this->get(route('solicitacoes.detalhes', $solicitacao->protocolo))->assertRedirect(route('login'));
});

test('permite consultar os dados enviados e a situação enquanto o processamento não está concluído', function (SituacaoSolicitacao $situacao) {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'situacao' => $situacao,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 60000,
        'enviada_em' => '2026-12-20 09:00:00',
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 60000,
    ]);
    Despesa::factory()->create();
    $url = route('solicitacoes.detalhes', $solicitacao->protocolo);
    $this->actingAs($solicitacao->usuario);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('solicitacoes.0.url', $url)
        ->where('solicitacoes.0.situacao', $situacao->value)
        ->where('solicitacoes.0.total_aprovado_centavos', null));

    $this->get($url)->assertOk()->assertInertia(fn (Assert $pagina) => $pagina
        ->component('solicitacoes/detalhes')
        ->where('solicitacao.protocolo', $solicitacao->protocolo)
        ->where('solicitacao.ciclo_processamento', 1)
        ->where('solicitacao.situacao', $situacao->value)
        ->where('solicitacao.identificacao.nome_solicitante', $solicitacao->nome_solicitante)
        ->where('solicitacao.identificacao.cpf', $solicitacao->cpf)
        ->where('solicitacao.total_solicitado_centavos', 60000)
        ->where('solicitacao.total_aprovado_centavos', null)
        ->where('solicitacao.total_reprovado_centavos', null)
        ->where('solicitacao.quantidade_aprovada', null)
        ->where('solicitacao.quantidade_reprovada', null)
        ->where('solicitacao.concluida_em', null)
        ->has('solicitacao.despesas', 1)
        ->where('solicitacao.despesas.0.id', $despesa->id)
        ->where('solicitacao.despesas.0.descricao', $despesa->descricao)
        ->where('solicitacao.despesas.0.categoria_nome', $despesa->categoria->nome)
        ->where('solicitacao.despesas.0.valor_centavos', 60000)
        ->where('solicitacao.despesas.0.resultado', null)
        ->has('solicitacao.despesas.0.motivos_reprovacao', 0));
})->with([
    SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
    SituacaoSolicitacao::PROCESSANDO,
    SituacaoSolicitacao::FALHA,
]);

test('impede acessar um rascunho pela consulta de detalhes', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create(['situacao' => SituacaoSolicitacao::RASCUNHO]);
    $this->actingAs($solicitacao->usuario)->get(route('solicitacoes.detalhes', $solicitacao->protocolo))
        ->assertForbidden();
});

test('omite resultados residuais de uma análise ainda não publicada', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'situacao' => SituacaoSolicitacao::PROCESSANDO,
        'total_solicitado_centavos' => 60000,
        'total_reprovado_centavos' => 60000,
        'total_aprovado_centavos' => 0,
        'quantidade_reprovada' => 1,
        'quantidade_aprovada' => 0,
        'concluida_em' => now(),
    ]);
    $despesa = Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 60000,
        'resultado' => ResultadoDespesa::REPROVADA,
    ]);
    MotivoReprovacao::factory()->for($despesa)->create();
    $this->actingAs($solicitacao->usuario);

    $this->get(route('dashboard'))->assertInertia(fn (Assert $pagina) => $pagina
        ->where('solicitacoes.0.total_aprovado_centavos', null)
        ->where('solicitacoes.0.concluida_em', null));
    $this->get(route('solicitacoes.detalhes', $solicitacao->protocolo))
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->where('solicitacao.total_aprovado_centavos', null)
            ->where('solicitacao.total_reprovado_centavos', null)
            ->where('solicitacao.quantidade_aprovada', null)
            ->where('solicitacao.quantidade_reprovada', null)
            ->where('solicitacao.concluida_em', null)
            ->where('solicitacao.despesas.0.resultado', null)
            ->has('solicitacao.despesas.0.motivos_reprovacao', 0));
});
