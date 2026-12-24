<?php

namespace App\Jobs;

use App\Services\ReimbursementProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessReimbursement implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Menor que o retry_after da fila (90s). */
    public int $timeout = 60;

    public function __construct(public int $reimbursementId, public string $runUuid) {}

    public function backoff(): array
    {
        return [5, 15];
    }

    public function handle(ReimbursementProcessor $processor): void
    {
        $processor->process($this->reimbursementId, $this->runUuid);
    }

    public function failed(?Throwable $e): void
    {
        app(ReimbursementProcessor::class)->markAsFailed($this->reimbursementId, $this->runUuid, $e);
    }
}
