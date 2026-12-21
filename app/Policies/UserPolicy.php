<?php

namespace App\Policies;

use App\Models\User;

/**
 * Cada usuário só acessa e altera o próprio cadastro (RF01): 403 caso contrário.
 */
class UserPolicy
{
    /** Hoje qualquer usuário autenticado lista (a resposta não traz CPF nem senha). */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, User $model): bool
    {
        return $user->id === $model->id;
    }

    public function update(User $user, User $model): bool
    {
        return $user->id === $model->id;
    }

    public function delete(User $user, User $model): bool
    {
        return $user->id === $model->id;
    }
}
