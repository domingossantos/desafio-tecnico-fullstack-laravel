<?php

namespace App\Domain;

/**
 * Resultado da análise de todas as despesas de uma solicitação, com os totais
 * em centavos já calculados.
 */
final readonly class ExpenseAnalysis
{
    public int $totalRequestedCents;

    public int $totalApprovedCents;

    public int $totalRejectedCents;

    public int $approvedCount;

    public int $rejectedCount;

    /**
     * @param  list<ExpenseVerdict>  $verdicts  Na mesma ordem das despesas recebidas.
     */
    public function __construct(public array $verdicts)
    {
        $approved = array_filter($verdicts, fn (ExpenseVerdict $verdict) => $verdict->isApproved());
        $rejected = array_filter($verdicts, fn (ExpenseVerdict $verdict) => ! $verdict->isApproved());

        $this->totalApprovedCents = $this->sum($approved);
        $this->totalRejectedCents = $this->sum($rejected);
        $this->totalRequestedCents = $this->totalApprovedCents + $this->totalRejectedCents;
        $this->approvedCount = count($approved);
        $this->rejectedCount = count($rejected);
    }

    /**
     * @param  array<ExpenseVerdict>  $verdicts
     */
    private function sum(array $verdicts): int
    {
        return array_sum(array_map(fn (ExpenseVerdict $verdict) => $verdict->expense->amount_cents, $verdicts));
    }
}
