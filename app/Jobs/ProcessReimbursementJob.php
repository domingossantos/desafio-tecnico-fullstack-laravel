<?php

namespace App\Jobs;

use App\DTOs\ExpenseAsyncDTO;
use App\DTOs\ProcessingAttemptDTO;
use App\DTOs\ReimbursementDTO;
use App\Enums\AttemptStatus;
use App\Enums\RequestStatus;
use App\Models\ProcessingAttempt;
use App\Services\Contracts\ExpenseAnalyzerInterface;
use App\Services\Contracts\ExpenseServiceInterface;
use App\Services\Contracts\ProcessingAttemptServiceInterface;
use App\Services\Contracts\ReimbursementServiceInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Análise assíncrona da solicitação (RF03/RF04/RF07). Roda no worker.
 *
 * Fluxo: pending -> processing -> processed. Se der erro técnico a execução
 * volta para pending (para a próxima tentativa) e, esgotadas as tentativas, vira failed.
 */
class ProcessReimbursementJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    /** Tentativas automáticas antes de marcar como falha (RF07). */
    public int $tries = 3;

    /** Segundos de espera entre as tentativas. */
    public array $backoff = [10, 60];

    public int $timeout = 120;


    public function __construct(public int $reimbursementId){}

    public function handle(
        ExpenseAnalyzerInterface $analyzer,
        ReimbursementServiceInterface $reimbursementService,
        ExpenseServiceInterface $expenseService,
        ProcessingAttemptServiceInterface $processingAttemptService
    ): void {
        $attempt = $this->start($reimbursementService, $processingAttemptService);
        if ($attempt === null) {
            return;
        }

        try {
            DB::transaction(function () use ($analyzer, $attempt, $reimbursementService, $expenseService, $processingAttemptService) {
                $request = $reimbursementService->findForProcessing($this->reimbursementId);
                if ($request->status !== RequestStatus::PROCESSING) {
                    return;
                }
                $expenses = $request->expenses;

                $analyzerDTO = $analyzer->analyze($expenses, now());

                foreach ($expenses as $expense) {
                    $expenseDTO = ExpenseAsyncDTO::fromArray([
                        'status' => $analyzerDTO->results[$expense->id]['status'],
                        'rejection_reasons' => $analyzerDTO->results[$expense->id]['reasons'] ?: null,
                    ]);
                    $expenseService->updateAsync($expenseDTO, $expense);
                }

                $reimbursementDTO = ReimbursementDTO::fromArray([
                    'status' => RequestStatus::PROCESSED,
                    'processed_at' => now(),
                    'total_requested' => $analyzerDTO->total_requested,
                    'total_approved' => $analyzerDTO->total_approved,
                    'total_rejected' => $analyzerDTO->total_rejected,
                    'approved_count' => $analyzerDTO->approved_count,
                    'rejected_count' => $analyzerDTO->rejected_count
                ]);

                $reimbursementService->updateProcessedRequest($request, $reimbursementDTO);

                $processingAttemptService->update(ProcessingAttemptDTO::fromArray([
                    'status' => AttemptStatus::Succeeded,
                    'finished_at' => now(),
                ]), $attempt);
            });
        } catch (Throwable $e) {
            // Fora da transação acima (já revertida): o registro da falha precisa persistir.
            $this->registerFailure($attempt, $reimbursementService, $processingAttemptService, $e);
            Log::error('Falha ao processar solicitação de reembolso', [
                'reimbursement_id' => $this->reimbursementId,
                'attempt' => $attempt->attempt,
                'exception' => $e,
            ]);

            throw $e;
        }
    }

    /** O Laravel chama este método com a exceção ao esgotar as tentativas (sem injeção de dependências). */
    public function failed(Throwable $e): void
    {
        $reimbursementService = app(ReimbursementServiceInterface::class);
        $processingAttemptService = app(ProcessingAttemptServiceInterface::class);

        DB::transaction(function () use ($e, $reimbursementService, $processingAttemptService) {
            $request = $reimbursementService->findForProcessing($this->reimbursementId);
            if ($request->status === RequestStatus::PROCESSED) {
                return;
            }

            $reimbursementService->updateFailedRequest($request);

            // Garante que a última tentativa não fique como "em execução".
            $attempt = $processingAttemptService->findInProgress($this->reimbursementId);
            if ($attempt !== null) {
                $processingAttemptService->update(ProcessingAttemptDTO::fromArray([
                    'status' => AttemptStatus::Failed->value,
                    'error_message' => mb_substr($e->getMessage(), 0, 1000),
                    'finished_at' => now(),
                ]), $attempt);
            }
        });

        Log::error('Solicitação de reembolso marcada como falha após esgotar as tentativas', [
            'reimbursement_id' => $this->reimbursementId,
            'exception' => $e,
        ]);
    }

    /**
     * Reserva a execução: só passa se a solicitação estiver "pending".
     * O lockForUpdate (dentro da transação) impede que dois workers peguem a mesma solicitação.
     */
    private function start(
        ReimbursementServiceInterface $reimbursementService,
        ProcessingAttemptServiceInterface $processingAttemptService
    ): ?ProcessingAttempt {
        return DB::transaction(function () use ($reimbursementService, $processingAttemptService) {
            $request = $reimbursementService->findForProcessing($this->reimbursementId);

            if ($request->status !== RequestStatus::PENDING) {
                return null;
            }

            $reimbursementService->updateProcessInProgressRequest($request);

            return $processingAttemptService->create(ProcessingAttemptDTO::fromArray([
                'reimbursement_request_id' => $request->id,
                'attempt' => $processingAttemptService->nextAttemptNumber($this->reimbursementId),
                'status' => AttemptStatus::Started,
                'started_at' => now(),
            ]));
        });
    }

    private function registerFailure(
        ProcessingAttempt $attempt,
        ReimbursementServiceInterface $reimbursementService,
        ProcessingAttemptServiceInterface $processingAttemptService,
        Throwable $e
    ): void {
        DB::transaction(function () use ($attempt, $e, $reimbursementService, $processingAttemptService) {
            $processingAttemptService->update(ProcessingAttemptDTO::fromArray([
                'status' => AttemptStatus::Failed->value,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'finished_at' => now(),
            ]), $attempt);

            $reimbursement = $reimbursementService->findForProcessing($this->reimbursementId);
            $reimbursementService->updatePendingRequest($reimbursement);
        });
    }
}
