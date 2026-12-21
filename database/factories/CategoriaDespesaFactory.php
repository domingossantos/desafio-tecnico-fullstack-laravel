<?php

namespace Database\Factories;

use App\Models\CategoriaDespesa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CategoriaDespesa>
 */
class CategoriaDespesaFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nome' => fake()->unique()->words(3, true),
        ];
    }
}
