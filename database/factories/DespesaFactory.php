<?php

namespace Database\Factories;

use App\Models\CategoriaDespesa;
use App\Models\Despesa;
use App\Models\SolicitacaoReembolso;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Despesa>
 */
class DespesaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'solicitacao_reembolso_id' => SolicitacaoReembolso::factory(),
            'categoria_id' => CategoriaDespesa::factory(),
            'descricao' => fake()->sentence(),
            'data_despesa' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'valor_centavos' => fake()->numberBetween(1, 50000),
            'numero_comprovante' => fake()->numerify('########'),
            'observacoes' => fake()->optional()->sentence(),
        ];
    }
}
