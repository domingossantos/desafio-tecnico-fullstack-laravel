<?php

namespace App\Repositories;

use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use App\Models\TentativaProcessamento;
use App\Models\User;

class DadosDemonstracaoRepository
{
    public function bloquearUsuario(int $usuarioId): void
    {
        User::query()->lockForUpdate()->findOrFail($usuarioId);
    }

    /** @return list<string> */
    public function protocolosDoUsuario(int $usuarioId): array
    {
        return SolicitacaoReembolso::query()
            ->where('usuario_id', $usuarioId)
            ->pluck('protocolo')
            ->all();
    }

    public function criarSolicitacao(int $usuarioId, array $atributos, bool $identificacaoIncompleta): int
    {
        $factory = SolicitacaoReembolso::factory();

        if ($identificacaoIncompleta) {
            $factory = $factory->incompleta();
        }

        return $factory->create([...$atributos, 'usuario_id' => $usuarioId])->id;
    }

    public function atualizarSolicitacao(int $solicitacaoId, array $atributos): void
    {
        SolicitacaoReembolso::query()->whereKey($solicitacaoId)->update($atributos);
    }

    public function criarDespesa(int $solicitacaoId, array $atributos): int
    {
        $despesa = Despesa::factory()->create([...$atributos, 'solicitacao_reembolso_id' => $solicitacaoId]);

        return $despesa->valor_centavos ?? 0;
    }

    public function criarTentativa(int $solicitacaoId, array $atributos): void
    {
        TentativaProcessamento::factory()->create([...$atributos, 'solicitacao_reembolso_id' => $solicitacaoId]);
    }
}
