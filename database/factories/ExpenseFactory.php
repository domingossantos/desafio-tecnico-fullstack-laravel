<?php

namespace Database\Factories;

use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $category = fake()->randomElement(ExpenseCategory::cases());

        return [
            'reimbursement_request_id' => ReimbursementRequest::factory(),
            'category' => $category,
            'description' => match ($category) {
                ExpenseCategory::Food => fake()->randomElement(['Almoço com cliente', 'Jantar durante viagem', 'Café da manhã no hotel']),
                ExpenseCategory::Transport => fake()->randomElement(['Táxi até o aeroporto', 'Corrida por aplicativo', 'Passagem de ônibus']),
                ExpenseCategory::Lodging => fake()->randomElement(['Diária de hotel', 'Pousada durante visita técnica']),
                ExpenseCategory::Fuel => fake()->randomElement(['Abastecimento do veículo', 'Combustível para deslocamento']),
                ExpenseCategory::OfficeSupplies => fake()->randomElement(['Papel e canetas', 'Cartuchos de impressora']),
                ExpenseCategory::Other => fake()->randomElement(['Estacionamento', 'Pedágio']),
            },
            'spent_on' => fake()->dateTimeBetween('-60 days', '-1 day'),
            'amount_cents' => fake()->numberBetween(1_000, 45_000),
            'receipt_number' => fake()->unique()->numerify('NF-######'),
            'notes' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'result' => ExpenseResult::Approved,
            'rejection_reasons' => null,
        ]);
    }

    public function rejected(RejectionReason ...$reasons): static
    {
        return $this->state(fn () => [
            'result' => ExpenseResult::Rejected,
            'rejection_reasons' => $reasons,
        ]);
    }
}
