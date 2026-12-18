<?php

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use App\Rules\Cpf;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Cria ou atualiza o rascunho de uma solicitação. Recebe dados já validados.
 *
 * - $attributes: dados do solicitante (etapa 1 do formulário).
 * - $expenses: lista completa de despesas (etapa 2). Despesas que não vierem
 *   na lista são removidas; as que vierem com "id" são atualizadas e as demais
 *   são criadas. Passe null para não mexer nas despesas.
 */
class SaveDraft
{
    /**
     * @param  array{requester_name?: string, cpf?: string, email?: string, department?: string, justification?: string}  $attributes
     * @param  list<array{id?: int|string|null, category: string, description: string, spent_on: string, amount: string, receipt_number: string, notes?: string|null}>|null  $expenses
     */
    public function handle(User $user, ?ReimbursementRequest $request, array $attributes = [], ?array $expenses = null): ReimbursementRequest
    {
        return DB::transaction(function () use ($user, $request, $attributes, $expenses) {
            $request = $request === null ? new ReimbursementRequest : $this->lockDraft($request);

            if (isset($attributes['cpf'])) {
                $attributes['cpf'] = Cpf::digits($attributes['cpf']);
            }

            $request->fill($attributes);
            $request->user()->associate($user);
            $request->save();

            if ($expenses !== null) {
                $this->syncExpenses($request, $expenses);
            }

            return $request;
        });
    }

    /**
     * Relê a solicitação com lock e garante que ela ainda é um rascunho,
     * para não alterar uma solicitação enviada em outra aba no meio do caminho.
     */
    private function lockDraft(ReimbursementRequest $request): ReimbursementRequest
    {
        $locked = ReimbursementRequest::whereKey($request->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->status !== RequestStatus::Draft) {
            throw new LogicException('Só é possível alterar solicitações em rascunho.');
        }

        return $locked;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function syncExpenses(ReimbursementRequest $request, array $rows): void
    {
        $existing = $request->expenses()->get()->keyBy('id');
        $keptIds = [];

        foreach ($rows as $row) {
            $data = [
                'category' => $row['category'],
                'description' => $row['description'],
                'spent_on' => $row['spent_on'],
                'amount' => $row['amount'],
                'receipt_number' => $row['receipt_number'],
                'notes' => filled($row['notes'] ?? null) ? $row['notes'] : null,
            ];

            // Só atualiza despesas desta solicitação; um id desconhecido vira despesa nova.
            $expense = $existing->get((int) ($row['id'] ?? 0));

            if ($expense) {
                $expense->update($data);
                $keptIds[] = $expense->id;
            } else {
                $keptIds[] = $request->expenses()->create($data)->id;
            }
        }

        $request->expenses()->whereNotIn('id', $keptIds)->delete();

        $request->forceFill([
            'total_requested_cents' => (int) $request->expenses()->sum('amount_cents'),
        ])->save();
    }
}
