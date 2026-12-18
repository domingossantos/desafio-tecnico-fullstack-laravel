<?php

use App\Actions\ProcessRequest;
use App\Domain\ExpenseAnalyzer;
use App\Enums\AttemptStatus;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

/**
 * Solicitação enviada com 3 despesas aprovadas (650,00) e 1 reprovada (700,00).
 */
function pendingRequest(): ReimbursementRequest
{
    $request = ReimbursementRequest::factory()->pending()->create();

    foreach ([20_000, 25_000, 20_000, 70_000] as $cents) {
        Expense::factory()->for($request)->create(['amount_cents' => $cents, 'spent_on' => now()->subDays(5)]);
    }

    return $request;
}

function breakTheAnalyzer(string $message = 'Banco de dados indisponível.'): void
{
    test()->mock(ExpenseAnalyzer::class)
        ->shouldReceive('analyze')
        ->andThrow(new RuntimeException($message));
}

test('the job retries 3 times with backoff and never overlaps the same request', function () {
    $job = new ProcessReimbursementRequest(42);
    $middleware = $job->middleware()[0];

    expect($job->tries)->toBe(3)
        ->and($job->backoff)->toBe([10, 30, 60])
        ->and($middleware)->toBeInstanceOf(WithoutOverlapping::class)
        ->and($middleware->key)->toBe('42');
});

test('processing records each expense result, the totals and the attempt', function () {
    $request = pendingRequest();

    ProcessReimbursementRequest::dispatchSync($request->id);

    $request->refresh();

    expect($request->status)->toBe(RequestStatus::Processed)
        ->and($request->processed_at)->not->toBeNull()
        ->and($request->total_requested_cents)->toBe(135_000)
        ->and($request->total_approved_cents)->toBe(65_000)
        ->and($request->total_rejected_cents)->toBe(70_000)
        ->and($request->approved_count)->toBe(3)
        ->and($request->rejected_count)->toBe(1);

    $rejected = $request->expenses()->where('result', ExpenseResult::Rejected)->sole();
    expect($rejected->amount_cents)->toBe(70_000)
        ->and($rejected->rejection_reasons->all())->toBe([RejectionReason::AmountAboveLimit]);

    $attempt = $request->processingAttempts()->sole();
    expect($attempt->attempt)->toBe(1)
        ->and($attempt->status)->toBe(AttemptStatus::Succeeded)
        ->and($attempt->finished_at)->not->toBeNull()
        ->and($attempt->error)->toBeNull();
});

test('running the job twice does not duplicate the result', function () {
    $request = pendingRequest();

    ProcessReimbursementRequest::dispatchSync($request->id);
    $afterFirstRun = [
        'request' => $request->fresh()->only(['status', 'processed_at', 'total_approved_cents', 'total_rejected_cents', 'approved_count', 'rejected_count']),
        'expenses' => $request->expenses()->orderBy('id')->get(['id', 'result', 'rejection_reasons', 'updated_at'])->toArray(),
    ];

    $this->travel(5)->minutes();
    ProcessReimbursementRequest::dispatchSync($request->id);

    expect($request->fresh()->only(array_keys($afterFirstRun['request'])))->toEqual($afterFirstRun['request'])
        ->and($request->expenses()->orderBy('id')->get(['id', 'result', 'rejection_reasons', 'updated_at'])->toArray())->toEqual($afterFirstRun['expenses'])
        ->and($request->expenses()->count())->toBe(4)
        ->and($request->processingAttempts()->count())->toBe(1);
});

test('a failed attempt is recorded and nothing from the analysis is saved', function () {
    $request = pendingRequest();
    breakTheAnalyzer('Banco de dados indisponível.');

    expect(fn () => app(ProcessRequest::class)->handle($request->id))
        ->toThrow(RuntimeException::class, 'Banco de dados indisponível.');

    $request->refresh();

    expect($request->status)->toBe(RequestStatus::Processing)
        ->and($request->total_approved_cents)->toBe(0)
        ->and($request->expenses()->whereNotNull('result')->count())->toBe(0);

    $attempt = $request->processingAttempts()->sole();
    expect($attempt->status)->toBe(AttemptStatus::Failed)
        ->and($attempt->error)->toBe('Banco de dados indisponível.')
        ->and($attempt->finished_at)->not->toBeNull();
});

test('each new try is recorded as a new attempt', function () {
    $request = pendingRequest();
    breakTheAnalyzer();

    foreach ([1, 2, 3] as $try) {
        try {
            app(ProcessRequest::class)->handle($request->id);
        } catch (RuntimeException) {
            // O worker tentaria de novo depois do backoff.
        }
    }

    expect($request->processingAttempts()->orderBy('attempt')->pluck('attempt')->all())->toBe([1, 2, 3])
        ->and($request->processingAttempts()->where('status', AttemptStatus::Failed)->count())->toBe(3);
});

test('when the last try fails the request is marked as failed and logged', function () {
    $request = pendingRequest();
    breakTheAnalyzer('Banco de dados indisponível.');
    Log::spy();

    // A fila "sync" dos testes não repete: a primeira falha já é a última e chama failed().
    expect(fn () => ProcessReimbursementRequest::dispatchSync($request->id))
        ->toThrow(RuntimeException::class);

    expect($request->fresh()->status)->toBe(RequestStatus::Failed);

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context) => $context === [
        'reimbursement_request_id' => $request->id,
        'error' => 'Banco de dados indisponível.',
    ]);
});

test('failed() does not overwrite a request that was already processed', function () {
    $request = ReimbursementRequest::factory()->processed()->create();

    (new ProcessReimbursementRequest($request->id))->failed(new RuntimeException('atrasado'));

    expect($request->fresh()->status)->toBe(RequestStatus::Processed);
});

test('drafts and failed requests are not processed by a stray job', function (string $state) {
    $request = ReimbursementRequest::factory()->withExpenses(1)->{$state}()->create();
    $status = $request->status;

    ProcessReimbursementRequest::dispatchSync($request->id);

    expect($request->fresh()->status)->toBe($status)
        ->and($request->processingAttempts()->count())->toBe(0);
})->with(['draft' => 'withExpenses', 'failed' => 'failed']);

test('the failure simulation flag only works in the local environment', function (string $environment, bool $fails) {
    $request = pendingRequest();
    app()->detectEnvironment(fn () => $environment);
    config(['reimbursements.simulate_failure' => true]);

    $run = fn () => app(ProcessRequest::class)->handle($request->id);

    if ($fails) {
        expect($run)->toThrow(RuntimeException::class, 'Falha simulada');
        expect($request->fresh()->status)->toBe(RequestStatus::Processing);
    } else {
        $run();
        expect($request->fresh()->status)->toBe(RequestStatus::Processed);
    }
})->with([
    'local' => ['local', true],
    'testing' => ['testing', false],
    'production' => ['production', false],
]);
