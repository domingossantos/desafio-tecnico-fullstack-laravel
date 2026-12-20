<?php

namespace App\Domain;

use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Models\Expense;

readonly class ExpenseVerdict
{
    /**
     * @param  list<RejectionReason>  $reasons
     */
    public function __construct(
        public Expense $expense,
        public ExpenseResult $result,
        public array $reasons,
    ) {}

    public function isApproved(): bool
    {
        return $this->result === ExpenseResult::Approved;
    }
}
