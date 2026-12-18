<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReimbursementRequest>
 */
class ReimbursementRequestFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => RequestStatus::Draft,
            'requester_name' => fake()->name(),
            'cpf' => fake()->cpf(false),
            'email' => fake()->safeEmail(),
            'department' => fake()->randomElement(['Financeiro', 'Comercial', 'Tecnologia', 'Marketing', 'Operações', 'Recursos Humanos']),
            'justification' => fake()->randomElement([
                'Visita técnica a cliente fora da cidade.',
                'Participação em feira do setor.',
                'Treinamento presencial da equipe.',
                'Reunião comercial com fornecedor.',
                'Implantação de sistema em filial.',
            ]),
        ];
    }

    public function pending(): static
    {
        return $this->submitted(RequestStatus::Pending);
    }

    public function processing(): static
    {
        return $this->submitted(RequestStatus::Processing);
    }

    public function processed(): static
    {
        return $this->submitted(RequestStatus::Processed)->state(fn () => [
            'processed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->submitted(RequestStatus::Failed);
    }

    /**
     * Cria a solicitação com despesas e grava o total solicitado.
     */
    public function withExpenses(int $count = 3): static
    {
        return $this->has(Expense::factory()->count($count))
            ->afterCreating(function (ReimbursementRequest $request) {
                $request->forceFill([
                    'total_requested_cents' => $request->expenses()->sum('amount_cents'),
                ])->save();
            });
    }

    private function submitted(RequestStatus $status): static
    {
        return $this->state(fn () => [
            'status' => $status,
            'protocol' => fake()->unique()->numerify('REE-'.now()->year.'-######'),
            'submitted_at' => now()->subHour(),
        ]);
    }
}
