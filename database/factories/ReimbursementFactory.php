<?php

namespace Database\Factories;

use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Reimbursement> */
class ReimbursementFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'requester_name' => 'Pessoa Fictícia',
            'cpf' => '52998224725', // CPF de exemplo, apenas com dígitos verificadores válidos
            'email' => 'pessoa@example.com',
            'department' => 'Financeiro',
            'justification' => 'Viagem a trabalho (dado fictício).',
        ];
    }
}
