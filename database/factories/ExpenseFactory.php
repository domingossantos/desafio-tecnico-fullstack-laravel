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
    protected $model = Expense::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reimbursement_request_id' => ReimbursementRequest::factory(),
            'category' => fake()->randomElement(ExpenseCategory::cases()),
            'description' => fake()->sentence(4),
            'spent_on' => now()->subDays(fake()->numberBetween(1, 30))->toDateString(),
            'amount_cents' => fake()->numberBetween(100, 50000),
            'receipt_number' => strtoupper(fake()->bothify('REC-####??')),
            'notes' => null,
            'result' => null,
            'rejection_reasons' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'result' => ExpenseResult::Approved,
            'rejection_reasons' => null,
        ]);
    }

    /**
     * @param  array<int, RejectionReason|string>  $reasons
     */
    public function rejected(array $reasons = [RejectionReason::AmountAboveLimit]): static
    {
        return $this->state(fn (array $attributes) => [
            'result' => ExpenseResult::Rejected,
            'rejection_reasons' => $reasons,
        ]);
    }

    public function ofCategory(ExpenseCategory $category): static
    {
        return $this->state(fn (array $attributes) => [
            'category' => $category,
        ]);
    }
}
