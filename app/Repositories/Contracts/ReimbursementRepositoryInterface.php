<?php

namespace App\Repositories\Contracts;

use App\DTOs\ReimbursementDTO;
use App\Models\ReimbursementRequest;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface ReimbursementRepositoryInterface
{
    public function list(ReimbursementDTO $reimbursementDTO): Collection|LengthAwarePaginator;
    public function findById(int $id): ReimbursementRequest;
    public function findByIdForUpdate(int $id): ReimbursementRequest;
    public function create(ReimbursementDTO $reimbursementDTO): ReimbursementRequest;
    public function update(ReimbursementDTO $reimbursementDTO, ReimbursementRequest $reimbursementRequest): ReimbursementRequest;
    public function delete(ReimbursementRequest $reimbursementRequest): void;
}
