<?php

use App\DTOs\FalhaDefinitivaProcessamentoDTO;
use App\DTOs\ProcessarSolicitacaoDTO;
use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Jobs\ProcessarSolicitacaoReembolso;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\TentativaProcessamento;
use App\Models\User;
use App\Services\ProcessamentoReembolsoService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Inertia\Inertia;
use Inertia\Testing\AssertableInertia as Assert;

pest()->use(DatabaseTransactions::class);

/** @param list<string> $propriedades */
function cabecalhosAcompanhamento(string $componente, array $propriedades): array
{
    return [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => Inertia::getVersion(),
        'X-Inertia-Partial-Component' => $componente,
        'X-Inertia-Partial-Data' => implode(',', $propriedades),
        'X-Acompanhamento-Processamento' => '1',
    ];
}

test('atualiza listagem filtrada e detalhes após a publicação real do resultado e encerra o acompanhamento quando o titular não tem pendências', function () {
    $this->travelTo(Carbon::parse('2026-12-20 09:00:00', config('app.timezone')));
    $usuario = User::factory()->create();
    $solicitacao = SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create([
        'nome_solicitante' => 'Mariana Souza',
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 70000,
        'enviada_em' => now(),
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 10000,
        'data_despesa' => '2026-12-19',
        'numero_comprovante' => 'A001',
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 60000,
        'data_despesa' => '2026-12-19',
        'numero_comprovante' => 'A002',
    ]);
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create();
    SolicitacaoReembolso::factory()->create(['situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO]);
    $fila = 'reembolsos-acompanhamento-teste-'.$solicitacao->id;
    Bus::dispatch((new ProcessarSolicitacaoReembolso($solicitacao->id, 1))->onQueue($fila));
    $url = route('dashboard', ['nome_solicitante' => 'mariana', 'situacao' => 'processada']);
    $urlDetalhes = route('solicitacoes.detalhes', $solicitacao->protocolo);

    $this->actingAs($usuario)->get($url)->assertInertia(fn (Assert $pagina) => $pagina
        ->has('solicitacoes', 0)
        ->where('temSolicitacoesEmAndamento', true));
    $this->get($urlDetalhes)->assertInertia(fn (Assert $pagina) => $pagina
        ->where('solicitacao.situacao', 'aguardando_processamento')
        ->where('solicitacao.total_aprovado_centavos', null));

    $listagem = cabecalhosAcompanhamento('dashboard', ['solicitacoes', 'paginacao', 'temSolicitacoesEmAndamento']);
    $detalhes = cabecalhosAcompanhamento('solicitacoes/detalhes', ['solicitacao']);
    $this->get($url, $listagem)->assertOk()
        ->assertJsonPath('props.temSolicitacoesEmAndamento', true)
        ->assertJsonCount(0, 'props.solicitacoes');

    app('queue.worker')->runNextJob('database', $fila, new WorkerOptions(sleep: 0, maxTries: 3));

    $this->get($url, $listagem)->assertOk()
        ->assertJsonPath('component', 'dashboard')
        ->assertJsonPath('props.temSolicitacoesEmAndamento', false)
        ->assertJsonPath('props.paginacao.total_registros', 1)
        ->assertJsonPath('props.solicitacoes.0.protocolo', $solicitacao->protocolo)
        ->assertJsonPath('props.solicitacoes.0.situacao', 'processada')
        ->assertJsonPath('props.solicitacoes.0.total_aprovado_centavos', 10000)
        ->assertJsonMissingPath('props.filtros');

    $this->get($urlDetalhes, $detalhes)->assertOk()
        ->assertJsonPath('component', 'solicitacoes/detalhes')
        ->assertJsonPath('props.solicitacao.situacao', 'processada')
        ->assertJsonPath('props.solicitacao.total_aprovado_centavos', 10000)
        ->assertJsonPath('props.solicitacao.total_reprovado_centavos', 60000)
        ->assertJsonPath('props.solicitacao.despesas.1.motivos_reprovacao.0.codigo', 'valor_acima_limite')
        ->assertJsonMissingPath('props.mensagemConfirmacao');

    $this->travelBack();
});

test('o acompanhamento apresenta a situação processando e depois a falha técnica definitiva', function () {
    $solicitacao = SolicitacaoReembolso::factory()->create([
        'situacao' => SituacaoSolicitacao::PROCESSANDO,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 10000,
        'enviada_em' => now(),
    ]);
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create(['valor_centavos' => 10000]);
    TentativaProcessamento::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'numero_tentativa' => 3,
        'situacao' => SituacaoTentativa::EM_ANDAMENTO,
    ]);
    $url = route('solicitacoes.detalhes', $solicitacao->protocolo);
    $this->actingAs($solicitacao->usuario)->get($url)->assertOk();
    $detalhes = cabecalhosAcompanhamento('solicitacoes/detalhes', ['solicitacao']);
    $listagem = cabecalhosAcompanhamento('dashboard', ['solicitacoes', 'paginacao', 'temSolicitacoesEmAndamento']);

    $this->get($url, $detalhes)->assertOk()->assertJsonPath('props.solicitacao.situacao', 'processando');
    $this->get(route('dashboard'), $listagem)->assertOk()->assertJsonPath('props.temSolicitacoesEmAndamento', true);

    app(ProcessamentoReembolsoService::class)->encerrarPorFalha(new FalhaDefinitivaProcessamentoDTO(
        solicitacaoId: $solicitacao->id,
        cicloProcessamento: 1,
        erro: 'Falha técnica simulada.',
    ));

    $this->get($url, $detalhes)->assertOk()
        ->assertJsonPath('props.solicitacao.situacao', 'falha')
        ->assertJsonPath('props.solicitacao.ciclo_processamento', 1)
        ->assertJsonPath('props.solicitacao.total_aprovado_centavos', null)
        ->assertJsonPath('props.solicitacao.despesas.0.resultado', null);
    $this->get(route('dashboard'), $listagem)->assertOk()
        ->assertJsonPath('props.temSolicitacoesEmAndamento', false)
        ->assertJsonPath('props.solicitacoes.0.situacao', 'falha')
        ->assertJsonPath('props.solicitacoes.0.url', $url);
});

