<?php

namespace App\Services\Implementation;

use App\DTOs\ExpenseAnalysisDTO;
use App\Enums\ExpenseStatus;
use App\Enums\RejectionReason;
use App\Models\Expense;
use App\Services\Contracts\ExpenseAnalyzerInterface;
use Carbon\CarbonInterface;

/**
 * Regras de negócio do RF04. Lógica pura: recebe as despesas e a data do
 * processamento e devolve o resultado, sem tocar no banco nem na fila.
 * Quem grava o resultado é o Job.
 */
class ExpenseAnalyzerService implements ExpenseAnalyzerInterface
{
    /** Limite por despesa, em centavos (R$ 500,00). */
    public const MAX_AMOUNT_CENTS = 50000;

    /**
     * @param iterable<Expense> $expenses despesas de UMA solicitação
     * @param CarbonInterface $processedAt
     * @return ExpenseAnalysisDTO
     */
    public function analyze(iterable $expenses, CarbonInterface $processedAt): ExpenseAnalysisDTO
    {
        $expenses = collect($expenses);

        // Quantas vezes cada número de comprovante aparece na solicitação.
        $receiptCount = $expenses->countBy(fn ($expense) => trim($expense->receipt_number));

        $results = [];
        $requested = $approved = $rejected = 0;
        $approvedCount = $rejectedCount = 0;

        foreach ($expenses as $expense) {
            $cents = $this->toCents($expense->amount);
            $reasons = [];

            if ($cents > self::MAX_AMOUNT_CENTS) {
                $reasons[] = RejectionReason::AMOUNT_EXCEEDED->value;
            }

            // Compara só a data (sem hora): "posterior à data do processamento".
            if ($expense->expense_date->copy()->startOfDay()->gt($processedAt->copy()->startOfDay())) {
                $reasons[] = RejectionReason::FUTURE_DATE->value;
            }

            // Todas as ocorrências do comprovante repetido são reprovadas.
            if ($receiptCount[trim($expense->receipt_number)] > 1) {
                $reasons[] = RejectionReason::DUPLICATE_RECEIPT->value;
            }

            $requested += $cents;

            if ($reasons === []) {
                $approved += $cents;
                $approvedCount++;
                $status = ExpenseStatus::APPROVED;
            } else {
                $rejected += $cents;
                $rejectedCount++;
                $status = ExpenseStatus::REJECTED;
            }

            $results[$expense->id] = ['status' => $status, 'reasons' => $reasons];
        }


        return ExpenseAnalysisDTO::fromArray([
            'results' => $results,
            'total_requested' => $this->fromCents($requested),
            'total_approved' => $this->fromCents($approved),
            'total_rejected' => $this->fromCents($rejected),
            'approved_count' => $approvedCount,
            'rejected_count' => $rejectedCount,
        ]);
    }

    /** "150.50" -> 15050. Somar em centavos inteiros evita erro de ponto flutuante. */
    private function toCents(string|float|int $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    /** 65000 -> "650.00" */
    private function fromCents(int $cents): string
    {
        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }
}
