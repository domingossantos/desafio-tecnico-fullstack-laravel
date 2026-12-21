<?php

namespace App\Repositories\Implementation;

use App\DTOs\ProcessingAttemptDTO;
use App\Enums\AttemptStatus;
use App\Models\ProcessingAttempt;
use App\Repositories\Contracts\ProcessingAttemptRepositoryInterface;

class ProcessingAttemptRepository implements ProcessingAttemptRepositoryInterface
{
    private ProcessingAttempt $model;
    public function __construct(ProcessingAttempt $model){
        $this->model = $model;
    }

    public function findById(int $attemptId): ProcessingAttempt
    {
        return $this->model->findOrFail($attemptId);
    }

    public function nextAttemptNumber(int $reimbursementRequestId): int
    {
        return (int) $this->model->where('reimbursement_request_id', $reimbursementRequestId)->max('attempt') + 1;
    }

    public function findInProgress(int $reimbursementRequestId): ?ProcessingAttempt
    {
        return $this->model
            ->where('reimbursement_request_id', $reimbursementRequestId)
            ->where('status', AttemptStatus::Started->value)
            ->latest('id')
            ->first();
    }

    public function create(ProcessingAttemptDTO $processingAttemptDTO): ProcessingAttempt
    {
        return $this->model->create($processingAttemptDTO->toArray());
    }

    public function update(ProcessingAttemptDTO $processingAttemptDTO, ProcessingAttempt $attempt): ProcessingAttempt
    {
        foreach ($processingAttemptDTO->toArray() as $dbCol => $value) {
            if ($value === null) {
                continue; // campo não enviado: mantém o valor atual
            }
            $attempt->{$dbCol} = $value;
        }

        $attempt->save();
        return $attempt;
    }
}
