<?php

namespace App\Services\Contracts;

use App\DTOs\ProcessingAttemptDTO;
use App\Models\ProcessingAttempt;

interface ProcessingAttemptServiceInterface
{
    public function nextAttemptNumber(int $reimbursementRequestId): int;
    public function findInProgress(int $reimbursementRequestId): ?ProcessingAttempt;
    public function create(ProcessingAttemptDTO $processingAttemptDTO): ProcessingAttempt;
    public function update(ProcessingAttemptDTO $processingAttemptDTO, ProcessingAttempt $attempt): ProcessingAttempt;
}
