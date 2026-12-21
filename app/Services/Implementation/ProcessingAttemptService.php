<?php

namespace App\Services\Implementation;

use App\DTOs\ProcessingAttemptDTO;
use App\Models\ProcessingAttempt;
use App\Repositories\Contracts\ProcessingAttemptRepositoryInterface;
use App\Services\Contracts\ProcessingAttemptServiceInterface;

class ProcessingAttemptService implements ProcessingAttemptServiceInterface
{
    private ProcessingAttemptRepositoryInterface $processingAttemptRepository;
    public function  __construct(ProcessingAttemptRepositoryInterface $processingAttemptRepository)
    {
        $this->processingAttemptRepository = $processingAttemptRepository;
    }

    public function nextAttemptNumber(int $reimbursementRequestId): int
    {
        return $this->processingAttemptRepository->nextAttemptNumber($reimbursementRequestId);
    }

    public function findInProgress(int $reimbursementRequestId): ?ProcessingAttempt
    {
        return $this->processingAttemptRepository->findInProgress($reimbursementRequestId);
    }

    public function create(ProcessingAttemptDTO $processingAttemptDTO): ProcessingAttempt
    {
        return $this->processingAttemptRepository->create($processingAttemptDTO);
    }

    public function update(ProcessingAttemptDTO $processingAttemptDTO, ProcessingAttempt $attempt): ProcessingAttempt
    {
        return $this->processingAttemptRepository->update($processingAttemptDTO, $attempt);
    }
}
