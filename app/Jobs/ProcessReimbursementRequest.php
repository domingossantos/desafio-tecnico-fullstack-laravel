<?php

namespace App\Jobs;

use App\Actions\ReimbursementRequests\ProcessRequest;
use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessReimbursementRequest implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(
        public string $requestUuid,
    ) {}

    public function tries(): int
    {
        return max(1, (int) config('reimbursement.job_tries', 3));
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        $backoff = config('reimbursement.job_backoff', [5, 15]);
        $backoff = is_array($backoff) ? $backoff : [$backoff];

        return array_values(array_map(
            static fn (mixed $seconds): int => max(0, (int) $seconds),
            $backoff,
        ));
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [
            (new WithoutOverlapping($this->requestUuid))->releaseAfter(5)->expireAfter(300),
        ];
    }

    public function handle(ProcessRequest $processRequest): void
    {
        $processRequest->handle($this->requestUuid);
    }

    /**
     * Executado pelo worker quando o job esgota as tentativas automáticas.
     *
     * Nunca sobrescreve solicitações já processadas e não apaga o histórico
     * de tentativas; apenas registra a falha técnica definitiva.
     */
    public function failed(Throwable $exception): void
    {
        $previousStatus = 'não encontrada';
        $updatedToFailed = false;

        DB::transaction(function () use (&$previousStatus, &$updatedToFailed): void {
            $request = ReimbursementRequest::query()
                ->whereKey($this->requestUuid)
                ->lockForUpdate()
                ->first();

            if ($request === null) {
                return;
            }

            $previousStatus = $request->status?->value ?? 'desconhecido';

            if (in_array($request->status, [RequestStatus::Pending, RequestStatus::Processing], true)) {
                $request->forceFill(['status' => RequestStatus::Failed])->save();
                $updatedToFailed = true;
            }
        });

        Log::error('Falha técnica definitiva no processamento da solicitação de reembolso.', [
            'request_uuid' => $this->requestUuid,
            'previous_status' => $previousStatus,
            'updated_to_failed' => $updatedToFailed,
            'error' => $exception->getMessage(),
            'exception' => $exception::class,
        ]);
    }
}
