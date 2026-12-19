<?php

namespace App\Domain;

use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Models\Expense;
use DateTimeInterface;

/**
 * Regras de aprovação das despesas (RF04). Não acessa o banco nem altera as
 * despesas recebidas: só lê valor, data e comprovante e devolve o resultado.
 *
 * Uma despesa é reprovada quando:
 * - o valor passa de R$ 500,00;
 * - a data é posterior à data do processamento;
 * - o comprovante aparece mais de uma vez na solicitação (todas as ocorrências
 *   são reprovadas; espaços e maiúsculas/minúsculas são ignorados).
 */
class ExpenseAnalyzer
{
    public const LIMIT_CENTS = 50_000;

    /**
     * @param  iterable<Expense>  $expenses  Despesas de uma mesma solicitação.
     */
    public function analyze(iterable $expenses, DateTimeInterface $processedAt): ExpenseAnalysis
    {
        $expenses = is_array($expenses) ? array_values($expenses) : iterator_to_array($expenses, false);
        $processedOn = $processedAt->format('Y-m-d');
        $receiptCounts = array_count_values(array_map($this->normalizeReceipt(...), $expenses));

        $verdicts = array_map(function (Expense $expense) use ($processedOn, $receiptCounts) {
            $reasons = [];

            if ($expense->amount_cents > self::LIMIT_CENTS) {
                $reasons[] = RejectionReason::AmountAboveLimit;
            }

            if ($expense->spent_on->format('Y-m-d') > $processedOn) {
                $reasons[] = RejectionReason::DateAfterProcessing;
            }

            if ($receiptCounts[$this->normalizeReceipt($expense)] > 1) {
                $reasons[] = RejectionReason::DuplicateReceipt;
            }

            return new ExpenseVerdict(
                expense: $expense,
                result: $reasons === [] ? ExpenseResult::Approved : ExpenseResult::Rejected,
                reasons: $reasons,
            );
        }, $expenses);

        return new ExpenseAnalysis($verdicts);
    }

    private function normalizeReceipt(Expense $expense): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', $expense->receipt_number));
    }
}