test('recarrega a listagem usando os filtros da URL sem sobrescrever os filtros salvos na sessão', function () {
    $usuario = User::factory()->create();
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create(['situacao' => SituacaoSolicitacao::FALHA]);
    SolicitacaoReembolso::factory()->for($usuario, 'usuario')->create(['situacao' => SituacaoSolicitacao::PROCESSANDO]);
    $urlSalva = route('dashboard', ['situacao' => 'falha']);
    $this->actingAs($usuario)->get($urlSalva)->assertOk();
    $cabecalhos = cabecalhosAcompanhamento('dashboard', ['solicitacoes', 'paginacao', 'temSolicitacoesEmAndamento']);

    $this->get(route('dashboard', ['situacao' => 'processando']), $cabecalhos)->assertOk()
        ->assertJsonPath('props.solicitacoes.0.situacao', 'processando');
    $this->get(route('dashboard'), $cabecalhos)->assertOk()
        ->assertJsonPath('props.paginacao.total_registros', 2);
    $this->get(route('dashboard'))->assertRedirect($urlSalva);
});

test('ajusta a página quando uma solicitação sai dos resultados durante o acompanhamento', function () {
    $usuario = User::factory()->create();
    $solicitacoes = SolicitacaoReembolso::factory()->count(16)->for($usuario, 'usuario')->create([
        'situacao' => SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO,
        'etapa_atual' => EtapaSolicitacao::REVISAO,
        'ciclo_processamento' => 1,
        'total_solicitado_centavos' => 10000,
        'enviada_em' => now(),
        'created_at' => now()->subDay(),
    ]);
    $solicitacao = $solicitacoes->first();
    Despesa::factory()->for($solicitacao, 'solicitacaoReembolso')->create([
        'valor_centavos' => 10000,
        'data_despesa' => now()->subDay()->toDateString(),
    ]);
    $filtros = ['situacao' => 'aguardando_processamento'];
    $segundaPagina = route('dashboard', [...$filtros, 'pagina' => 2]);
    $primeiraPagina = route('dashboard', [...$filtros, 'pagina' => 1]);
    $this->actingAs($usuario)->get($segundaPagina)->assertInertia(fn (Assert $pagina) => $pagina
        ->where('solicitacoes.0.protocolo', $solicitacao->protocolo)
        ->where('paginacao.pagina_atual', 2));
    $cabecalhos = cabecalhosAcompanhamento('dashboard', ['solicitacoes', 'paginacao', 'temSolicitacoesEmAndamento']);

    app(ProcessamentoReembolsoService::class)->processar(new ProcessarSolicitacaoDTO($solicitacao->id, 1));

    $this->get($segundaPagina, $cabecalhos)->assertRedirect($primeiraPagina);
    $this->get($primeiraPagina, $cabecalhos)->assertOk()
        ->assertJsonPath('props.paginacao.pagina_atual', 1)
        ->assertJsonPath('props.paginacao.total_registros', 15)
        ->assertJsonCount(15, 'props.solicitacoes')
        ->assertJsonPath('props.temSolicitacoesEmAndamento', true);
});
