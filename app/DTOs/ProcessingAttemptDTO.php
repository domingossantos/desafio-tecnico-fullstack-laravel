<?php

namespace App\DTOs;

readonly class ProcessingAttemptDTO
{
    public function __construct(
        public mixed $reimbursement_request_id,
        public mixed $attempt,
        public mixed $status,
        public mixed $error_message,
        public mixed $started_at,
        public mixed $finished_at
    ){}

    public static function fromArray(array $data): self{
        return new self(
            reimbursement_request_id: $data['reimbursement_request_id'] ?? null,
            attempt: $data['attempt'] ?? null,
            status: $data['status'] ?? null,
            error_message: $data['error_message'] ?? null,
            started_at: $data['started_at'] ?? null,
            finished_at: $data['finished_at'] ?? null
        );
    }

    public function toArray(): array{
        return [
            'reimbursement_request_id' => $this->reimbursement_request_id,
            'attempt' => $this->attempt,
            'status' => $this->status,
            'error_message' => $this->error_message,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
        ];
    }
}
