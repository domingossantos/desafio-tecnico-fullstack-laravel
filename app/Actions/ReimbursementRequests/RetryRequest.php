<?php

namespace App\Actions\ReimbursementRequests;

use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class RetryRequest
{
    /**
     * Reprocessa manualmente uma solicitação com falha definitiva.
     */
    public function handle(User $user, ReimbursementRequest $request): ReimbursementRequest
    {
        Gate::forUser($user)->authorize('retry', $request);

        return DB::transaction(function () use ($user, $request): ReimbursementRequest {
            $locked = ReimbursementRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            Gate::forUser($user)->authorize('retry', $locked);

            $retriedAt = now();

            $affected = ReimbursementRequest::query()
                ->whereKey($locked->getKey())
                ->where('user_id', $user->getKey())
                ->where('status', RequestStatus::Failed->value)
                ->update([
                    'status' => RequestStatus::Pending->value,
                    'processed_at' => null,
                    'updated_at' => $retriedAt,
                ]);

            if ($affected === 0) {
                throw ValidationException::withMessages([
                    'status' => 'A solicitação já foi reprocessada ou não está mais com falha.',
                ]);
            }

            ProcessReimbursementRequest::dispatch($locked->getKey())->afterCommit();

            return $locked->refresh()->load('processingAttempts', 'expenses');
        });
    }
}
