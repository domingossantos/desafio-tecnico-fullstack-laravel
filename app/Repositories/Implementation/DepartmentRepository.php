<?php

namespace App\Repositories\Implementation;

use App\DTOs\DepartmentDTO;
use App\Models\Department;
use App\Repositories\Contracts\DepartmentRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class DepartmentRepository implements DepartmentRepositoryInterface
{
    private Department $model;
    public function __construct(Department $model){
        $this->model = $model;
    }

    public function list(DepartmentDTO $departmentDTO): Collection|LengthAwarePaginator
    {
        $query = $this->model
            ->when($departmentDTO->name, function ($query) use ($departmentDTO) {
                $query->where('name', 'LIKE', "%{$departmentDTO->name}%");
            })
            ->when($departmentDTO->created_at, function ($query) use ($departmentDTO) {
                $query->whereBetween('created_at', $departmentDTO->created_at);
            })
            ->when($departmentDTO->updated_at, function ($query) use ($departmentDTO) {
                $query->whereBetween('updated_at', $departmentDTO->updated_at);
            });

        $query->orderBy('name')->orderBy('id'); // ordem estável para paginar

        return is_numeric($departmentDTO->perPage)
            ? $query->paginate((int) $departmentDTO->perPage)
            : $query->get();
    }

    public function findById(int $id): Department
    {
        return $this->model->findOrFail($id);
    }

    public function create(DepartmentDTO $departmentDTO): Department
    {
        return $this->model->create($departmentDTO->toArray());
    }

    public function update(DepartmentDTO $departmentDTO, Department $department): Department
    {
        foreach ($departmentDTO->toArray() as $dbCol => $value) {
            if ($value === null) {
                continue; // campo não enviado: mantém o valor atual
            }
            $department->{$dbCol} = $value;
        }

        $department->save();
        return $department;
    }

    public function delete(Department $department): void
    {
        $department->delete();
    }
}
