<?php

use App\Actions\RetryRequest;
use App\Enums\AttemptStatus;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('a failed request goes back to the queue', function () {
    Queue::fake();
    $request = ReimbursementRequest::factory()->withExpenses(1)->failed()->create();

    expect(app(RetryRequest::class)->handle($request))->toBeTrue()
        ->and($request->status)->toBe(RequestStatus::Pending);

    Queue::assertPushed(
        ProcessReimbursementRequest::class,
        fn ($job) => $job->requestId === $request->id && $job->afterCommit === true,
    );
});

test('retrying twice queues a single job', function () {
    Queue::fake();
    $request = ReimbursementRequest::factory()->withExpenses(1)->failed()->create();
    $otherTab = ReimbursementRequest::find($request->id);

    expect(app(RetryRequest::class)->handle($request))->toBeTrue()
        ->and(app(RetryRequest::class)->handle($otherTab))->toBeFalse();

    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('only failed requests can be retried', function (string $state) {
    Queue::fake();
    $request = ReimbursementRequest::factory()->withExpenses(1)->{$state}()->create();
    $status = $request->status;

    expect(app(RetryRequest::class)->handle($request))->toBeFalse()
        ->and($request->status)->toBe($status);

    Queue::assertNothingPushed();
})->with(['draft' => 'withExpenses', 'pending' => 'pending', 'processing' => 'processing', 'processed' => 'processed']);

test('a retried request is processed and keeps the attempt history', function () {
    $request = ReimbursementRequest::factory()->withExpenses(2)->failed()->create();
    ProcessingAttempt::factory()->for($request)->failed('Banco de dados indisponível.')->create(['attempt' => 1]);

    // Fila "sync" dos testes: o job roda na hora.
    app(RetryRequest::class)->handle($request);

    $request->refresh();

    expect($request->status)->toBe(RequestStatus::Processed)
        ->and($request->processingAttempts()->orderBy('attempt')->get()->map(fn ($attempt) => [$attempt->attempt, $attempt->status])->all())
        ->toBe([[1, AttemptStatus::Failed], [2, AttemptStatus::Succeeded]]);
});
