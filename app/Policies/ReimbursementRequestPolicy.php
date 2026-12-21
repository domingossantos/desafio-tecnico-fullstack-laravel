<?php

namespace App\Policies;

use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Autorização por DONO da solicitação (RF01). Quem não é dono recebe 404,
 * para não revelar que a solicitação existe. As regras de ESTADO (só editar
 * em rascunho, só reprocessar com falha...) continuam no service, onde são
 * checadas dentro da transação.
 */
class ReimbursementRequestPolicy
{
    /** Listagem: cada usuário só enxerga as próprias (o filtro por user_id é do service). */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, ReimbursementRequest $request): Response
    {
        return $this->owner($user, $request);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, ReimbursementRequest $request): Response
    {
        return $this->owner($user, $request);
    }

    public function delete(User $user, ReimbursementRequest $request): Response
    {
        return $this->owner($user, $request);
    }

    /** Envio, validação de etapa do wizard. */
    public function submit(User $user, ReimbursementRequest $request): Response
    {
        return $this->owner($user, $request);
    }

    /** Reprocessamento manual (RF07). */
    public function reprocess(User $user, ReimbursementRequest $request): Response
    {
        return $this->owner($user, $request);
    }

    private function owner(User $user, ReimbursementRequest $request): Response
    {
        return $user->id === $request->user_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
