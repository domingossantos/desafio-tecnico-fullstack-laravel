<?php

namespace Database\Factories;

use App\Enums\EtapaSolicitacao;
use App\Enums\SituacaoSolicitacao;
use App\Models\SolicitacaoReembolso;
use App\Models\TentativaProcessamento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TentativaProcessamento>
 */
class TentativaProcessamentoFactory extends Factory
{
    public function definition(): array
    {
        $agora = now();

        return [
            'solicitacao_reembolso_id' => SolicitacaoReembolso::factory()->state([
                'situacao' => SituacaoSolicitacao::PROCESSANDO,
                'etapa_atual' => EtapaSolicitacao::REVISAO,
                'ciclo_processamento' => 1,
                'enviada_em' => $agora,
            ]),
            'ciclo' => 1,
            'numero_tentativa' => 1,
            'data_referencia' => $agora->toDateString(),
            'iniciada_em' => $agora,
        ];
    }
}
