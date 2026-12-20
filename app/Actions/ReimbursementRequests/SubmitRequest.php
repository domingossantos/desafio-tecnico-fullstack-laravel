<?php

namespace App\Actions\ReimbursementRequests;

use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubmitRequest
{
    /**
     * Envia um rascunho do usuário para processamento assíncrono.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, ReimbursementRequest $request, array $data): ReimbursementRequest
    {
        return DB::transaction(function () use ($user, $request, $data): ReimbursementRequest {
            $locked = ReimbursementRequest::query()
                ->whereKey($request->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->user_id !== $user->getKey()) {
                Gate::forUser($user)->authorize('submit', $locked);
            }

            if ($locked->status !== RequestStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => 'Somente solicitações em rascunho podem ser enviadas para processamento.',
                ]);
            }

            Gate::forUser($user)->authorize('submit', $locked);

            if (empty($data['expenses'])) {
                throw ValidationException::withMessages([
                    'expenses' => 'A solicitação deve conter pelo menos uma despesa para ser enviada.',
                ]);
            }

            $locked->fill([
                'requester_name' => $data['requester_name'],
                'cpf' => $this->normalizeCpf((string) $data['cpf']),
                'email' => $data['email'],
                'department' => $data['department'],
                'justification' => $data['justification'],
            ])->save();

            $locked->expenses()->delete();

            foreach ($data['expenses'] as $expenseData) {
                $locked->expenses()->create([
                    'category' => $expenseData['category'],
                    'description' => $expenseData['description'],
                    'spent_on' => $expenseData['spent_on'],
                    'amount' => $expenseData['amount'],
                    'receipt_number' => $expenseData['receipt_number'],
                    'notes' => $expenseData['notes'] ?? null,
                ]);
            }

            $totalRequestedCents = (int) $locked->expenses()->sum('amount_cents');
            $protocol = $this->generateUniqueProtocol();
            $submittedAt = now();

            $affected = ReimbursementRequest::query()
                ->whereKey($locked->getKey())
                ->where('user_id', $user->getKey())
                ->where('status', RequestStatus::Draft->value)
                ->update([
                    'status' => RequestStatus::Pending->value,
                    'protocol' => $protocol,
                    'total_requested_cents' => $totalRequestedCents,
                    'total_approved_cents' => 0,
                    'total_rejected_cents' => 0,
                    'approved_count' => 0,
                    'rejected_count' => 0,
                    'submitted_at' => $submittedAt,
                    'processed_at' => null,
                    'updated_at' => $submittedAt,
                ]);

            if ($affected === 0) {
                throw ValidationException::withMessages([
                    'status' => 'A solicitação já foi enviada ou não está mais em rascunho.',
                ]);
            }

            ProcessReimbursementRequest::dispatch($locked->getKey())->afterCommit();

            return $locked->refresh()->load('expenses');
        });
    }

    private function normalizeCpf(string $cpf): string
    {
        return preg_replace('/\D/', '', $cpf) ?? $cpf;
    }

    private function generateUniqueProtocol(): string
    {
        $date = now()->format('Ymd');

        do {
            $protocol = sprintf('REQ-%s-%s', $date, Str::upper(Str::random(6)));
        } while (ReimbursementRequest::query()->where('protocol', $protocol)->exists());

        return $protocol;
    }
}
