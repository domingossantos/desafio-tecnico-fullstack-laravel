<?php

namespace App\Jobs;

use App\Actions\ProcessRequest;
use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessReimbursementRequest implements ShouldQueue
{
    use Queueable;

    /** Total de tentativas antes de marcar a solicitação como "Falha". */
    public int $tries = 3;

    /** Espera, em segundos, antes de cada nova tentativa. */
    public array $backoff = [10, 30, 60];

    public function __construct(public int $requestId) {}

    /**
     * Nunca processa a mesma solicitação em dois workers ao mesmo tempo. Uma cópia
     * que chegar enquanto outra roda é descartada (a que está rodando conclui o
     * trabalho). O lock expira sozinho se um worker morrer no meio.
     *
     * @return array<int, object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping((string) $this->requestId))->dontRelease()->expireAfter(180),
        ];
    }

    public function handle(ProcessRequest $processRequest): void
    {
        $processRequest->handle($this->requestId);
    }

    /**
     * Chamado depois da última tentativa: a falha é técnica, então a solicitação
     * vai para "Falha" e pode ser reprocessada.
     */
    public function failed(?Throwable $exception): void
    {
        ReimbursementRequest::whereKey($this->requestId)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Processing])
            ->update(['status' => RequestStatus::Failed, 'updated_at' => now()]);

        Log::error('Falha ao processar solicitação de reembolso.', [
            'reimbursement_request_id' => $this->requestId,
            'error' => $exception?->getMessage(),
        ]);
    }
}
