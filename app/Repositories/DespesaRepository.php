<?php

namespace App\Repositories;

use App\DTOs\DespesaDTO;
use App\DTOs\ResultadoAnaliseDespesaDTO;
use App\Enums\CodigoMotivoReprovacao;
use App\Models\Despesa;
use App\Models\MotivoReprovacao;
use Illuminate\Database\Eloquent\Builder;
use UnexpectedValueException;

class DespesaRepository
{
    /** @return list<array{id: int, categoria_id: int|null, categoria_nome: string|null, descricao: string|null, data_despesa: string|null, valor_centavos: int|null, numero_comprovante: string|null, observacoes: string|null}> */
    public function listarDaSolicitacao(int $solicitacaoId): array
    {
        return $this->consultaDaSolicitacao($solicitacaoId)
            ->get()
            ->map(fn (Despesa $despesa): array => $this->dadosDespesa($despesa))
            ->all();
    }

    public function listarResultadosDaSolicitacao(int $solicitacaoId): array
    {
        return $this->consultaDaSolicitacao($solicitacaoId)
            ->with(['motivosReprovacao' => fn ($consulta) => $consulta->orderBy('id')])
            ->get()
            ->map(fn (Despesa $despesa): array => [
                ...$this->dadosDespesa($despesa),
                'resultado' => $despesa->resultado?->value,
                'motivos_reprovacao' => $despesa->motivosReprovacao
                    ->map(fn (MotivoReprovacao $motivo): array => $motivo->only(['codigo', 'mensagem']))
                    ->all(),
            ])->all();
    }

    private function consultaDaSolicitacao(int $solicitacaoId): Builder
    {
        return Despesa::query()
            ->leftJoin('categorias_despesa as categorias', 'categorias.id', '=', 'despesas.categoria_id')
            ->where('despesas.solicitacao_reembolso_id', $solicitacaoId)
            ->orderBy('despesas.id')
            ->select(['despesas.*', 'categorias.nome as categoria_nome']);
    }

    private function dadosDespesa(Despesa $despesa): array
    {
        return [
            'id' => $despesa->id,
            'categoria_id' => $despesa->categoria_id,
            'categoria_nome' => $despesa->categoria_nome,
            'descricao' => $despesa->descricao,
            'data_despesa' => $despesa->data_despesa?->toDateString(),
            'valor_centavos' => $despesa->valor_centavos,
            'numero_comprovante' => $despesa->numero_comprovante,
            'observacoes' => $despesa->observacoes,
        ];
    }

    /** @return list<int> */
    public function listarIdsDaSolicitacao(int $solicitacaoId): array
    {
        return Despesa::query()
            ->where('solicitacao_reembolso_id', $solicitacaoId)
            ->pluck('id')
            ->all();
    }

    /** @param list<DespesaDTO> $despesas */
    public function sincronizar(int $solicitacaoId, array $despesas): void
    {
        $consulta = Despesa::query()->where('solicitacao_reembolso_id', $solicitacaoId);
        $idsMantidos = [];

        foreach ($despesas as $dados) {
            if ($dados->id !== null) {
                $idsMantidos[] = $dados->id;
            }
        }

        (clone $consulta)->whereNotIn('id', $idsMantidos)->delete();

        foreach ($despesas as $dados) {
            $atributos = [
                'categoria_id' => $dados->categoriaId,
                'descricao' => $dados->descricao,
                'data_despesa' => $dados->dataDespesa,
                'valor_centavos' => $dados->valorCentavos,
                'numero_comprovante' => $dados->numeroComprovante,
                'observacoes' => $dados->observacoes,
            ];

            if ($dados->id !== null) {
                (clone $consulta)->whereKey($dados->id)->update($atributos);

                continue;
            }

            $despesa = new Despesa($atributos);
            $despesa->solicitacao_reembolso_id = $solicitacaoId;
            $despesa->save();
        }
    }

    /** @param list<ResultadoAnaliseDespesaDTO> $resultados */
    public function publicarResultados(int $solicitacaoId, array $resultados): void
    {
        $despesas = Despesa::query()
            ->where('solicitacao_reembolso_id', $solicitacaoId)
            ->get()
            ->keyBy('id');

        if ($despesas->count() !== count($resultados)) {
            throw new UnexpectedValueException('A quantidade de resultados não corresponde às despesas da solicitação.');
        }

        foreach ($resultados as $resultado) {
            $despesa = $despesas->pull($resultado->despesaId);

            if ($despesa === null) {
                throw new UnexpectedValueException('O resultado não corresponde a uma despesa da solicitação.');
            }

            $despesa->resultado = $resultado->resultado;
            $despesa->save();

            $despesa->motivosReprovacao()->delete();
            $despesa->motivosReprovacao()->createMany(
                array_map(fn (CodigoMotivoReprovacao $motivo): array => [
                    'codigo' => $motivo->value,
                    'mensagem' => $motivo->mensagem(),
                ], $resultado->motivos),
            );
        }
    }

    public function limparResultadosDaSolicitacao(int $solicitacaoId): void
    {
        $despesas = Despesa::query()->where('solicitacao_reembolso_id', $solicitacaoId);

        MotivoReprovacao::query()
            ->whereIn('despesa_id', (clone $despesas)->select('id'))
            ->delete();

        $despesas->whereNotNull('resultado')->update(['resultado' => null]);
    }
}
