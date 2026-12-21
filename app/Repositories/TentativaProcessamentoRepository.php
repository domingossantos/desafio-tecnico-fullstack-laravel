<?php

namespace App\Repositories;

use App\Enums\SituacaoTentativa;
use App\Models\TentativaProcessamento;
use Carbon\CarbonInterface;
use UnexpectedValueException;

class TentativaProcessamentoRepository
{
    /**
     * @return array{id: int, numero_tentativa: int, data_referencia: string}
     */
    public function iniciar(int $solicitacaoId, int $ciclo, int $numeroTentativa, CarbonInterface $inicio): array
    {
        $tentativa = new TentativaProcessamento([
            'ciclo' => $ciclo,
            'numero_tentativa' => $numeroTentativa,
            'situacao' => SituacaoTentativa::EM_ANDAMENTO,
            'data_referencia' => $inicio->toDateString(),
            'iniciada_em' => $inicio,
        ]);
        $tentativa->solicitacao_reembolso_id = $solicitacaoId;
        $tentativa->save();

        return $this->dadosDaTentativa($tentativa);
    }

    /** @return array{id: int, numero_tentativa: int, data_referencia: string}|null */
    public function ultimaTentativa(int $solicitacaoId, int $ciclo): ?array
    {
        $tentativa = TentativaProcessamento::query()
            ->where('solicitacao_reembolso_id', $solicitacaoId)
            ->where('ciclo', $ciclo)
            ->orderByDesc('numero_tentativa')
            ->first();

        return $tentativa === null ? null : $this->dadosDaTentativa($tentativa);
    }

    /** @return list<array{id: int, numero_tentativa: int, data_referencia: string}> */
    public function interromperEmAndamento(
        int $solicitacaoId,
        int $ciclo,
        CarbonInterface $finalizadaEm,
        string $erro,
    ): array {
        $consulta = TentativaProcessamento::query()
            ->where('solicitacao_reembolso_id', $solicitacaoId)
            ->where('ciclo', $ciclo)
            ->where('situacao', SituacaoTentativa::EM_ANDAMENTO->value);

        $tentativas = $consulta->orderBy('numero_tentativa')->get();

        if ($tentativas->isNotEmpty()) {
            $consulta->update([
                'situacao' => SituacaoTentativa::INTERROMPIDA->value,
                'finalizada_em' => $finalizadaEm,
                'erro' => $erro,
            ]);
        }

        return $tentativas->map(fn (TentativaProcessamento $tentativa): array => $this->dadosDaTentativa($tentativa))->all();
    }

    public function estaEmAndamento(int $tentativaId): bool
    {
        return TentativaProcessamento::query()
            ->whereKey($tentativaId)
            ->where('situacao', SituacaoTentativa::EM_ANDAMENTO->value)
            ->exists();
    }

    public function finalizar(
        int $tentativaId,
        SituacaoTentativa $situacao,
        CarbonInterface $finalizadaEm,
        ?string $erro = null,
    ): void {
        $atualizadas = TentativaProcessamento::query()
            ->whereKey($tentativaId)
            ->where('situacao', SituacaoTentativa::EM_ANDAMENTO->value)
            ->update([
                'situacao' => $situacao->value,
                'finalizada_em' => $finalizadaEm,
                'erro' => $erro,
            ]);

        if ($atualizadas !== 1) {
            throw new UnexpectedValueException('A tentativa de processamento não está mais em andamento.');
        }
    }

    /** @return array{id: int, numero_tentativa: int, data_referencia: string} */
    private function dadosDaTentativa(TentativaProcessamento $tentativa): array
    {
        return [
            'id' => $tentativa->id,
            'numero_tentativa' => $tentativa->numero_tentativa,
            'data_referencia' => $tentativa->data_referencia->toDateString(),
        ];
    }
}
