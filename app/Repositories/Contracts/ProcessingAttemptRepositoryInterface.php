<?php

namespace App\Repositories\Contracts;

use App\DTOs\ProcessingAttemptDTO;
use App\Models\ProcessingAttempt;

interface ProcessingAttemptRepositoryInterface
{
    public function findById(int $attemptId): ProcessingAttempt;
    public function nextAttemptNumber(int $reimbursementRequestId): int;
    public function findInProgress(int $reimbursementRequestId): ?ProcessingAttempt;
    public function create(ProcessingAttemptDTO $processingAttemptDTO): ProcessingAttempt;
    public function update(ProcessingAttemptDTO $processingAttemptDTO, ProcessingAttempt $attempt): ProcessingAttempt;
}
