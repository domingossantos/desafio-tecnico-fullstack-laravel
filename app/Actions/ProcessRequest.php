<?php

namespace App\Actions;

use App\Domain\ExpenseAnalyzer;
use App\Enums\AttemptStatus;
use App\Enums\RequestStatus;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Processa uma solicitação enviada: aplica o ExpenseAnalyzer e grava o resultado
 * de cada despesa e os totais. Chamada pelo job ProcessReimbursementRequest.
 *
 * - Idempotente: se a solicitação já está "processed", não faz nada.
 * - A análise inteira roda numa transação, com a solicitação travada
 *   (lockForUpdate): ou grava tudo, ou nada.
 * - Cada tentativa fica registrada em processing_attempts, inclusive as que falham.
 */
class ProcessRequest
{
    public function __construct(private ExpenseAnalyzer $analyzer) {}

    public function handle(int $requestId): void
    {
        $request = ReimbursementRequest::find($requestId);

        if ($request === null || $request->status === RequestStatus::Processed) {
            return;
        }

        // "pending" ou uma nova tentativa de "processing" passam a "processing".
        $started = ReimbursementRequest::whereKey($requestId)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Processing])
            ->update(['status' => RequestStatus::Processing, 'updated_at' => now()]);

        if ($started === 0) {
            return;
        }

        $attempt = $request->processingAttempts()->create([
            'attempt' => (int) $request->processingAttempts()->max('attempt') + 1,
            'status' => AttemptStatus::Running,
            'started_at' => now(),
        ]);

        try {
            DB::transaction(fn () => $this->analyze($requestId, $attempt));
        } catch (Throwable $e) {
            $attempt->update([
                'status' => AttemptStatus::Failed,
                'finished_at' => now(),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function analyze(int $requestId, ProcessingAttempt $attempt): void
    {
        $request = ReimbursementRequest::whereKey($requestId)->lockForUpdate()->firstOrFail();

        if ($request->status === RequestStatus::Processed) {
            $attempt->update(['status' => AttemptStatus::Succeeded, 'finished_at' => now()]);

            return;
        }

        if ($this->shouldSimulateFailure()) {
            throw new RuntimeException('Falha simulada no processamento (REIMBURSEMENT_SIMULATE_FAILURE).');
        }

        $processedAt = now();
        $analysis = $this->analyzer->analyze($request->expenses()->orderBy('id')->get(), $processedAt);

        foreach ($analysis->verdicts as $verdict) {
            $verdict->expense->forceFill([
                'result' => $verdict->result,
                'rejection_reasons' => $verdict->reasons === [] ? null : $verdict->reasons,
            ])->save();
        }

        $request->forceFill([
            'status' => RequestStatus::Processed,
            'processed_at' => $processedAt,
            'total_requested_cents' => $analysis->totalRequestedCents,
            'total_approved_cents' => $analysis->totalApprovedCents,
            'total_rejected_cents' => $analysis->totalRejectedCents,
            'approved_count' => $analysis->approvedCount,
            'rejected_count' => $analysis->rejectedCount,
        ])->save();

        $attempt->update(['status' => AttemptStatus::Succeeded, 'finished_at' => now()]);
    }

    private function shouldSimulateFailure(): bool
    {
        return app()->isLocal() && config('reimbursements.simulate_failure');
    }
}
