<?php

namespace App\Services\Contracts;

use App\DTOs\DepartmentDTO;
use App\Models\Department;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface DepartmentServiceInterface
{
    public function list(DepartmentDTO $departmentDTO): Collection|LengthAwarePaginator;
    public function findById(int $id): Department;
    public function create(DepartmentDTO $departmentDTO): Department;
    public function update(DepartmentDTO $departmentDTO, int $id): Department;
    public function delete(int $id): void;
}
