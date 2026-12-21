<?php

namespace App\Http\Controllers;

use App\DTOs\DepartmentDTO;
use App\Http\Requests\Department\IndexDepartmentRequest;
use App\Http\Requests\Department\StoreDepartmentRequest;
use App\Http\Requests\Department\UpdateDepartmentRequest;
use App\Services\Contracts\DepartmentServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class DepartmentController extends Controller
{
    private DepartmentServiceInterface $departmentService;
    public function __construct(DepartmentServiceInterface $departmentService){
        $this->departmentService = $departmentService;
    }

    /** Tela de departamentos (os dados vêm por fetch: list, create, update, delete). */
    public function index()
    {
        return view('departments.index');
    }

    /**
     * @param IndexDepartmentRequest $request
     * @return JsonResponse
     */
    public function list(IndexDepartmentRequest $request): JsonResponse
    {
        $dto = DepartmentDTO::fromArray($request->validated());

        return response()->json($this->departmentService->list($dto));
    }

    /**
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        return response()->json($this->departmentService->findById($id));
    }

    /**
     * @param StoreDepartmentRequest $request
     * @return JsonResponse
     */
    public function create(StoreDepartmentRequest $request): JsonResponse
    {
        $dto = DepartmentDTO::fromArray($request->validated());

        return response()->json($this->departmentService->create($dto), 201);
    }

    /**
     * @param int $id
     * @param UpdateDepartmentRequest $request
     * @return JsonResponse
     */
    public function update(int $id, UpdateDepartmentRequest $request): JsonResponse
    {
        $dto = DepartmentDTO::fromArray($request->validated());

        return response()->json($this->departmentService->update($dto, $id));
    }

    /**
     * @param int $id
     * @return Response
     */
    public function delete(int $id): Response
    {
        $this->departmentService->delete($id);

        return response()->noContent();
    }
}
