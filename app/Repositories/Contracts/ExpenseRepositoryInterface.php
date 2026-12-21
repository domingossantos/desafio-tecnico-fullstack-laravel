<?php

namespace App\Repositories\Contracts;

use App\DTOs\ExpenseAsyncDTO;
use App\DTOs\ExpenseDTO;
use App\Models\Expense;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface ExpenseRepositoryInterface
{
    public function list(ExpenseDTO $expenseDTO): Collection|LengthAwarePaginator;
    public function findById(int $id): Expense;
    public function create(ExpenseDTO $expenseDTO): Expense;
    public function update(ExpenseDTO $expenseDTO, Expense $expense): Expense;
    public function updateAsync(ExpenseAsyncDTO $expenseDTO, Expense $expense): Expense;
    public function delete(Expense $expense): void;
}
