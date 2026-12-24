<?php

namespace App\Services;

use App\Domain\ExpenseAnalyzer;
use App\Enums\ReimbursementStatus;
use App\Models\ProcessingAttempt;
use App\Models\Reimbursement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ReimbursementProcessor
{
    public function __construct(private ExpenseAnalyzer $analyzer) {}

    public function process(int $id, string $runUuid): void
    {
        $token = $this->claim($id, $runUuid);

        if ($token === null) {
            return;
        }

        try {
            $this->analyze($id, $token);
        } catch (Throwable $e) {
            $this->recordFailure($id, $token, $e);

            throw $e;
        }
    }

    /** Chamado quando a fila desiste do job. */
    public function markAsFailed(int $id, string $runUuid, ?Throwable $e): void
    {
        DB::transaction(function () use ($id, $runUuid, $e) {
            $reimbursement = Reimbursement::lockForUpdate()->find($id);

            if (! $reimbursement
                || $reimbursement->run_uuid !== $runUuid
                || ! $reimbursement->status->inProgress()) {
                return;
            }

            $this->closeRunningAttempts($reimbursement, $e?->getMessage());

            $reimbursement->status = ReimbursementStatus::Failed;
            $reimbursement->processing_token = null;
            $reimbursement->save();
        });

        Log::error('Falha definitiva no processamento do reembolso.', [
            'reimbursement_id' => $id,
            'exception' => $e,
        ]);
    }

    /** Transação curta, para que a situação "Processando" fique visível. */
    private function claim(int $id, string $runUuid): ?string
    {
        return DB::transaction(function () use ($id, $runUuid) {
            $reimbursement = Reimbursement::lockForUpdate()->find($id);

            if (! $reimbursement
                || $reimbursement->run_uuid !== $runUuid
                || ! $reimbursement->status->inProgress()) {
                return null;
            }

            // Execução anterior ainda "running" foi interrompida ou será descartada pelo token.
            $this->closeRunningAttempts($reimbursement, 'Execução interrompida ou substituída.');

            $token = (string) Str::uuid();

            $reimbursement->status = ReimbursementStatus::Processing;
            $reimbursement->processing_token = $token;
            $reimbursement->save();

            $reimbursement->attempts()->create([
                'attempt_number' => (int) $reimbursement->attempts()->max('attempt_number') + 1,
                'run_uuid' => $runUuid,
                'token' => $token,
                'status' => 'running',
                'started_at' => now(),
            ]);

            return $token;
        });
    }

    /** Todos os resultados são gravados na mesma transação: tudo ou nada. */
    private function analyze(int $id, string $token): void
    {
        DB::transaction(function () use ($id, $token) {
            $reimbursement = Reimbursement::lockForUpdate()->findOrFail($id);

            if ($reimbursement->processing_token !== $token) {
                return; // outra execução assumiu
            }

            $expenses = $reimbursement->expenses()->get()->keyBy('id');

            $result = $this->analyzer->analyze(
                $expenses->map(fn ($e) => [
                    'amount_cents' => (int) $e->amount_cents,
                    'date' => $e->expense_date->format('Y-m-d'),
                    'receipt' => $e->receipt_number,
                ])->all(),
                now(config('reimbursements.timezone'))->toDateString(),
            );

            foreach ($result['items'] as $expenseId => $reasons) {
                $expenses[$expenseId]->forceFill([
                    'result' => $reasons === [] ? 'approved' : 'rejected',
                    'rejection_reasons' => $reasons,
                ])->save();
            }

            // Ponto de falha proposital, após as primeiras escritas, para exercitar o rollback.
            if (config('reimbursements.simulate_failure') && ! app()->isProduction()) {
                throw new RuntimeException('Falha técnica simulada (REIMBURSEMENT_SIMULATE_FAILURE).');
            }

            $reimbursement->forceFill([
                'status' => ReimbursementStatus::Processed,
                'total_cents' => $result['requested'],
                'approved_cents' => $result['approved'],
                'rejected_cents' => $result['rejected'],
                'approved_count' => $result['approved_count'],
                'rejected_count' => $result['rejected_count'],
                'processing_token' => null,
                'processed_at' => now(),
            ])->save();

            ProcessingAttempt::where('token', $token)->update(['status' => 'succeeded', 'finished_at' => now()]);
        });
    }

    private function recordFailure(int $id, string $token, Throwable $e): void
    {
        Log::warning('Tentativa de processamento falhou.', ['reimbursement_id' => $id, 'exception' => $e]);

        DB::transaction(function () use ($id, $token, $e) {
            $reimbursement = Reimbursement::lockForUpdate()->find($id);

            ProcessingAttempt::where('token', $token)->where('status', 'running')->update([
                'status' => 'failed',
                'error_message' => Str::limit($e->getMessage(), 1000),
                'finished_at' => now(),
            ]);

            if ($reimbursement?->processing_token === $token) {
                $reimbursement->status = ReimbursementStatus::Pending;
                $reimbursement->processing_token = null;
                $reimbursement->save();
            }
        });
    }

    private function closeRunningAttempts(Reimbursement $reimbursement, ?string $message): void
    {
        $reimbursement->attempts()->where('status', 'running')->update([
            'status' => 'failed',
            'error_message' => Str::limit($message ?? 'Erro desconhecido.', 1000),
            'finished_at' => now(),
        ]);
    }
}
