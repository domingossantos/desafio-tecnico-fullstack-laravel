<?php

namespace App\Repositories\Implementation;

use App\DTOs\ExpenseAsyncDTO;
use App\DTOs\ExpenseDTO;
use App\Models\Expense;
use App\Repositories\Contracts\ExpenseRepositoryInterface;
use Dotenv\Repository\RepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ExpenseRepositoryImplementation implements ExpenseRepositoryInterface
{
    private Expense $expense;
    public function __construct(Expense $expense){
        $this->expense = $expense;
    }

    public function list(ExpenseDTO $expenseDTO): Collection|LengthAwarePaginator
    {
        $query = $this->expense
            ->when($expenseDTO->category, function ($query) use ($expenseDTO) {
                return $query->where('category', $expenseDTO->category);
            })
            ->when($expenseDTO->reimbursement_request_id, function ($query) use ($expenseDTO) {
                return $query->where('reimbursement_request_id', $expenseDTO->reimbursement_request_id);
            })
            ->when($expenseDTO->amount, function ($query) use ($expenseDTO) {
                $query->whereBetween('amount', $expenseDTO->amount);
            })
            ->when($expenseDTO->expense_date, function ($query) use ($expenseDTO) {
                $query->whereBetween('expense_date', $expenseDTO->expense_date);
            })
            ->when($expenseDTO->receipt_number, function ($query) use ($expenseDTO) {
                $query->where('receipt_number', $expenseDTO->receipt_number);
            })
            ->when($expenseDTO->created_at, function ($query) use ($expenseDTO) {
                $query->whereBetween('created_at', $expenseDTO->created_at);
            })
            ->when($expenseDTO->updated_at, function ($query) use ($expenseDTO) {
                $query->whereBetween('updated_at', $expenseDTO->updated_at);
            });

        $query->orderBy('id'); // ordem de inclusão; estável para paginar

        return is_numeric($expenseDTO->perPage)
            ? $query->paginate((int) $expenseDTO->perPage)
            : $query->get();
    }

    public function findById(int $id): Expense
    {
        return $this->expense->findOrFail($id);
    }

    public function create(ExpenseDTO $expenseDTO): Expense
    {
        return $this->expense->create($expenseDTO->toArray())->fresh();
    }

    public function update(ExpenseDTO $expenseDTO, Expense $expense): Expense
    {
        foreach ($expenseDTO->toArray() as $dbCol => $value) {
            if ($value === null) {
                continue; // campo não enviado: mantém o valor atual
            }
            $expense->{$dbCol} = $value;
        }

        $expense->save();
        return $expense;
    }

    /** Resultado da análise (status e motivos): só o job grava, não passa pelo fillable. */
    public function updateAsync(ExpenseAsyncDTO $expenseDTO, Expense $expense): Expense
    {
        foreach ($expenseDTO->toArray() as $dbCol => $value) {
            if ($value === null) {
                continue;
            }
            $expense->{$dbCol} = $value;
        }

        $expense->save();
        return $expense;
    }

    public function delete(Expense $expense): void
    {
        $expense->delete();
    }
}
