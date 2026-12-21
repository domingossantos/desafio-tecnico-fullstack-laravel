<?php

namespace App\DTOs;

readonly class ExpenseDTO extends DTOUtils
{
    public function __construct(
        public mixed $reimbursement_request_id,
        public mixed $category,
        public mixed $description,
        public mixed $expense_date,
        public mixed $amount,
        public mixed $receipt_number,
        public mixed $notes,
        public mixed $created_at,
        public mixed $updated_at,
        public mixed $perPage
    ){}

    public static function fromArray(array $data): self{
        return new self(
            reimbursement_request_id: $data['reimbursement_request_id'] ?? null,
            category: $data['category'] ?? null,
            description: $data['description'] ?? null,
            expense_date: $data['expense_date'] ?? null,
            amount: $data['amount'] ?? null,
            receipt_number: $data['receipt_number'] ?? null,
            notes: $data['notes'] ?? null,
            created_at: $data['created_at'] ?? null,
            updated_at: $data['updated_at'] ?? null,
            perPage: $data['perPage'] ?? null
        );
    }

    public function toArray(): array{
        return [
            'reimbursement_request_id' => $this->reimbursement_request_id,
            'category' => $this->category,
            'description' => $this->description,
            'expense_date' => $this->expense_date,
            'amount' => $this->amount,
            'receipt_number' => $this->receipt_number,
            'notes' => $this->notes,
        ];
    }
}
