<?php

namespace Database\Factories;

use App\Enums\ResultadoDespesa;
use App\Models\Despesa;
use App\Models\MotivoReprovacao;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MotivoReprovacao>
 */
class MotivoReprovacaoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'despesa_id' => Despesa::factory()->state([
                'resultado' => ResultadoDespesa::REPROVADA,
                'valor_centavos' => 50001,
            ]),
            'codigo' => 'valor_acima_limite',
            'mensagem' => 'Valor superior ao limite de R$ 500,00.',
        ];
    }
}
