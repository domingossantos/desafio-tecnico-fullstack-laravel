<?php

namespace App\Services;

use App\DTOs\AnalisarSolicitacaoDTO;
use App\DTOs\FalhaDefinitivaProcessamentoDTO;
use App\DTOs\ProcessarSolicitacaoDTO;
use App\DTOs\ResultadoAnaliseDespesaDTO;
use App\DTOs\ResultadoConsolidadoDTO;
use App\Enums\CodigoMotivoReprovacao;
use App\Enums\ResultadoDespesa;
use App\Enums\SituacaoSolicitacao;
use App\Enums\SituacaoTentativa;
use App\Repositories\DespesaRepository;
use App\Repositories\SolicitacaoReembolsoRepository;
use App\Repositories\TentativaProcessamentoRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use UnexpectedValueException;

class ProcessamentoReembolsoService
{
    public const LIMITE_TENTATIVAS = 3;

    private const LIMITE_DESPESA_CENTAVOS = 50_000;

    public function __construct(
        private readonly DespesaRepository $despesaRepository,
        private readonly SolicitacaoReembolsoRepository $solicitacaoRepository,
        private readonly TentativaProcessamentoRepository $tentativaRepository,
    ) {}

    public function processar(ProcessarSolicitacaoDTO $dados): void
    {
        $tentativa = null;

        try {
            $tentativa = $this->iniciarTentativa($dados);

            if ($tentativa === null) {
                return;
            }

            $this->registrarInterrupcoes($dados, $tentativa['interrompidas'], 'Tentativa anterior substituída antes da conclusão.');
            Log::info('Tentativa de processamento iniciada.', [
                ...$this->contextoTentativa($dados, $tentativa),
                'situacao_solicitacao' => SituacaoSolicitacao::PROCESSANDO->value,
            ]);

            $publicada = DB::transaction(function () use ($dados, $tentativa): bool {
                $solicitacao = $this->solicitacaoRepository->buscarParaProcessamento(
                    $dados->solicitacaoId,
                    $dados->cicloProcessamento,
                );

                if ($solicitacao === null || ! $this->tentativaRepository->estaEmAndamento($tentativa['id'])) {
                    return false;
                }

                $resultados = $this->analisar(new AnalisarSolicitacaoDTO(
                    solicitacaoId: $dados->solicitacaoId,
                    dataReferencia: $tentativa['data_referencia'],
                ));
                $consolidado = $this->consolidar($resultados);

                $this->despesaRepository->publicarResultados($dados->solicitacaoId, $resultados);

                $concluidaEm = now();
                $this->solicitacaoRepository->registrarConclusao($solicitacao, $consolidado, $concluidaEm);
                $this->tentativaRepository->finalizar($tentativa['id'], SituacaoTentativa::SUCESSO, $concluidaEm);

                return true;
            });
        } catch (Throwable $excecao) {
            $situacao = null;

            try {
                if ($tentativa !== null) {
                    $situacao = $this->registrarFalha($dados, $tentativa['id'], $tentativa['numero_tentativa'], $excecao);
                }
            } finally {
                Log::error('Falha técnica no processamento da solicitação.', [
                    ...$this->contextoTentativa($dados, $tentativa),
                    'erro' => $excecao::class,
                    'codigo_erro' => $excecao->getCode(),
                    'arquivo' => $excecao->getFile(),
                    'linha' => $excecao->getLine(),
                    'situacao_solicitacao' => $situacao?->value,
                ]);
            }

            throw $excecao;
        }

        if ($publicada) {
            Log::info('Processamento da solicitação concluído.', [
                ...$this->contextoTentativa($dados, $tentativa),
                'situacao_solicitacao' => SituacaoSolicitacao::PROCESSADA->value,
            ]);
        }
    }

