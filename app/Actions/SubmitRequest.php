<?php

namespace App\Actions;

use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ReimbursementRequest;
use Illuminate\Support\Facades\DB;

/**
 * Envia um rascunho para processamento.
 *
 * A troca de status é um UPDATE condicional ("onde ainda é rascunho"): se dois
 * envios chegarem juntos (duplo clique, duas abas), só um altera a linha. O
 * outro afeta 0 linhas e não faz nada, então o job é enfileirado uma vez só.
 */
class SubmitRequest
{
    /**
     * @return bool true se a solicitação foi enviada agora; false se já tinha sido
     *              enviada antes ou se não tem despesas.
     */
    public function handle(ReimbursementRequest $request): bool
    {
        $submitted = DB::transaction(function () use ($request) {
            $now = now();

            $affected = ReimbursementRequest::whereKey($request->getKey())
                ->where('status', RequestStatus::Draft)
                ->whereHas('expenses')
                ->update([
                    'status' => RequestStatus::Pending,
                    'protocol' => self::protocolFor($request, $now->year),
                    'submitted_at' => $now,
                    'updated_at' => $now,
                ]);

            if ($affected === 0) {
                return false;
            }

            // Só vai para a fila depois do commit, para o worker já enxergar o status "pending".
            ProcessReimbursementRequest::dispatch($request->getKey())->afterCommit();

            return true;
        });

        $request->refresh();

        return $submitted;
    }

    /**
     * Ex.: REE-2026-000042. Usa o id, então é único sem precisar de sequência extra.
     */
    public static function protocolFor(ReimbursementRequest $request, int $year): string
    {
        return sprintf('REE-%d-%06d', $year, $request->getKey());
    }
}
