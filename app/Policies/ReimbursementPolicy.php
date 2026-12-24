<?php

namespace App\Policies;

use App\Enums\ReimbursementStatus;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Registros de outro usuário respondem 404, sem revelar que existem. */
class ReimbursementPolicy
{
    public function view(User $user, Reimbursement $reimbursement): Response
    {
        return $reimbursement->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Reimbursement $reimbursement): Response
    {
        return $this->ownedAndIn($user, $reimbursement, ReimbursementStatus::Draft);
    }

    public function reprocess(User $user, Reimbursement $reimbursement): Response
    {
        return $this->ownedAndIn($user, $reimbursement, ReimbursementStatus::Failed);
    }

    private function ownedAndIn(User $user, Reimbursement $reimbursement, ReimbursementStatus $status): Response
    {
        if ($reimbursement->user_id !== $user->id) {
            return Response::denyAsNotFound();
        }

        return $reimbursement->status === $status
            ? Response::allow()
            : Response::deny('Operação não permitida na situação atual.');
    }
}
