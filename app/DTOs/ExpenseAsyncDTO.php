<?php

namespace App\DTOs;

readonly class ExpenseAsyncDTO extends DTOUtils
{
    public function __construct(
        public mixed $status,
        public mixed $rejection_reasons,
    ){}

    public static function fromArray(array $data): self{
        return new self(
            status: $data['status'] ?? null,
            rejection_reasons: $data['rejection_reasons'] ?? null,
        );
    }

    public function toArray(): array{
        return [
            'status' => $this->status,
            'rejection_reasons' => $this->rejection_reasons,
        ];
    }
}
