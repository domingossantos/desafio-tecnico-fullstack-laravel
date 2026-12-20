<?php

namespace App\Domain;

use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Models\Expense;
use Carbon\CarbonImmutable;
use DateTimeInterface;

final class ExpenseAnalyzer
{
    /**
     * Limite de valor por despesa: R$ 500,00 em centavos.
     */
    public const AMOUNT_LIMIT_CENTS = 50_000;

    /**
     * Analisa as despesas de uma solicitação sem acesso ao banco e sem alterar
     * os models recebidos.
     *
     * @param  iterable<Expense>  $expenses
     */
    public function analyze(iterable $expenses, DateTimeInterface $processedAt): ExpenseAnalysis
    {
        $list = [];

        foreach ($expenses as $expense) {
            $list[] = $expense;
        }

        $timezone = (string) config('app.timezone', 'America/Sao_Paulo');
        $processedDay = $this->calendarDay($processedAt, $timezone);

        $receiptCounts = [];
        $normalizedReceipts = [];

        foreach ($list as $index => $expense) {
            $normalized = $this->normalizeReceipt((string) $expense->receipt_number);
            $normalizedReceipts[$index] = $normalized;
            $receiptCounts[$normalized] = ($receiptCounts[$normalized] ?? 0) + 1;
        }

        $verdicts = [];
        $totalRequestedCents = 0;
        $totalApprovedCents = 0;
        $totalRejectedCents = 0;
        $approvedCount = 0;
        $rejectedCount = 0;

        foreach ($list as $index => $expense) {
            $amountCents = (int) $expense->amount_cents;
            $reasons = [];

            if ($amountCents > self::AMOUNT_LIMIT_CENTS) {
                $reasons[] = RejectionReason::AmountAboveLimit;
            }

            if ($this->calendarDay($expense->spent_on, $timezone) > $processedDay) {
                $reasons[] = RejectionReason::DateAfterProcessing;
            }

            if (($receiptCounts[$normalizedReceipts[$index]] ?? 0) > 1) {
                $reasons[] = RejectionReason::DuplicateReceipt;
            }

            $approved = $reasons === [];
            $result = $approved ? ExpenseResult::Approved : ExpenseResult::Rejected;

            $verdicts[] = new ExpenseVerdict($expense, $result, $reasons);

            $totalRequestedCents += $amountCents;

            if ($approved) {
                $totalApprovedCents += $amountCents;
                $approvedCount++;
            } else {
                $totalRejectedCents += $amountCents;
                $rejectedCount++;
            }
        }

        return new ExpenseAnalysis(
            verdicts: $verdicts,
            totalRequestedCents: $totalRequestedCents,
            totalApprovedCents: $totalApprovedCents,
            totalRejectedCents: $totalRejectedCents,
            approvedCount: $approvedCount,
            rejectedCount: $rejectedCount,
        );
    }

    private function calendarDay(DateTimeInterface|string $date, string $timezone): string
    {
        if ($date instanceof DateTimeInterface) {
            return CarbonImmutable::instance($date)->setTimezone($timezone)->toDateString();
        }

        return CarbonImmutable::parse($date, $timezone)->toDateString();
    }

    private function normalizeReceipt(string $receipt): string
    {
        $withoutSpaces = preg_replace('/\s+/u', '', $receipt) ?? $receipt;

        return mb_strtoupper($withoutSpaces, 'UTF-8');
    }
}
