<?php

namespace App\Domain;

final readonly class ExpenseAnalysis
{
    /**
     * @param  list<ExpenseVerdict>  $verdicts
     */
    public function __construct(
        public array $verdicts,
        public int $totalRequestedCents,
        public int $totalApprovedCents,
        public int $totalRejectedCents,
        public int $approvedCount,
        public int $rejectedCount,
    ) {}
}
