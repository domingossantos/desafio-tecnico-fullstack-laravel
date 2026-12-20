<?php

namespace App\Actions\ReimbursementRequests;

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class SaveDraft
{
    /**
     * Cria ou atualiza (substituindo as despesas) um rascunho do usuário.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, ?ReimbursementRequest $request, array $data): ReimbursementRequest
    {
        return DB::transaction(function () use ($user, $request, $data): ReimbursementRequest {
            if ($request !== null) {
                $target = ReimbursementRequest::query()
                    ->whereKey($request->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                Gate::forUser($user)->authorize('update', $target);

                $target->fill([
                    'requester_name' => $data['requester_name'],
                    'cpf' => $this->normalizeCpf((string) $data['cpf']),
                    'email' => $data['email'],
                    'department' => $data['department'],
                    'justification' => $data['justification'],
                ])->save();
            } else {
                $target = $user->reimbursementRequests()->create([
                    'requester_name' => $data['requester_name'],
                    'cpf' => $this->normalizeCpf((string) $data['cpf']),
                    'email' => $data['email'],
                    'department' => $data['department'],
                    'justification' => $data['justification'],
                ]);
            }

            $target->expenses()->delete();

            foreach ($data['expenses'] ?? [] as $expenseData) {
                $target->expenses()->create([
                    'category' => $expenseData['category'],
                    'description' => $expenseData['description'],
                    'spent_on' => $expenseData['spent_on'],
                    'amount' => $expenseData['amount'],
                    'receipt_number' => $expenseData['receipt_number'],
                    'notes' => $expenseData['notes'] ?? null,
                ]);
            }

            $totalRequestedCents = (int) $target->expenses()->sum('amount_cents');

            $target->forceFill([
                'status' => RequestStatus::Draft,
                'protocol' => null,
                'submitted_at' => null,
                'processed_at' => null,
                'total_requested_cents' => $totalRequestedCents,
                'total_approved_cents' => 0,
                'total_rejected_cents' => 0,
                'approved_count' => 0,
                'rejected_count' => 0,
            ])->save();

            return $target->refresh()->load('expenses');
        });
    }

    private function normalizeCpf(string $cpf): string
    {
        return preg_replace('/\D/', '', $cpf) ?? $cpf;
    }
}
