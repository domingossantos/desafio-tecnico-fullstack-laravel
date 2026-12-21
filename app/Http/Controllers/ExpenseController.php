<?php

namespace App\Http\Controllers;

use App\DTOs\ExpenseDTO;
use App\Http\Requests\Expense\IndexExpenseRequest;
use App\Http\Requests\Expense\StoreExpenseRequest;
use App\Http\Requests\Expense\UpdateExpenseRequest;
use App\Models\Expense;
use App\Services\Contracts\ExpenseServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Http\Response;

class ExpenseController extends Controller
{
    private ExpenseServiceInterface $expenseService;
    public function __construct(ExpenseServiceInterface $expenseService){
        $this->expenseService = $expenseService;
    }

    public function index(){}

    /**
     * @param IndexExpenseRequest $request
     * @return JsonResponse
     */
    public function list(IndexExpenseRequest $request): JsonResponse
    {
        $dto = ExpenseDTO::fromArray($request->validated());

        return response()->json($this->expenseService->list($dto));
    }

    /**
     * @param int $id
     * @return JsonResponse
     */
    public function show(int $id): JsonResponse
    {
        Gate::authorize('view', Expense::findOrFail($id));

        return response()->json($this->expenseService->getById($id));
    }

    /**
     * @param StoreExpenseRequest $request
     * @return JsonResponse
     */
    public function create(StoreExpenseRequest $request): JsonResponse
    {
        $dto = ExpenseDTO::fromArray($request->validated());

        return response()->json($this->expenseService->create($dto), 201);
    }

    /**
     * @param int $id
     * @param UpdateExpenseRequest $request
     * @return JsonResponse
     */
    public function update(int $id, UpdateExpenseRequest $request): JsonResponse
    {
        $dto = ExpenseDTO::fromArray($request->validated());

        return response()->json($this->expenseService->update($dto, $id));
    }

    /**
     * @param int $id
     * @return Response
     */
    public function delete(int $id): Response
    {
        Gate::authorize('delete', Expense::findOrFail($id));

        $this->expenseService->delete($id);

        return response()->noContent();
    }
}
