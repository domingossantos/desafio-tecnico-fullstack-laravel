<?php

namespace Database\Factories;

use App\Models\SolicitacaoReembolso;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SolicitacaoReembolso>
 */
class SolicitacaoReembolsoFactory extends Factory
{
    public function definition(): array
    {
        return [
            'usuario_id' => User::factory(),
            'nome_solicitante' => fake()->name(),
            'cpf' => fake('pt_BR')->cpf(false),
            'email' => fake()->safeEmail(),
            'departamento' => fake()->randomElement(['Financeiro', 'Comercial', 'Tecnologia', 'Administrativo']),
            'justificativa' => fake()->sentence(),
        ];
    }

    public function incompleta(): static
    {
        return $this->state([
            'nome_solicitante' => null,
            'cpf' => null,
            'email' => null,
            'departamento' => null,
            'justificativa' => null,
        ]);
    }
}