    public function encerrarPorFalha(FalhaDefinitivaProcessamentoDTO $dados): void
    {
        $encerramento = DB::transaction(function () use ($dados): ?array {
            $solicitacao = $this->solicitacaoRepository->buscarParaProcessamento(
                $dados->solicitacaoId,
                $dados->cicloProcessamento,
            );

            if ($solicitacao === null) {
                return null;
            }

            $ultimaTentativa = $this->tentativaRepository->ultimaTentativa($dados->solicitacaoId, $dados->cicloProcessamento);

            if ($dados->numeroReservaFila !== null && $dados->numeroReservaFila < ($ultimaTentativa['numero_tentativa'] ?? 0)) {
                return null;
            }

            $interrompidas = $this->tentativaRepository->interromperEmAndamento(
                $dados->solicitacaoId,
                $dados->cicloProcessamento,
                now(),
                $dados->erro,
            );
            $this->solicitacaoRepository->atualizarSituacao($solicitacao, SituacaoSolicitacao::FALHA);

            return [
                'ultima_tentativa' => $ultimaTentativa,
                'interrompidas' => $interrompidas,
            ];
        });

        if ($encerramento !== null) {
            $this->registrarInterrupcoes($dados, $encerramento['interrompidas'], $dados->erro);
            Log::error('Ciclo de processamento encerrado com falha definitiva.', [
                ...$this->contextoTentativa($dados, $encerramento['ultima_tentativa']),
                'erro' => $dados->erro,
                'situacao_solicitacao' => SituacaoSolicitacao::FALHA->value,
            ]);
        }
    }

    /** @return list<ResultadoAnaliseDespesaDTO> */
    public function analisar(AnalisarSolicitacaoDTO $dados): array
    {
        $despesas = $this->despesaRepository->listarDaSolicitacao($dados->solicitacaoId);

        if ($despesas === []) {
            throw new UnexpectedValueException('A solicitação não possui despesas para análise.');
        }

        $comprovantes = [];

        foreach ($despesas as $despesa) {
            $comprovante = Str::trim($despesa['numero_comprovante'] ?? '');

            if (
                $despesa['valor_centavos'] === null ||
                $despesa['valor_centavos'] < 1 ||
                $despesa['data_despesa'] === null ||
                $comprovante === ''
            ) {
                throw new UnexpectedValueException('A solicitação contém uma despesa incompleta para análise.');
            }

            $comprovantes[$despesa['id']] = $comprovante;
        }

        $ocorrencias = array_count_values($comprovantes);
        $resultados = [];

        foreach ($despesas as $despesa) {
            $motivos = [];

            if ($despesa['valor_centavos'] > self::LIMITE_DESPESA_CENTAVOS) {
                $motivos[] = CodigoMotivoReprovacao::VALOR_ACIMA_LIMITE;
            }

            if ($despesa['data_despesa'] > $dados->dataReferencia) {
                $motivos[] = CodigoMotivoReprovacao::DATA_FUTURA;
            }

            if ($ocorrencias[$comprovantes[$despesa['id']]] > 1) {
                $motivos[] = CodigoMotivoReprovacao::COMPROVANTE_DUPLICADO;
            }

            $resultados[] = new ResultadoAnaliseDespesaDTO(
                despesaId: $despesa['id'],
                valorCentavos: $despesa['valor_centavos'],
                resultado: $motivos === [] ? ResultadoDespesa::APROVADA : ResultadoDespesa::REPROVADA,
                motivos: $motivos,
            );
        }

        return $resultados;
    }

    /** @return array{id: int, numero_tentativa: int, data_referencia: string, interrompidas: list<array{id: int, numero_tentativa: int, data_referencia: string}>}|null */
    private function iniciarTentativa(ProcessarSolicitacaoDTO $dados): ?array
    {
        return DB::transaction(function () use ($dados): ?array {
            $solicitacao = $this->solicitacaoRepository->buscarParaProcessamento(
                $dados->solicitacaoId,
                $dados->cicloProcessamento,
            );

            if ($solicitacao === null) {
                return null;
            }

            $ultimaTentativa = $this->tentativaRepository->ultimaTentativa(
                $dados->solicitacaoId,
                $dados->cicloProcessamento,
            );
            $numeroUltimaTentativa = $ultimaTentativa['numero_tentativa'] ?? 0;

            if ($numeroUltimaTentativa >= self::LIMITE_TENTATIVAS) {
                if ($solicitacao->situacao === SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO) {
                    $this->solicitacaoRepository->atualizarSituacao($solicitacao, SituacaoSolicitacao::FALHA);
                }

                Log::warning('Entrega ignorada por limite de tentativas.', $this->contextoTentativa($dados, $ultimaTentativa));

                return null;
            }

            if ($solicitacao->situacao === SituacaoSolicitacao::PROCESSANDO && $dados->numeroReservaFila === 1) {
                Log::info('Entrega repetida ignorada durante o processamento.', $this->contextoTentativa($dados, $ultimaTentativa));

                return null;
            }

            $inicio = now();
            $interrompidas = $this->tentativaRepository->interromperEmAndamento(
                $dados->solicitacaoId,
                $dados->cicloProcessamento,
                $inicio,
                'Tentativa substituída antes da conclusão.',
            );
            $this->solicitacaoRepository->atualizarSituacao($solicitacao, SituacaoSolicitacao::PROCESSANDO);

            $tentativa = $this->tentativaRepository->iniciar(
                $dados->solicitacaoId,
                $dados->cicloProcessamento,
                $numeroUltimaTentativa + 1,
                $inicio,
            );

            return [...$tentativa, 'interrompidas' => $interrompidas];
        });
    }

