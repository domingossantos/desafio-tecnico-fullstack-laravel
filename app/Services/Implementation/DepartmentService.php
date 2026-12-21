<?php

namespace App\Services\Implementation;

use App\DTOs\DepartmentDTO;
use App\Models\Department;
use App\Repositories\Contracts\DepartmentRepositoryInterface;
use App\Services\Contracts\DepartmentServiceInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;

class DepartmentService implements DepartmentServiceInterface
{
    private DepartmentRepositoryInterface $departmentRepository;
    public function __construct(DepartmentRepositoryInterface $departmentRepository){
        $this->departmentRepository = $departmentRepository;
    }

    public function list(DepartmentDTO $departmentDTO): Collection|LengthAwarePaginator
    {
        return $this->departmentRepository->list($departmentDTO);
    }

    public function findById(int $id): Department
    {
        return $this->departmentRepository->findById($id);
    }

    public function create(DepartmentDTO $departmentDTO): Department
    {
        return $this->departmentRepository->create($departmentDTO);
    }

    public function update(DepartmentDTO $departmentDTO, int $id): Department
    {
        $department = $this->departmentRepository->findById($id);
        return $this->departmentRepository->update($departmentDTO, $department);
    }

    public function delete(int $id): void
    {
        $department = $this->departmentRepository->findById($id);
        try {
            $this->departmentRepository->delete($department);
        } catch (QueryException $e) {
            // FK restrict: há solicitações usando este departamento
            abort(409, "O departamento está em uso por solicitações e não pode ser excluído.");
        }
    }
}
