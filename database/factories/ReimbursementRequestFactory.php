<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ReimbursementRequest>
 */
class ReimbursementRequestFactory extends Factory
{
    protected $model = ReimbursementRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'protocol' => null,
            'status' => RequestStatus::Draft,
            'requester_name' => fake()->name(),
            'cpf' => fake()->cpf(false),
            'email' => fake()->safeEmail(),
            'department' => fake()->randomElement(['Financeiro', 'Comercial', 'Operações', 'Tecnologia', 'Marketing']),
            'justification' => fake()->sentence(8),
            'total_requested_cents' => 0,
            'total_approved_cents' => 0,
            'total_rejected_cents' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
            'submitted_at' => null,
            'processed_at' => null,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'protocol' => null,
            'status' => RequestStatus::Draft,
            'submitted_at' => null,
            'processed_at' => null,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'protocol' => $this->newProtocol(),
            'status' => RequestStatus::Pending,
            'submitted_at' => now(),
            'processed_at' => null,
        ]);
    }

    public function processing(): static
    {
        return $this->state(fn (array $attributes) => [
            'protocol' => $this->newProtocol(),
            'status' => RequestStatus::Processing,
            'submitted_at' => now()->subMinutes(2),
            'processed_at' => null,
        ]);
    }

    public function processed(): static
    {
        return $this->state(fn (array $attributes) => [
            'protocol' => $this->newProtocol(),
            'status' => RequestStatus::Processed,
            'submitted_at' => now()->subMinutes(5),
            'processed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'protocol' => $this->newProtocol(),
            'status' => RequestStatus::Failed,
            'submitted_at' => now()->subMinutes(10),
            'processed_at' => null,
        ]);
    }

    public function forUser(User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user->uuid,
            'requester_name' => $user->name,
            'email' => $user->email,
        ]);
    }

    protected function newProtocol(): string
    {
        return 'REQ-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
    }
}
