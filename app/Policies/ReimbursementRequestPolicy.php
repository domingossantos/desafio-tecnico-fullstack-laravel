<?php

namespace App\Policies;

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;

class ReimbursementRequestPolicy
{
    public function view(User $user, ReimbursementRequest $request): bool
    {
        return $request->user_id === $user->getKey();
    }

    public function update(User $user, ReimbursementRequest $request): bool
    {
        return $request->user_id === $user->getKey()
            && $request->status === RequestStatus::Draft;
    }

    public function submit(User $user, ReimbursementRequest $request): bool
    {
        return $request->user_id === $user->getKey()
            && $request->status === RequestStatus::Draft;
    }

    public function retry(User $user, ReimbursementRequest $request): bool
    {
        return $request->user_id === $user->getKey()
            && $request->status === RequestStatus::Failed;
    }
}