    /** @param list<ResultadoAnaliseDespesaDTO> $resultados */
    private function consolidar(array $resultados): ResultadoConsolidadoDTO
    {
        $totalAprovado = 0;
        $totalReprovado = 0;
        $quantidadeAprovada = 0;
        $quantidadeReprovada = 0;

        foreach ($resultados as $resultado) {
            if ($resultado->resultado === ResultadoDespesa::APROVADA) {
                $totalAprovado += $resultado->valorCentavos;
                $quantidadeAprovada++;
            } else {
                $totalReprovado += $resultado->valorCentavos;
                $quantidadeReprovada++;
            }
        }

        return new ResultadoConsolidadoDTO(
            totalSolicitadoCentavos: $totalAprovado + $totalReprovado,
            totalAprovadoCentavos: $totalAprovado,
            totalReprovadoCentavos: $totalReprovado,
            quantidadeAprovada: $quantidadeAprovada,
            quantidadeReprovada: $quantidadeReprovada,
        );
    }

    private function registrarFalha(
        ProcessarSolicitacaoDTO $dados,
        int $tentativaId,
        int $numeroTentativa,
        Throwable $excecao,
    ): ?SituacaoSolicitacao {
        return DB::transaction(function () use ($dados, $tentativaId, $numeroTentativa, $excecao): ?SituacaoSolicitacao {
            $solicitacao = $this->solicitacaoRepository->buscarParaProcessamento(
                $dados->solicitacaoId,
                $dados->cicloProcessamento,
            );

            if ($solicitacao === null || ! $this->tentativaRepository->estaEmAndamento($tentativaId)) {
                return null;
            }

            $this->tentativaRepository->finalizar($tentativaId, SituacaoTentativa::FALHA, now(), $excecao::class);
            $situacao = $numeroTentativa >= self::LIMITE_TENTATIVAS
                ? SituacaoSolicitacao::FALHA
                : SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO;

            $this->solicitacaoRepository->atualizarSituacao($solicitacao, $situacao);

            return $situacao;
        });
    }

    /** @param array{id: int, numero_tentativa: int, data_referencia: string}|null $tentativa */
    private function contextoTentativa(ProcessarSolicitacaoDTO|FalhaDefinitivaProcessamentoDTO $dados, ?array $tentativa): array
    {
        return [
            'solicitacao_id' => $dados->solicitacaoId,
            'ciclo' => $dados->cicloProcessamento,
            'job_uuid' => $dados->jobUuid,
            'numero_reserva_fila' => $dados->numeroReservaFila,
            'tentativa_id' => $tentativa['id'] ?? null,
            'numero_tentativa' => $tentativa['numero_tentativa'] ?? null,
            'data_referencia' => $tentativa['data_referencia'] ?? null,
            'telescope' => [
                'solicitacao:'.$dados->solicitacaoId,
                'ciclo:'.$dados->solicitacaoId.':'.$dados->cicloProcessamento,
            ],
        ];
    }

    /** @param list<array{id: int, numero_tentativa: int, data_referencia: string}> $interrompidas */
    private function registrarInterrupcoes(
        ProcessarSolicitacaoDTO|FalhaDefinitivaProcessamentoDTO $dados,
        array $interrompidas,
        string $motivo,
    ): void {
        foreach ($interrompidas as $interrompida) {
            Log::warning('Tentativa de processamento interrompida.', [
                ...$this->contextoTentativa($dados, $interrompida),
                'erro' => $motivo,
                'situacao_tentativa' => SituacaoTentativa::INTERROMPIDA->value,
            ]);
        }
    }
}
