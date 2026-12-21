<?php

namespace App\Services\Contracts;

use App\DTOs\ExpenseAsyncDTO;
use App\DTOs\ExpenseDTO;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface ExpenseServiceInterface
{
    public function list(ExpenseDTO $expenseDTO): Collection|LengthAwarePaginator;
    public function getById(int $id): Expense;
    public function create(ExpenseDTO $expenseDTO): Expense;
    public function update(ExpenseDTO $expenseDTO, int $id): Expense;
    public function updateAsync(ExpenseAsyncDTO $expenseDTO, Expense $expense): Expense;
    public function delete(int $id): void;
}
