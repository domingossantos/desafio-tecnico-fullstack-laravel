<?php

namespace App\Jobs;

use App\DTOs\FalhaDefinitivaProcessamentoDTO;
use App\DTOs\ProcessarSolicitacaoDTO;
use App\Services\ProcessamentoReembolsoService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessarSolicitacaoReembolso implements ShouldQueue
{
    use Queueable;

    public int $tries = ProcessamentoReembolsoService::LIMITE_TENTATIVAS;

    public array $backoff = [10, 30];

    public int $timeout = 60;

    public function __construct(
        public readonly int $solicitacaoId,
        public readonly int $cicloProcessamento,
    ) {
        $this->onConnection('database');
        $this->onQueue('reembolsos');
        $this->beforeCommit();
    }

    public function handle(ProcessamentoReembolsoService $processamentoService): void
    {
        $processamentoService->processar(new ProcessarSolicitacaoDTO(
            solicitacaoId: $this->solicitacaoId,
            cicloProcessamento: $this->cicloProcessamento,
            numeroReservaFila: $this->job !== null ? $this->attempts() : null,
            jobUuid: $this->job?->uuid(),
        ));
    }

    public function failed(?Throwable $excecao): void
    {
        app(ProcessamentoReembolsoService::class)->encerrarPorFalha(new FalhaDefinitivaProcessamentoDTO(
            solicitacaoId: $this->solicitacaoId,
            cicloProcessamento: $this->cicloProcessamento,
            erro: $excecao !== null ? $excecao::class : 'Processamento encerrado com falha.',
            numeroReservaFila: $this->job !== null ? $this->attempts() : null,
            jobUuid: $this->job?->uuid(),
        ));
    }

    /** @return list<string> */
    public function tags(): array
    {
        return [
            'solicitacao:'.$this->solicitacaoId,
            'ciclo:'.$this->solicitacaoId.':'.$this->cicloProcessamento,
        ];
    }
}
