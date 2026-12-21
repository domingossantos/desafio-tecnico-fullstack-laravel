<?php

namespace App\Services;

use App\Concerns\RegrasValidacaoDespesas;
use App\Concerns\RegrasValidacaoIdentificacao;
use App\DTOs\ConfirmarSolicitacaoDTO;
use App\DTOs\ConsultarRascunhoDTO;
use App\DTOs\ConsultarSolicitacaoDTO;
use App\DTOs\ListarSolicitacoesDTO;
use App\DTOs\ReprocessarSolicitacaoDTO;
use App\DTOs\ReprocessarSolicitacoesDTO;
use App\DTOs\SalvarIdentificacaoDTO;
use App\Enums\AcaoIdentificacao;
use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use App\Jobs\ProcessarSolicitacaoReembolso;
use App\Repositories\DespesaRepository;
use App\Repositories\SolicitacaoReembolsoRepository;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SolicitacaoReembolsoService
{
    use RegrasValidacaoDespesas, RegrasValidacaoIdentificacao;

    public const LIMITE_TOTAL_CENTAVOS = 999_999_999_999;

    public function __construct(
        private readonly SolicitacaoReembolsoRepository $solicitacaoRepository,
        private readonly DespesaRepository $despesaRepository,
    ) {}

    public function gerarProtocolo(): string
    {
        return strtolower((string) Str::ulid());
    }

    public function listar(ListarSolicitacoesDTO $dados): LengthAwarePaginator
    {
        return $this->solicitacaoRepository->listarDoUsuario($dados);
    }

    public function temSolicitacoesEmAndamento(int $usuarioId): bool
    {
        return $this->solicitacaoRepository->temSolicitacoesEmAndamento($usuarioId);
    }

    public function consultarDetalhes(ConsultarSolicitacaoDTO $dados): array
    {
        $solicitacao = $this->solicitacaoRepository->buscarDoUsuario($dados->usuarioId, $dados->protocolo);

        Gate::authorize('visualizar', $solicitacao);

        $despesas = $solicitacao->situacao === SituacaoSolicitacao::PROCESSADA
            ? $this->despesaRepository->listarResultadosDaSolicitacao($solicitacao->id)
            : array_map(fn (array $despesa): array => [
                ...$despesa,
                'resultado' => null,
                'motivos_reprovacao' => [],
            ], $this->despesaRepository->listarDaSolicitacao($solicitacao->id));

        return [
            ...$this->solicitacaoRepository->dadosResultado($solicitacao),
            'identificacao' => $this->solicitacaoRepository->dadosIdentificacao($solicitacao),
            'despesas' => $despesas,
        ];
    }

    public function consultarRascunho(ConsultarRascunhoDTO $dados): array
    {
        $solicitacao = $this->solicitacaoRepository->buscarDoUsuario($dados->usuarioId, $dados->protocolo);

        Gate::authorize('editar', $solicitacao);

        return [
            'id' => $solicitacao->id,
            'protocolo' => $solicitacao->protocolo,
            'etapa_atual' => $solicitacao->etapa_atual,
            'total_solicitado_centavos' => $solicitacao->total_solicitado_centavos,
            'identificacao' => $this->solicitacaoRepository->dadosIdentificacao($solicitacao),
        ];
    }

    public function consultarIdentificacao(ConsultarRascunhoDTO $dados): array
    {
        $rascunho = $this->consultarRascunho($dados);

        return [
            ...$rascunho,
            'revisao_disponivel' => $this->totalDespesasCompletas($this->despesaRepository->listarDaSolicitacao($rascunho['id'])) !== null,
        ];
    }

    public function salvarIdentificacao(SalvarIdentificacaoDTO $dados): EtapaSolicitacao
    {
        return DB::transaction(function () use ($dados): EtapaSolicitacao {
            $solicitacao = $this->solicitacaoRepository->buscarOuCriarParaEdicao($dados->usuarioId, $dados->protocolo);

            Gate::authorize('editar', $solicitacao);

            $etapa = match ($dados->acao) {
                AcaoIdentificacao::AVANCAR => EtapaSolicitacao::DESPESAS,
                AcaoIdentificacao::SALVAR => EtapaSolicitacao::IDENTIFICACAO,
                AcaoIdentificacao::REVISAR => EtapaSolicitacao::REVISAO,
            };

            $totalCentavos = null;

            if ($etapa === EtapaSolicitacao::REVISAO) {
                $totalCentavos = $this->totalDespesasCompletas($this->despesaRepository->listarDaSolicitacao($solicitacao->id));

                if ($totalCentavos === null) {
                    throw ValidationException::withMessages([
                        'acao' => 'Complete as despesas antes de avançar para a revisão.',
                    ]);
                }
            }

            $this->solicitacaoRepository->atualizarIdentificacao($solicitacao, $dados, $etapa, $totalCentavos);

            return $etapa;
        });
    }

    /** @return bool Indica se a confirmação ocorreu pela primeira vez. */
    public function confirmar(ConfirmarSolicitacaoDTO $dados): bool
    {
        return DB::transaction(function () use ($dados): bool {
            $solicitacao = $this->solicitacaoRepository->buscarDoUsuario(
                $dados->usuarioId,
                $dados->protocolo,
                bloquear: true,
            );

            Gate::authorize('confirmar', $solicitacao);

            if ($solicitacao->situacao !== SituacaoSolicitacao::RASCUNHO) {
                return false;
            }

            if ($solicitacao->etapa_atual !== EtapaSolicitacao::REVISAO) {
                throw ValidationException::withMessages([
                    'solicitacao' => 'Conclua as etapas do formulário antes de confirmar a solicitação.',
                ]);
            }

            $despesas = $this->despesaRepository->listarDaSolicitacao($solicitacao->id);

            Validator::make([
                ...$this->solicitacaoRepository->dadosIdentificacao($solicitacao),
                'despesas' => array_map(fn (array $despesa): array => Arr::only($despesa, [
                    'id', 'categoria_id', 'descricao', 'data_despesa', 'valor_centavos', 'numero_comprovante', 'observacoes',
                ]), $despesas),
            ], [
                ...$this->regrasIdentificacao(true),
                ...$this->regrasDespesas(true),
            ], [
                ...$this->mensagensDespesas(),
                'despesas.required' => 'Adicione pelo menos uma despesa para confirmar a solicitação.',
                'despesas.min' => 'Adicione pelo menos uma despesa para confirmar a solicitação.',
            ], [
                ...$this->atributosIdentificacao(),
                ...$this->atributosDespesas(),
            ])->validate();

            $totalCentavos = $this->totalDespesasCompletas($despesas);

            if ($totalCentavos === null) {
                throw ValidationException::withMessages([
                    'despesas' => 'Revise os campos das despesas e o limite do valor total solicitado.',
                ]);
            }

            $this->solicitacaoRepository->registrarConfirmacao($solicitacao, $totalCentavos);

            Bus::dispatch(new ProcessarSolicitacaoReembolso(
                solicitacaoId: $solicitacao->id,
                cicloProcessamento: $solicitacao->ciclo_processamento,
            ));

            return true;
        });
    }

    public function reprocessar(ReprocessarSolicitacaoDTO $dados): void
    {
        DB::transaction(function () use ($dados): void {
            $solicitacao = $this->solicitacaoRepository->buscarDoUsuario(
                $dados->usuarioId,
                $dados->protocolo,
                bloquear: true,
            );

            Gate::authorize('reprocessar', $solicitacao);

            if (
                $solicitacao->situacao !== SituacaoSolicitacao::FALHA ||
                $solicitacao->ciclo_processamento !== $dados->cicloEsperado
            ) {
                throw ValidationException::withMessages([
                    'reprocessamento' => 'O reprocessamento está disponível apenas para solicitações em falha no ciclo atual.',
                ]);
            }

            $this->despesaRepository->limparResultadosDaSolicitacao($solicitacao->id);
            $this->solicitacaoRepository->registrarReprocessamento($solicitacao);

            Bus::dispatch(new ProcessarSolicitacaoReembolso(
                solicitacaoId: $solicitacao->id,
                cicloProcessamento: $solicitacao->ciclo_processamento,
            ));
        });
    }

    public function reprocessarEmLote(ReprocessarSolicitacoesDTO $dados): int
    {
        $solicitacoes = $dados->solicitacoes;

        // Adquire os bloqueios em ordem consistente para lotes concorrentes.
        usort($solicitacoes, fn (ReprocessarSolicitacaoDTO $primeira, ReprocessarSolicitacaoDTO $segunda): int => strcmp($primeira->protocolo, $segunda->protocolo));

        return DB::transaction(function () use ($solicitacoes): int {
            foreach ($solicitacoes as $solicitacao) {
                $this->reprocessar($solicitacao);
            }

            return count($solicitacoes);
        });
    }

    private function totalDespesasCompletas(array $despesas): ?int
    {
        if ($despesas === []) {
            return null;
        }

        $total = 0;

        foreach ($despesas as $despesa) {
            $valor = $despesa['valor_centavos'];

            if (
                $despesa['categoria_id'] === null ||
                Str::trim($despesa['descricao'] ?? '') === '' ||
                $despesa['data_despesa'] === null ||
                Str::trim($despesa['numero_comprovante'] ?? '') === '' ||
                $valor === null ||
                $valor < 1 ||
                $valor > self::LIMITE_TOTAL_CENTAVOS - $total
            ) {
                return null;
            }

            $total += $valor;
        }

        return $total;
    }
}
