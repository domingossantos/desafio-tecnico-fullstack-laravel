<?php

namespace App\Services\Implementation;

use App\DTOs\ExpenseAsyncDTO;
use App\DTOs\ExpenseDTO;
use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Repositories\Contracts\ExpenseRepositoryInterface;
use App\Services\Contracts\ExpenseServiceInterface;
use App\Services\Contracts\ReimbursementServiceInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class ExpenseService implements ExpenseServiceInterface
{
    private ExpenseRepositoryInterface $expenseRepository;
    private ReimbursementServiceInterface $reimbursementService;
    public function __construct(ExpenseRepositoryInterface $expenseRepository, ReimbursementServiceInterface $reimbursementService){
        $this->expenseRepository = $expenseRepository;
        $this->reimbursementService = $reimbursementService;
    }

    public function list(ExpenseDTO $expenseDTO): Collection|LengthAwarePaginator
    {
        $this->reimbursementService->findById((int) $expenseDTO->reimbursement_request_id);

        return $this->expenseRepository->list($expenseDTO);
    }

    public function create(ExpenseDTO $expenseDTO): Expense
    {
        $this->authorizeEditable((int) $expenseDTO->reimbursement_request_id);

        return $this->expenseRepository->create($expenseDTO);
    }

    /** Só devolve despesa de solicitação do usuário autenticado (404 caso contrário). */
    public function getById(int $id): Expense
    {
        $expense = $this->expenseRepository->findById($id);
        $this->reimbursementService->findById($expense->reimbursement_request_id);

        return $expense;
    }

    public function update(ExpenseDTO $expenseDTO, int $id): Expense
    {
        $expense = $this->expenseRepository->findById($id);
        $this->authorizeEditable($expense->reimbursement_request_id);

        return $this->expenseRepository->update($expenseDTO, $expense);
    }

    public function updateAsync(ExpenseAsyncDTO $expenseDTO, Expense $expense): Expense
    {
        return $this->expenseRepository->updateAsync($expenseDTO, $expense);
    }

    public function delete(int $id): void
    {
        $expense = $this->expenseRepository->findById($id);
        $this->authorizeEditable($expense->reimbursement_request_id);
        $this->expenseRepository->delete($expense);
    }

    /**
     * A solicitação deve ser do usuário autenticado (404, via findById) e estar
     * em rascunho: depois do envio os dados não mudam mais (RF02) — 409.
     */
    private function authorizeEditable(int $reimbursementId): void
    {
        $reimbursement = $this->reimbursementService->findById($reimbursementId);
        abort_unless(
            $reimbursement->status === RequestStatus::DRAFT,
            409,
            'A solicitação já foi enviada e não pode mais ser alterada.'
        );
    }
}
