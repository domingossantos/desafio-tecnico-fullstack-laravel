<?php

namespace App\Http\Controllers;

use App\DTOs\ConfirmarSolicitacaoDTO;
use App\DTOs\ConsultarRascunhoDTO;
use App\DTOs\ConsultarSolicitacaoDTO;
use App\DTOs\DespesaDTO;
use App\DTOs\ListarSolicitacoesDTO;
use App\DTOs\ReprocessarSolicitacaoDTO;
use App\DTOs\ReprocessarSolicitacoesDTO;
use App\DTOs\SalvarDespesasDTO;
use App\DTOs\SalvarIdentificacaoDTO;
use App\Enums\AcaoDespesas;
use App\Enums\AcaoIdentificacao;
use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use App\Http\Requests\ConfirmarSolicitacaoRequest;
use App\Http\Requests\ListarSolicitacoesRequest;
use App\Http\Requests\ReprocessarSolicitacaoRequest;
use App\Http\Requests\ReprocessarSolicitacoesRequest;
use App\Http\Requests\SalvarDespesasRequest;
use App\Http\Requests\SalvarIdentificacaoRequest;
use App\Services\CategoriaDespesaService;
use App\Services\DespesaService;
use App\Services\SolicitacaoReembolsoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SolicitacaoReembolsoController extends Controller
{
    public function __construct(
        private readonly SolicitacaoReembolsoService $solicitacaoService,
        private readonly CategoriaDespesaService $categoriaService,
        private readonly DespesaService $despesaService,
    ) {}

    public function listar(ListarSolicitacoesRequest $request): Response|RedirectResponse
    {
        $chaveFiltros = $this->chaveFiltros($request);
        $sessao = $request->session();
        $acompanhamento = $request->header('X-Acompanhamento-Processamento') === '1';

        if ($request->boolean('limpar_filtros')) {
            $sessao->forget($chaveFiltros);

            return to_route('dashboard');
        }

        $filtrosSalvos = $sessao->get($chaveFiltros, []);

        if (! $acompanhamento && $request->validated() === [] && $filtrosSalvos !== []) {
            $sessao->reflash();

            return to_route('dashboard', $filtrosSalvos);
        }

        $dados = new ListarSolicitacoesDTO(
            usuarioId: $request->user()->id,
            situacao: SituacaoSolicitacao::tryFrom($request->validated('situacao') ?? ''),
            inicio: $request->validated('inicio'),
            fim: $request->validated('fim'),
            pagina: (int) ($request->validated('pagina') ?? 1),
            protocolo: $request->validated('protocolo'),
            nomeSolicitante: $request->validated('nome_solicitante'),
        );
        $temSolicitacoesEmAndamento = $this->solicitacaoService->temSolicitacoesEmAndamento($dados->usuarioId);
        $paginador = $this->solicitacaoService->listar($dados);
        $parametros = array_filter([
            'protocolo' => $dados->protocolo,
            'nome_solicitante' => $dados->nomeSolicitante,
            'situacao' => $dados->situacao?->value,
            'inicio' => $dados->inicio,
            'fim' => $dados->fim,
            'pagina' => $paginador->currentPage() > 1 ? $paginador->currentPage() : null,
        ], fn (mixed $valor): bool => $valor !== null);

        if ($paginador->currentPage() > $paginador->lastPage()) {
            $sessao->reflash();

            return to_route('dashboard', [...$parametros, 'pagina' => $paginador->lastPage()]);
        }

        if (! $acompanhamento) {
            $sessao->put($chaveFiltros, $parametros);
        }

        return Inertia::render('dashboard', [
            'mensagemConfirmacao' => $request->session()->get('mensagem_confirmacao'),
            'temSolicitacoesEmAndamento' => $temSolicitacoesEmAndamento,
            'solicitacoes' => array_map(fn (array $solicitacao): array => [
                ...$solicitacao,
                'url' => $solicitacao['situacao'] === SituacaoSolicitacao::RASCUNHO->value
                    ? route('solicitacoes.continuar', $solicitacao['protocolo'])
                    : route('solicitacoes.detalhes', $solicitacao['protocolo']),
            ], $paginador->items()),
            'filtros' => [
                'protocolo' => $dados->protocolo ?? '',
                'nome_solicitante' => $dados->nomeSolicitante ?? '',
                'situacao' => $dados->situacao?->value ?? 'todas',
                'inicio' => $dados->inicio ?? '',
                'fim' => $dados->fim ?? '',
            ],
            'paginacao' => [
                'pagina_atual' => $paginador->currentPage(),
                'total_paginas' => $paginador->lastPage(),
                'total_registros' => $paginador->total(),
                'primeiro_registro' => $paginador->firstItem() ?? 0,
                'ultimo_registro' => $paginador->lastItem() ?? 0,
            ],
        ]);
    }

    public function detalhes(Request $request, string $solicitacao): Response
    {
        return Inertia::render('solicitacoes/detalhes', [
            'mensagemConfirmacao' => $request->session()->get('mensagem_confirmacao'),
            'solicitacao' => $this->solicitacaoService->consultarDetalhes(new ConsultarSolicitacaoDTO(
                usuarioId: $request->user()->id,
                protocolo: strtolower($solicitacao),
            )),
        ]);
    }

    public function nova(Request $request): Response
    {
        $request->session()->forget($this->chaveFiltros($request));

        return Inertia::render('solicitacoes/nova', [
            'protocolo' => $this->solicitacaoService->gerarProtocolo(),
            'revisaoDisponivel' => false,
            'identificacao' => [
                'nome_solicitante' => $request->user()->name,
                'cpf' => null,
                'email' => $request->user()->email,
                'departamento' => null,
                'justificativa' => null,
            ],
        ]);
    }

    public function identificacao(Request $request): Response
    {
        $rascunho = $this->solicitacaoService->consultarIdentificacao($this->dadosConsulta($request));

        return Inertia::render('solicitacoes/nova', [
            'protocolo' => $rascunho['protocolo'],
            'editando' => true,
            'revisaoDisponivel' => $rascunho['revisao_disponivel'],
            'identificacao' => $rascunho['identificacao'],
        ]);
    }

    public function salvarIdentificacao(SalvarIdentificacaoRequest $request, string $protocolo): RedirectResponse
    {
        $dados = new SalvarIdentificacaoDTO(
            usuarioId: $request->user()->id,
            protocolo: strtolower($protocolo),
            nomeSolicitante: $request->validated('nome_solicitante'),
            cpf: $request->validated('cpf'),
            email: $request->validated('email'),
            departamento: $request->validated('departamento'),
            justificativa: $request->validated('justificativa'),
            acao: AcaoIdentificacao::from($request->validated('acao')),
        );

        $etapa = $this->solicitacaoService->salvarIdentificacao($dados);

        return match ($etapa) {
            EtapaSolicitacao::DESPESAS => to_route('solicitacoes.despesas', $dados->protocolo),
            EtapaSolicitacao::REVISAO => to_route('solicitacoes.revisao', $dados->protocolo),
            EtapaSolicitacao::IDENTIFICACAO => to_route('dashboard'),
        };
    }

    public function continuar(Request $request): RedirectResponse
    {
        $rascunho = $this->solicitacaoService->consultarRascunho($this->dadosConsulta($request));

        return to_route(match ($rascunho['etapa_atual']) {
            EtapaSolicitacao::IDENTIFICACAO => 'solicitacoes.identificacao',
            EtapaSolicitacao::DESPESAS => 'solicitacoes.despesas',
            EtapaSolicitacao::REVISAO => 'solicitacoes.revisao',
        }, $rascunho['protocolo']);
    }

    public function despesas(Request $request): Response|RedirectResponse
    {
        $rascunho = $this->despesaService->consultar($this->dadosConsulta($request));

        if ($rascunho['etapa_atual'] === EtapaSolicitacao::IDENTIFICACAO) {
            return to_route('solicitacoes.identificacao', $rascunho['protocolo']);
        }

        return Inertia::render('solicitacoes/despesas', [
            'protocolo' => $rascunho['protocolo'],
            'categorias' => $this->categoriaService->listar(),
            'despesas' => $rascunho['despesas'],
        ]);
    }

    public function salvarDespesas(SalvarDespesasRequest $request, string $protocolo): RedirectResponse
    {
        $despesas = array_map(fn (array $despesa): DespesaDTO => new DespesaDTO(
            id: isset($despesa['id']) ? (int) $despesa['id'] : null,
            categoriaId: isset($despesa['categoria_id']) ? (int) $despesa['categoria_id'] : null,
            descricao: $despesa['descricao'] ?? null,
            dataDespesa: $despesa['data_despesa'] ?? null,
            valorCentavos: isset($despesa['valor_centavos']) ? (int) $despesa['valor_centavos'] : null,
            numeroComprovante: $despesa['numero_comprovante'] ?? null,
            observacoes: $despesa['observacoes'] ?? null,
        ), $request->validated('despesas'));

        $dados = new SalvarDespesasDTO(
            usuarioId: $request->user()->id,
            protocolo: strtolower($protocolo),
            acao: AcaoDespesas::from($request->validated('acao')),
            despesas: $despesas,
        );

        $this->despesaService->salvar($dados);

        return match ($dados->acao) {
            AcaoDespesas::AVANCAR => to_route('solicitacoes.revisao', $dados->protocolo),
            AcaoDespesas::VOLTAR => to_route('solicitacoes.identificacao', $dados->protocolo),
            AcaoDespesas::SALVAR => to_route('dashboard'),
        };
    }

    public function revisao(Request $request): Response|RedirectResponse
    {
        $rascunho = $this->despesaService->consultar($this->dadosConsulta($request));

        if ($rascunho['etapa_atual'] !== EtapaSolicitacao::REVISAO) {
            return to_route(
                $rascunho['etapa_atual'] === EtapaSolicitacao::IDENTIFICACAO
                    ? 'solicitacoes.identificacao'
                    : 'solicitacoes.despesas',
                $rascunho['protocolo'],
            );
        }

        return Inertia::render('solicitacoes/revisao', [
            'protocolo' => $rascunho['protocolo'],
            'identificacao' => $rascunho['identificacao'],
            'despesas' => $rascunho['despesas'],
            'totalCentavos' => $rascunho['total_solicitado_centavos'],
        ]);
    }

    public function confirmar(ConfirmarSolicitacaoRequest $request): RedirectResponse
    {
        $confirmada = $this->solicitacaoService->confirmar(new ConfirmarSolicitacaoDTO(
            usuarioId: $request->user()->id,
            protocolo: strtolower($request->validated('protocolo')),
        ));

        return to_route('dashboard')->with(
            'mensagem_confirmacao',
            $confirmada
                ? 'Solicitação enviada com sucesso. Aguarde o processamento.'
                : 'Esta solicitação já foi enviada.',
        );
    }

    public function reprocessar(ReprocessarSolicitacaoRequest $request): RedirectResponse
    {
        $dados = new ReprocessarSolicitacaoDTO(
            usuarioId: $request->user()->id,
            protocolo: strtolower($request->validated('protocolo')),
            cicloEsperado: (int) $request->validated('ciclo_processamento'),
        );
        $this->solicitacaoService->reprocessar($dados);

        $destino = $request->boolean('retornar_aos_detalhes')
            ? to_route('solicitacoes.detalhes', $dados->protocolo)
            : to_route('dashboard');

        return $destino->with(
            'mensagem_confirmacao',
            'Solicitação reenviada com sucesso. Aguarde o processamento.',
        );
    }

    public function reprocessarEmLote(ReprocessarSolicitacoesRequest $request): RedirectResponse
    {
        $usuarioId = $request->user()->id;
        $dados = new ReprocessarSolicitacoesDTO(array_map(
            fn (array $solicitacao): ReprocessarSolicitacaoDTO => new ReprocessarSolicitacaoDTO(
                usuarioId: $usuarioId,
                protocolo: strtolower($solicitacao['protocolo']),
                cicloEsperado: (int) $solicitacao['ciclo_processamento'],
            ),
            $request->validated('solicitacoes'),
        ));
        $quantidade = $this->solicitacaoService->reprocessarEmLote($dados);

        return to_route('dashboard')->with(
            'mensagem_confirmacao',
            $quantidade === 1
                ? 'Solicitação reenviada com sucesso. Aguarde o processamento.'
                : "$quantidade solicitações reenviadas com sucesso. Aguarde o processamento.",
        );
    }

    private function dadosConsulta(Request $request): ConsultarRascunhoDTO
    {
        return new ConsultarRascunhoDTO(
            usuarioId: $request->user()->id,
            protocolo: strtolower($request->route('solicitacao')),
        );
    }

    private function chaveFiltros(Request $request): string
    {
        return 'solicitacoes.filtros.'.$request->user()->id;
    }
}
