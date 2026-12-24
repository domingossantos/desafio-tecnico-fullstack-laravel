<?php

namespace Database\Factories;

use App\Models\Expense;
use App\Models\Reimbursement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Expense> */
class ExpenseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reimbursement_id' => Reimbursement::factory(),
            'category' => fake()->randomElement(Expense::CATEGORIES),
            'description' => 'Despesa fictícia',
            'expense_date' => now()->subDays(3)->toDateString(),
            'amount_cents' => fake()->numberBetween(1000, 40000),
            'receipt_number' => fake()->unique()->numerify('NF-######'),
        ];
    }
}
