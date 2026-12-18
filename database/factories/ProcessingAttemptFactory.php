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
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reimbursement_request_id' => ReimbursementRequest::factory(),
            'attempt' => 1,
            'status' => AttemptStatus::Succeeded,
            'started_at' => now()->subMinute(),
            'finished_at' => now(),
            'error' => null,
        ];
    }

    public function failed(string $error = 'Falha simulada no processamento.'): static
    {
        return $this->state(fn () => [
            'status' => AttemptStatus::Failed,
            'error' => $error,
        ]);
    }
}
