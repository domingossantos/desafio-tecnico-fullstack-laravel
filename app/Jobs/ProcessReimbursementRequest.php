<?php

namespace App\Jobs;

use App\Actions\ReimbursementRequests\ProcessRequest;
use App\Enums\AttemptStatus;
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
use Illuminate\Support\Str;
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
     * de tentativas; encerra tentativas `running` órfãs e registra a falha
     * técnica definitiva.
     */
    public function failed(Throwable $exception): void
    {
        $previousStatus = 'não encontrada';
        $updatedToFailed = false;

        $message = trim($exception->getMessage()) !== ''
            ? $exception->getMessage()
            : $exception::class;
        $error = Str::limit($message, 5000, '');

        DB::transaction(function () use (&$previousStatus, &$updatedToFailed, $error): void {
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

                $finishedAt = now();

                $request->processingAttempts()
                    ->where('status', AttemptStatus::Running->value)
                    ->update([
                        'status' => AttemptStatus::Failed->value,
                        'finished_at' => $finishedAt,
                        'error' => $error,
                        'updated_at' => $finishedAt,
                    ]);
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
