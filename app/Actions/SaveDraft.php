<?php

namespace App\Actions;

use App\Models\Reimbursement;
use App\Models\User;
use App\Support\Cpf;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SaveDraft
{
    public function handle(User $user, ?int $id, array $form, array $expenses, int $step): Reimbursement
    {
        return DB::transaction(function () use ($user, $id, $form, $expenses, $step) {
            if ($id === null) {
                $reimbursement = new Reimbursement;
                $reimbursement->user()->associate($user);
            } else {
                // O bloqueio impede que outra aba altere o registro durante o envio.
                $reimbursement = Reimbursement::lockForUpdate()->findOrFail($id);
                Gate::forUser($user)->authorize('update', $reimbursement);
            }

            $data = array_map(fn ($v) => blank($v) ? null : trim($v), $form);
            $data['cpf'] = Cpf::digits($data['cpf'] ?? null) ?: null;

            $rows = array_map(fn (array $e) => [
                'category' => $e['category'] ?: null,
                'description' => trim($e['description'] ?? '') ?: null,
                'expense_date' => $e['expense_date'] ?: null,
                'amount_cents' => Money::toCents($e['amount'] ?? null) ?: null,
                'receipt_number' => trim($e['receipt_number'] ?? '') ?: null,
                'notes' => trim($e['notes'] ?? '') ?: null,
            ], array_values($expenses));

            $reimbursement->fill($data);
            $reimbursement->current_step = $step;
            $reimbursement->total_cents = array_sum(array_column($rows, 'amount_cents'));
            $reimbursement->save();

            // Substituir o conjunto evita confiar em IDs de despesa vindos do navegador.
            $reimbursement->expenses()->delete();
            $reimbursement->expenses()->createMany($rows);

            return $reimbursement;
        });
    }
}
