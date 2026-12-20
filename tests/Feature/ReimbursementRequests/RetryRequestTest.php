<?php

use App\Actions\ReimbursementRequests\RetryRequest;
use App\Casts\MoneyCast;
use App\Enums\AttemptStatus;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Console\WorkCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['queue.default' => 'database']);
    WorkCommand::flushState();
});

function rrPendingRequest(User $user, int $amountCents, string $receipt = 'REC-RETRY'): ReimbursementRequest
{
    $request = ReimbursementRequest::factory()->forUser($user)->pending()->create([
        'total_requested_cents' => $amountCents,
    ]);

    $request->expenses()->create([
        'category' => 'food',
        'description' => 'Despesa para reprocessamento',
        'spent_on' => now()->subDay()->toDateString(),
        'amount' => MoneyCast::format($amountCents),
        'receipt_number' => $receipt,
        'notes' => null,
    ]);

    return $request;
}

function rrWorkOnce(): void
{
    Artisan::call('queue:work', [
        'connection' => 'database',
        '--once' => true,
        '--sleep' => 0,
    ]);
}

test('RetryRequest volta failed para pending, limpa processed_at, preserva histórico e despacha Job', function () {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->failed()->create([
        'processed_at' => now(),
        'total_requested_cents' => 15000,
    ]);
    $protocol = $request->protocol;
    $submittedAt = $request->submitted_at?->toDateTimeString();

    foreach ([1, 2, 3] as $attemptNumber) {
        $request->processingAttempts()->create([
            'attempt' => $attemptNumber,
            'status' => 'failed',
            'started_at' => now()->subMinutes(5),
            'finished_at' => now()->subMinutes(4),
            'error' => 'Erro técnico da tentativa '.$attemptNumber,
        ]);
    }

    $result = (new RetryRequest)->handle($owner, $request);
    $fresh = $result->fresh()->load('processingAttempts');

    expect($result->status)->toBe(RequestStatus::Pending)
        ->and($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->processed_at)->toBeNull()
        ->and($fresh->submitted_at?->toDateTimeString())->toBe($submittedAt)
        ->and($fresh->protocol)->toBe($protocol)
        ->and($fresh->processingAttempts)->toHaveCount(3)
        ->and($fresh->processingAttempts->sortBy('attempt')->pluck('status')->values()->all())
        ->toBe([AttemptStatus::Failed, AttemptStatus::Failed, AttemptStatus::Failed])
        ->and(DB::table('jobs')->count())->toBe(1);

    $payload = json_decode((string) DB::table('jobs')->value('payload'), true);

    expect($payload['displayName'])->toBe(ProcessReimbursementRequest::class)
        ->and(unserialize($payload['data']['command'])->requestUuid)->toBe($fresh->uuid);
});

test('RetryRequest nega reprocessamento por outro usuário', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->failed()->create();

    expect(fn () => (new RetryRequest)->handle($other, $request))
        ->toThrow(AuthorizationException::class);

    expect($request->fresh()->status)->toBe(RequestStatus::Failed)
        ->and(DB::table('jobs')->count())->toBe(0);
});

test('RetryRequest nega reprocessamento fora do status failed', function (string $state) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$state}()->create();

    expect(fn () => (new RetryRequest)->handle($owner, $request))
        ->toThrow(AuthorizationException::class);

    expect($request->fresh()->status->value)->toBe($state)
        ->and(DB::table('jobs')->count())->toBe(0);
})->with([
    'rascunho' => 'draft',
    'aguardando' => 'pending',
    'processando' => 'processing',
    'processada' => 'processed',
]);

test('RetryRequest duplicado não despacha um segundo Job', function () {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->failed()->create();
    $request->processingAttempts()->create([
        'attempt' => 1,
        'status' => 'failed',
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
        'error' => 'Erro',
    ]);

    (new RetryRequest)->handle($owner, $request);

    expect($request->fresh()->status)->toBe(RequestStatus::Pending)
        ->and(DB::table('jobs')->count())->toBe(1);

    expect(fn () => (new RetryRequest)->handle($owner, $request))
        ->toThrow(AuthorizationException::class);

    expect(fn () => (new RetryRequest)->handle($owner, $request->fresh()))
        ->toThrow(AuthorizationException::class);

    $fresh = $request->fresh()->load('processingAttempts');

    expect($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->processingAttempts)->toHaveCount(1)
        ->and(DB::table('jobs')->count())->toBe(1);
});

test('fluxo real failed → RetryRequest → worker → processed preserva tentativas anteriores', function () {
    config([
        'reimbursement.simulate_failure' => true,
        'reimbursement.job_tries' => 3,
        'reimbursement.job_backoff' => [0, 0],
    ]);

    Log::spy();

    $owner = User::factory()->create();
    $request = rrPendingRequest($owner, 15000);

    ProcessReimbursementRequest::dispatch($request->uuid);

    rrWorkOnce();
    rrWorkOnce();
    rrWorkOnce();

    $failed = $request->fresh()->load('processingAttempts');

    expect($failed->status)->toBe(RequestStatus::Failed)
        ->and($failed->processed_at)->toBeNull()
        ->and($failed->processingAttempts)->toHaveCount(3)
        ->and($failed->processingAttempts->every(fn (ProcessingAttempt $attempt) => $attempt->status === AttemptStatus::Failed))->toBeTrue()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(1);

    config(['reimbursement.simulate_failure' => false]);

    $retried = (new RetryRequest)->handle($owner, $failed);

    expect($retried->status)->toBe(RequestStatus::Pending)
        ->and($retried->processed_at)->toBeNull()
        ->and($retried->processingAttempts)->toHaveCount(3)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(1);

    rrWorkOnce();

    $processed = $request->fresh()->load('expenses', 'processingAttempts');
    $attempts = $processed->processingAttempts->sortBy('attempt')->values();

    expect($processed->status)->toBe(RequestStatus::Processed)
        ->and($processed->processed_at)->not->toBeNull()
        ->and($processed->total_requested_cents)->toBe(15000)
        ->and($processed->total_approved_cents)->toBe(15000)
        ->and($processed->total_rejected_cents)->toBe(0)
        ->and($processed->approved_count)->toBe(1)
        ->and($processed->rejected_count)->toBe(0)
        ->and($processed->expenses->first()->result?->value)->toBe('approved')
        ->and($attempts)->toHaveCount(4)
        ->and($attempts->pluck('attempt')->all())->toBe([1, 2, 3, 4])
        ->and($attempts[0]->status)->toBe(AttemptStatus::Failed)
        ->and($attempts[1]->status)->toBe(AttemptStatus::Failed)
        ->and($attempts[2]->status)->toBe(AttemptStatus::Failed)
        ->and($attempts[3]->status)->toBe(AttemptStatus::Succeeded)
        ->and($attempts[3]->finished_at)->not->toBeNull()
        ->and($attempts[3]->error)->toBeNull()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(1);
});
