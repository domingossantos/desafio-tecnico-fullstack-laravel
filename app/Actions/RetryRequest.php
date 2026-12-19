<?php

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ReimbursementRequest;
use Illuminate\Support\Facades\DB;

/**
 * Reprocessa uma solicitação que falhou por erro técnico.
 * UPDATE condicional "failed -> pending": dois pedidos simultâneos geram um job só.
 */
class RetryRequest
{
    /**
     * @return bool true se a solicitação voltou para a fila agora.
     */
    public function handle(ReimbursementRequest $request): bool
    {
        $retried = DB::transaction(function () use ($request) {
            $affected = ReimbursementRequest::whereKey($request->getKey())
                ->where('status', RequestStatus::Failed)
                ->update(['status' => RequestStatus::Pending, 'updated_at' => now()]);

            if ($affected === 0) {
                return false;
            }

            ProcessReimbursementRequest::dispatch($request->getKey())->afterCommit();

            return true;
        });

        $request->refresh();

        return $retried;
    }
}
