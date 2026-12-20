<?php

namespace Database\Factories;

use App\Enums\AttemptStatus;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProcessingAttempt>
 */
class ProcessingAttemptFactory extends Factory
{
    protected $model = ProcessingAttempt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reimbursement_request_id' => ReimbursementRequest::factory(),
            'attempt' => 1,
            'status' => AttemptStatus::Running,
            'started_at' => now(),
            'finished_at' => null,
            'error' => null,
        ];
    }

    public function running(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AttemptStatus::Running,
            'finished_at' => null,
            'error' => null,
        ]);
    }

    public function succeeded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AttemptStatus::Succeeded,
            'finished_at' => now(),
            'error' => null,
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => AttemptStatus::Failed,
            'finished_at' => now(),
            'error' => 'Erro técnico simulado durante o processamento.',
        ]);
    }

    public function withAttempt(int $attempt): static
    {
        return $this->state(fn (array $attributes) => [
            'attempt' => $attempt,
        ]);
    }
}
