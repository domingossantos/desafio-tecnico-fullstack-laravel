<?php

namespace App\Policies;

use App\Models\Expense;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Despesa não tem dono próprio: pertence a quem é dono da solicitação.
 * Quem não é dono recebe 404. A regra de estado (só mexer em rascunho)
 * continua no service.
 */
class ExpensePolicy
{
    /** Listar despesas de uma solicitação: Gate::authorize('viewAny', [Expense::class, $solicitacao]). */
    public function viewAny(User $user, ReimbursementRequest $request): Response
    {
        return $this->ownsRequest($user, $request->user_id);
    }

    /** Criar despesa em uma solicitação: Gate::authorize('create', [Expense::class, $solicitacao]). */
    public function create(User $user, ReimbursementRequest $request): Response
    {
        return $this->ownsRequest($user, $request->user_id);
    }

    public function view(User $user, Expense $expense): Response
    {
        return $this->ownsRequest($user, $this->requestOwnerId($expense));
    }

    public function update(User $user, Expense $expense): Response
    {
        return $this->ownsRequest($user, $this->requestOwnerId($expense));
    }

    public function delete(User $user, Expense $expense): Response
    {
        return $this->ownsRequest($user, $this->requestOwnerId($expense));
    }

    private function requestOwnerId(Expense $expense): ?int
    {
        return ReimbursementRequest::query()
            ->whereKey($expense->reimbursement_request_id)
            ->value('user_id');
    }

    private function ownsRequest(User $user, ?int $ownerId): Response
    {
        return $ownerId !== null && $user->id === $ownerId
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
