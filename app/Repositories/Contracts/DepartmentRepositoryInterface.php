<?php

namespace App\Repositories\Contracts;

use App\DTOs\DepartmentDTO;
use App\Models\Department;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface DepartmentRepositoryInterface
{
    public function list(DepartmentDTO $departmentDTO): Collection|LengthAwarePaginator;
    public function findById(int $id): Department;
    public function create(DepartmentDTO $departmentDTO): Department;
    public function update(DepartmentDTO $departmentDTO, Department $department): Department;
    public function delete(Department $department): void;
}
