<?php

namespace App\Services\Contracts;

use App\Models\ReimbursementRequest;

interface ReimbursementSubmissionServiceInterface
{
    public function submit(int $id): ReimbursementRequest;
    public function validateStep(int $id, int $step): ReimbursementRequest;
    public function reprocess(int $id): ReimbursementRequest;
}
