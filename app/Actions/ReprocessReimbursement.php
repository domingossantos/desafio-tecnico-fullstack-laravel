<?php

namespace App\Actions;

use App\Enums\ReimbursementStatus;
use App\Jobs\ProcessReimbursement;
use App\Models\Reimbursement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReprocessReimbursement
{
    public function handle(Reimbursement $reimbursement): bool
    {
        return DB::transaction(function () use ($reimbursement) {
            $locked = Reimbursement::lockForUpdate()->findOrFail($reimbursement->id);

            if ($locked->status !== ReimbursementStatus::Failed) {
                return false;
            }

            // Um novo run_uuid torna inofensivo qualquer job antigo ainda na fila.
            $locked->status = ReimbursementStatus::Pending;
            $locked->run_uuid = (string) Str::uuid();
            $locked->processing_token = null;
            $locked->save();

            ProcessReimbursement::dispatch($locked->id, $locked->run_uuid);

            return true;
        });
    }
}
