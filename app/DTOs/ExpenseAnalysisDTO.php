<?php

namespace App\DTOs;

readonly class ExpenseAnalysisDTO
{
    public function __construct(
        public array $results,
        public string $total_requested,
        public string $total_approved,
        public string $total_rejected,
        public int $approved_count,
        public int $rejected_count
    ){}

    public static function fromArray(array $data): self{
        return new self(
            results: $data['results'],
            total_requested: $data['total_requested'],
            total_approved: $data['total_approved'],
            total_rejected: $data['total_rejected'],
            approved_count: $data['approved_count'],
            rejected_count: $data['rejected_count']
        );
    }

    public function toArray(): array{
        return [
            'results' => $this->results,
            'total_requested' => $this->total_requested,
            'total_approved' => $this->total_approved,
            'total_rejected' => $this->total_rejected,
            'approved_count' => $this->approved_count,
            'rejected_count' => $this->rejected_count,
        ];
    }
}
