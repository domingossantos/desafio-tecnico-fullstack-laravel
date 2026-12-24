<?php

namespace App\Actions;

use App\Enums\ReimbursementStatus;
use App\Jobs\ProcessReimbursement;
use App\Models\Reimbursement;
use App\Support\Money;
use App\Validation\ReimbursementRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SubmitReimbursement
{
    /** @return bool false quando a solicitação já havia sido enviada */
    public function handle(Reimbursement $reimbursement): bool
    {
        return DB::transaction(function () use ($reimbursement) {
            $locked = Reimbursement::lockForUpdate()->findOrFail($reimbursement->id);

            if (! $locked->isDraft()) {
                return false;
            }

            $this->validate($locked);

            $locked->status = ReimbursementStatus::Pending;
            $locked->run_uuid = (string) Str::uuid();
            $locked->submitted_at = now();
            $locked->total_cents = (int) $locked->expenses()->sum('amount_cents');
            $locked->save();

            // Fila "database" na mesma conexão: situação e job são gravados atomicamente.
            ProcessReimbursement::dispatch($locked->id, $locked->run_uuid);

            return true;
        });
    }

    /** Valida o que está persistido, não o que o navegador afirma. */
    private function validate(Reimbursement $reimbursement): void
    {
        Validator::make(
            [
                'form' => $reimbursement->only(['requester_name', 'cpf', 'email', 'department', 'justification']),
                'expenses' => $reimbursement->expenses->map(fn ($e) => [
                    'category' => $e->category,
                    'description' => $e->description,
                    'expense_date' => $e->expense_date?->format('Y-m-d'),
                    'amount' => Money::toInput($e->amount_cents),
                    'receipt_number' => $e->receipt_number,
                    'notes' => $e->notes,
                ])->all(),
            ],
            ReimbursementRules::identification() + ReimbursementRules::expenses(),
            ReimbursementRules::messages(),
            ReimbursementRules::attributes(),
        )->validate();
    }
}
