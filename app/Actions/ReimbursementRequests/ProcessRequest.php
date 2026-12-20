<?php

namespace App\Actions\ReimbursementRequests;

use App\Domain\ExpenseAnalyzer;
use App\Enums\AttemptStatus;
use App\Enums\RequestStatus;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProcessRequest
{
    /**
     * Executa a análise assíncrona RF04 de uma solicitação pendente/processando.
     *
     * Idempotente: solicitações em outros status são ignoradas; tentativas
     * órfãs em andamento são encerradas como falha antes de registrar a nova.
     */
    public function handle(string $requestUuid): void
    {
        $attemptUuid = null;

        try {
            $attemptUuid = DB::transaction(function () use ($requestUuid): ?string {
                $request = ReimbursementRequest::query()
                    ->whereKey($requestUuid)
                    ->lockForUpdate()
                    ->first();

                if ($request === null || ! in_array($request->status, [RequestStatus::Pending, RequestStatus::Processing], true)) {
                    return null;
                }

                $startedAt = now();

                $request->processingAttempts()
                    ->where('status', AttemptStatus::Running->value)
                    ->update([
                        'status' => AttemptStatus::Failed->value,
                        'finished_at' => $startedAt,
                        'error' => 'Tentativa interrompida antes da conclusão.',
                        'updated_at' => $startedAt,
                    ]);

                $nextAttempt = ((int) $request->processingAttempts()->max('attempt')) + 1;

                $attempt = $request->processingAttempts()->create([
                    'attempt' => $nextAttempt,
                    'status' => AttemptStatus::Running,
                    'started_at' => $startedAt,
                ]);

                ReimbursementRequest::query()
                    ->whereKey($request->getKey())
                    ->whereIn('status', [RequestStatus::Pending->value, RequestStatus::Processing->value])
                    ->update([
                        'status' => RequestStatus::Processing->value,
                        'updated_at' => $startedAt,
                    ]);

                return $attempt->getKey();
            });

            if ($attemptUuid === null) {
                return;
            }

            // A simulação é uma ferramenta de desenvolvimento/teste e nunca deve
            // derrubar o processamento em produção, mesmo com a flag habilitada.
            if (! app()->isProduction() && (bool) config('reimbursement.simulate_failure', false)) {
                throw new RuntimeException('Falha técnica simulada no processamento da solicitação de reembolso.');
            }

            DB::transaction(function () use ($requestUuid, $attemptUuid): void {
                $request = ReimbursementRequest::query()
                    ->whereKey($requestUuid)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($request->status !== RequestStatus::Processing) {
                    ProcessingAttempt::query()
                        ->whereKey($attemptUuid)
                        ->update([
                            'status' => AttemptStatus::Failed->value,
                            'finished_at' => now(),
                            'error' => 'Processamento ignorado: a solicitação não está mais em processamento.',
                            'updated_at' => now(),
                        ]);

                    return;
                }

                $processedAt = now();
                $analysis = (new ExpenseAnalyzer)->analyze(
                    $request->expenses()->get(),
                    $processedAt,
                );

                foreach ($analysis->verdicts as $verdict) {
                    $verdict->expense->forceFill([
                        'result' => $verdict->result,
                        'rejection_reasons' => $verdict->reasons === [] ? null : $verdict->reasons,
                    ])->save();
                }

                $request->forceFill([
                    'total_requested_cents' => $analysis->totalRequestedCents,
                    'total_approved_cents' => $analysis->totalApprovedCents,
                    'total_rejected_cents' => $analysis->totalRejectedCents,
                    'approved_count' => $analysis->approvedCount,
                    'rejected_count' => $analysis->rejectedCount,
                    'status' => RequestStatus::Processed,
                    'processed_at' => $processedAt,
                ])->save();

                ProcessingAttempt::query()
                    ->whereKey($attemptUuid)
                    ->update([
                        'status' => AttemptStatus::Succeeded->value,
                        'finished_at' => now(),
                        'error' => null,
                        'updated_at' => now(),
                    ]);
            });
        } catch (Throwable $exception) {
            if ($attemptUuid !== null) {
                $message = trim($exception->getMessage()) !== ''
                    ? $exception->getMessage()
                    : $exception::class;
                $error = Str::limit($message, 5000, '');

                DB::transaction(function () use ($attemptUuid, $error): void {
                    $attempt = ProcessingAttempt::query()
                        ->whereKey($attemptUuid)
                        ->lockForUpdate()
                        ->first();

                    if ($attempt !== null && $attempt->status === AttemptStatus::Running) {
                        $attempt->forceFill([
                            'status' => AttemptStatus::Failed,
                            'finished_at' => now(),
                            'error' => $error,
                        ])->save();
                    }
                });
            }

            throw $exception;
        }
    }
}
