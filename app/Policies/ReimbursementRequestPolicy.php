<?php

namespace App\Policies;

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;

class ReimbursementRequestPolicy
{
    /**
     * O usuário só enxerga as próprias solicitações.
     */
    public function view(User $user, ReimbursementRequest $request): bool
    {
        return $request->user()->is($user);
    }

    /**
     * Só o dono edita, e apenas enquanto a solicitação é rascunho.
     */
    public function update(User $user, ReimbursementRequest $request): bool
    {
        return $this->view($user, $request)
            && $request->status === RequestStatus::Draft;
    }

    /**
     * Enviar segue a mesma regra de editar: só o dono, só rascunho.
     */
    public function submit(User $user, ReimbursementRequest $request): bool
    {
        return $this->update($user, $request);
    }

    /**
     * Só o dono reprocessa, e apenas solicitações que falharam por erro técnico.
     */
    public function retry(User $user, ReimbursementRequest $request): bool
    {
        return $this->view($user, $request)
            && $request->status === RequestStatus::Failed;
    }
}
