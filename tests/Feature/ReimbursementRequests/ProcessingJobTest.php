<?php

use App\Actions\ReimbursementRequests\ProcessRequest;
use App\Casts\MoneyCast;
use App\Enums\AttemptStatus;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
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

function pjExpenseData(int $amountCents, string $receipt, ?string $spentOn = null, array $overrides = []): array
{
    return array_merge([
        'category' => 'food',
        'description' => 'Despesa '.$receipt,
        'spent_on' => $spentOn ?? now()->subDay()->toDateString(),
        'amount_cents' => $amountCents,
        'receipt_number' => $receipt,
        'notes' => null,
    ], $overrides);
}

function pjPendingRequest(User $user, array $expenses, array $overrides = []): ReimbursementRequest
{
    $total = array_sum(array_column($expenses, 'amount_cents'));

    $request = ReimbursementRequest::factory()->forUser($user)->pending()->create(array_merge([
        'total_requested_cents' => $total,
    ], $overrides));

    foreach ($expenses as $expense) {
        $request->expenses()->create([
            'category' => $expense['category'],
            'description' => $expense['description'],
            'spent_on' => $expense['spent_on'],
            'amount' => MoneyCast::format($expense['amount_cents']),
            'receipt_number' => $expense['receipt_number'],
            'notes' => $expense['notes'],
        ]);
    }

    return $request;
}

function pjWorkOnce(): void
{
    Artisan::call('queue:work', [
        'connection' => 'database',
        '--once' => true,
        '--sleep' => 0,
    ]);
}

test('configuração de reembolso expõe os defaults esperados', function () {
    expect(config('reimbursement'))->toHaveKeys(['simulate_failure', 'job_tries', 'job_backoff'])
        ->and(config('reimbursement.job_tries'))->toBe(3)
        ->and(config('reimbursement.job_backoff'))->toBe([5, 15])
        ->and(config('reimbursement.simulate_failure'))->toBeBool();
});

test('Job com fila database processa o exemplo do README e persiste resultados, totais e tentativa', function () {
    $user = User::factory()->create();
    $request = pjPendingRequest($user, [
        pjExpenseData(15000, 'REC-001', null, ['category' => 'food', 'description' => 'Alimentação']),
        pjExpenseData(25000, 'REC-002', null, ['category' => 'transport', 'description' => 'Transporte']),
        pjExpenseData(70000, 'REC-003', null, ['category' => 'lodging', 'description' => 'Hospedagem']),
        pjExpenseData(25000, 'REC-004', null, ['category' => 'office_supplies', 'description' => 'Material de escritório']),
    ]);

    ProcessReimbursementRequest::dispatch($request->uuid);

    expect(DB::table('jobs')->count())->toBe(1);

    pjWorkOnce();

    $fresh = $request->fresh()->load('expenses', 'processingAttempts');
    $rejected = $fresh->expenses->firstWhere('result', ExpenseResult::Rejected);

    expect($fresh->status)->toBe(RequestStatus::Processed)
        ->and($fresh->processed_at)->not->toBeNull()
        ->and($fresh->submitted_at)->not->toBeNull()
        ->and($fresh->total_requested_cents)->toBe(135000)
        ->and($fresh->total_approved_cents)->toBe(65000)
        ->and($fresh->total_rejected_cents)->toBe(70000)
        ->and($fresh->total_requested)->toBe('1.350,00')
        ->and($fresh->total_approved)->toBe('650,00')
        ->and($fresh->total_rejected)->toBe('700,00')
        ->and($fresh->approved_count)->toBe(3)
        ->and($fresh->rejected_count)->toBe(1)
        ->and($fresh->expenses)->toHaveCount(4)
        ->and($fresh->expenses->where('result', ExpenseResult::Approved))->toHaveCount(3)
        ->and($fresh->expenses->where('result', ExpenseResult::Rejected))->toHaveCount(1)
        ->and($rejected->amount_cents)->toBe(70000)
        ->and($rejected->rejection_reasons->all())->toBe([RejectionReason::AmountAboveLimit])
        ->and($fresh->expenses->where('result', ExpenseResult::Approved)->every(fn (Expense $expense) => $expense->rejection_reasons === null))->toBeTrue()
        ->and($fresh->processingAttempts)->toHaveCount(1)
        ->and($fresh->processingAttempts->first()->attempt)->toBe(1)
        ->and($fresh->processingAttempts->first()->status)->toBe(AttemptStatus::Succeeded)
        ->and($fresh->processingAttempts->first()->started_at)->not->toBeNull()
        ->and($fresh->processingAttempts->first()->finished_at)->not->toBeNull()
        ->and($fresh->processingAttempts->first()->error)->toBeNull()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('Job persiste os três motivos de reprovação RF04 com normalização de comprovantes', function () {
    $user = User::factory()->create();
    $request = pjPendingRequest($user, [
        pjExpenseData(60000, 'REC-LIMITE'),
        pjExpenseData(10000, 'REC-FUTURO', now()->addDay()->toDateString()),
        pjExpenseData(5000, 'REC-DUP'),
        pjExpenseData(5000, ' rec-dup '),
    ]);

    ProcessReimbursementRequest::dispatch($request->uuid);
    pjWorkOnce();

    $fresh = $request->fresh()->load('expenses');
    $byReceipt = $fresh->expenses->keyBy(fn (Expense $expense) => trim($expense->receipt_number) === 'rec-dup' ? 'REC-DUP-2' : $expense->receipt_number);

    expect($fresh->status)->toBe(RequestStatus::Processed)
        ->and($fresh->total_requested_cents)->toBe(80000)
        ->and($fresh->total_approved_cents)->toBe(0)
        ->and($fresh->total_rejected_cents)->toBe(80000)
        ->and($fresh->approved_count)->toBe(0)
        ->and($fresh->rejected_count)->toBe(4)
        ->and($byReceipt['REC-LIMITE']->result)->toBe(ExpenseResult::Rejected)
        ->and($byReceipt['REC-LIMITE']->rejection_reasons->all())->toBe([RejectionReason::AmountAboveLimit])
        ->and($byReceipt['REC-FUTURO']->result)->toBe(ExpenseResult::Rejected)
        ->and($byReceipt['REC-FUTURO']->rejection_reasons->all())->toBe([RejectionReason::DateAfterProcessing])
        ->and($byReceipt['REC-DUP']->result)->toBe(ExpenseResult::Rejected)
        ->and($byReceipt['REC-DUP']->rejection_reasons->all())->toBe([RejectionReason::DuplicateReceipt])
        ->and($byReceipt['REC-DUP-2']->result)->toBe(ExpenseResult::Rejected)
        ->and($byReceipt['REC-DUP-2']->rejection_reasons->all())->toBe([RejectionReason::DuplicateReceipt]);
});

test('Job é idempotente e não duplica resultados nem tentativas em solicitação já processada', function () {
    $user = User::factory()->create();
    $request = pjPendingRequest($user, [
        pjExpenseData(15000, 'REC-001'),
    ]);

    ProcessReimbursementRequest::dispatch($request->uuid);
    pjWorkOnce();

    $snapshot = $request->fresh()->load('expenses', 'processingAttempts');

    ProcessReimbursementRequest::dispatch($request->uuid);
    pjWorkOnce();
    (new ProcessRequest)->handle($request->uuid);

    $fresh = $request->fresh()->load('expenses', 'processingAttempts');

    expect($fresh->status)->toBe(RequestStatus::Processed)
        ->and($fresh->processed_at->equalTo($snapshot->processed_at))->toBeTrue()
        ->and($fresh->total_requested_cents)->toBe(15000)
        ->and($fresh->total_approved_cents)->toBe(15000)
        ->and($fresh->total_rejected_cents)->toBe(0)
        ->and($fresh->approved_count)->toBe(1)
        ->and($fresh->rejected_count)->toBe(0)
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->uuid)->toBe($snapshot->expenses->first()->uuid)
        ->and($fresh->expenses->first()->result)->toBe(ExpenseResult::Approved)
        ->and($fresh->processingAttempts)->toHaveCount(1)
        ->and($fresh->processingAttempts->first()->uuid)->toBe($snapshot->processingAttempts->first()->uuid)
        ->and($fresh->processingAttempts->first()->status)->toBe(AttemptStatus::Succeeded)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('Job recupera solicitação em processing órfão encerrando a tentativa presa e registrando nova tentativa', function () {
    $user = User::factory()->create();
    $request = pjPendingRequest($user, [
        pjExpenseData(15000, 'REC-001'),
    ], [
        'status' => RequestStatus::Processing,
    ]);

    $orphan = $request->processingAttempts()->create([
        'attempt' => 1,
        'status' => 'running',
        'started_at' => now()->subMinutes(10),
    ]);

    ProcessReimbursementRequest::dispatch($request->uuid);
    pjWorkOnce();

    $fresh = $request->fresh()->load('expenses', 'processingAttempts');
    $attempts = $fresh->processingAttempts->sortBy('attempt')->values();

    expect($fresh->status)->toBe(RequestStatus::Processed)
        ->and($fresh->processed_at)->not->toBeNull()
        ->and($fresh->total_requested_cents)->toBe(15000)
        ->and($fresh->total_approved_cents)->toBe(15000)
        ->and($fresh->approved_count)->toBe(1)
        ->and($fresh->expenses->first()->result)->toBe(ExpenseResult::Approved)
        ->and($attempts)->toHaveCount(2)
        ->and($attempts[0]->uuid)->toBe($orphan->uuid)
        ->and($attempts[0]->status)->toBe(AttemptStatus::Failed)
        ->and($attempts[0]->finished_at)->not->toBeNull()
        ->and($attempts[0]->error)->toBe('Tentativa interrompida antes da conclusão.')
        ->and($attempts[1]->attempt)->toBe(2)
        ->and($attempts[1]->status)->toBe(AttemptStatus::Succeeded)
        ->and($attempts[1]->finished_at)->not->toBeNull()
        ->and($attempts[1]->error)->toBeNull();
});

test('falha técnica simulada respeita tentativas/backoff, marca failed, registra Log::error e preserva histórico', function () {
    config([
        'reimbursement.simulate_failure' => true,
        'reimbursement.job_tries' => 3,
        'reimbursement.job_backoff' => [0, 0],
    ]);

    Log::spy();

    $user = User::factory()->create();
    $request = pjPendingRequest($user, [
        pjExpenseData(15000, 'REC-001'),
    ]);

    ProcessReimbursementRequest::dispatch($request->uuid);

    $payload = json_decode((string) DB::table('jobs')->value('payload'), true);

    expect($payload['maxTries'])->toBe(3)
        ->and($payload['backoff'])->toBe('0,0')
        ->and(unserialize($payload['data']['command'])->requestUuid)->toBe($request->uuid);

    pjWorkOnce();

    expect($request->fresh()->status)->toBe(RequestStatus::Processing)
        ->and($request->processingAttempts()->count())->toBe(1)
        ->and($request->processingAttempts()->first()->status)->toBe(AttemptStatus::Failed)
        ->and($request->processingAttempts()->first()->error)->toContain('Falha técnica simulada')
        ->and($request->expenses()->first()->result)->toBeNull()
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    pjWorkOnce();

    expect($request->fresh()->status)->toBe(RequestStatus::Processing)
        ->and($request->processingAttempts()->count())->toBe(2)
        ->and($request->processingAttempts()->where('status', AttemptStatus::Failed)->count())->toBe(2)
        ->and(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('failed_jobs')->count())->toBe(0);

    pjWorkOnce();

    $fresh = $request->fresh()->load('expenses', 'processingAttempts');

    expect($fresh->status)->toBe(RequestStatus::Failed)
        ->and($fresh->processed_at)->toBeNull()
        ->and($fresh->submitted_at)->not->toBeNull()
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->result)->toBeNull()
        ->and($fresh->expenses->first()->rejection_reasons)->toBeNull()
        ->and($fresh->processingAttempts)->toHaveCount(3)
        ->and($fresh->processingAttempts->every(fn (ProcessingAttempt $attempt) => $attempt->status === AttemptStatus::Failed
            && $attempt->finished_at !== null
            && str_contains((string) $attempt->error, 'Falha técnica simulada')))->toBeTrue()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(1);

    Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context = []) use ($request) {
        return str_contains($message, 'Falha técnica definitiva')
            && ($context['request_uuid'] ?? null) === $request->uuid
            && ($context['previous_status'] ?? null) === 'processing'
            && ($context['updated_to_failed'] ?? null) === true
            && str_contains((string) ($context['error'] ?? ''), 'Falha técnica simulada');
    })->once();
});

test('simulação de falha é ignorada em produção mesmo com a configuração habilitada', function () {
    config([
        'reimbursement.simulate_failure' => true,
        'reimbursement.job_tries' => 3,
        'reimbursement.job_backoff' => [0, 0],
    ]);
    app()->detectEnvironment(fn (): string => 'production');

    expect(app()->isProduction())->toBeTrue();

    $user = User::factory()->create();
    $request = pjPendingRequest($user, [
        pjExpenseData(15000, 'REC-PROD'),
    ]);

    ProcessReimbursementRequest::dispatch($request->uuid);
    pjWorkOnce();

    $fresh = $request->fresh()->load('expenses', 'processingAttempts');

    expect($fresh->status)->toBe(RequestStatus::Processed)
        ->and($fresh->processed_at)->not->toBeNull()
        ->and($fresh->total_approved_cents)->toBe(15000)
        ->and($fresh->expenses->first()->result)->toBe(ExpenseResult::Approved)
        ->and($fresh->processingAttempts)->toHaveCount(1)
        ->and($fresh->processingAttempts->first()->status)->toBe(AttemptStatus::Succeeded)
        ->and($fresh->processingAttempts->first()->error)->toBeNull()
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('failed() marca solicitação failed e encerra tentativa running preservando histórico', function (string $state) {
    Log::spy();

    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->{$state}()->create([
        'total_requested_cents' => 15000,
    ]);

    $succeeded = $request->processingAttempts()->create([
        'attempt' => 1,
        'status' => 'succeeded',
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
        'error' => null,
    ]);
    $failed = $request->processingAttempts()->create([
        'attempt' => 2,
        'status' => 'failed',
        'started_at' => now()->subMinutes(8),
        'finished_at' => now()->subMinutes(7),
        'error' => 'Erro anterior',
    ]);
    $running = $request->processingAttempts()->create([
        'attempt' => 3,
        'status' => 'running',
        'started_at' => now()->subMinute(),
        'finished_at' => null,
        'error' => null,
    ]);

    $message = 'Falha técnica definitiva '.str_repeat('x', 6000);
    (new ProcessReimbursementRequest($request->uuid))->failed(new RuntimeException($message));

    $fresh = $request->fresh()->load('processingAttempts');
    $freshSucceeded = $fresh->processingAttempts->firstWhere('uuid', $succeeded->uuid);
    $freshFailed = $fresh->processingAttempts->firstWhere('uuid', $failed->uuid);
    $freshRunning = $fresh->processingAttempts->firstWhere('uuid', $running->uuid);

    expect($fresh->status)->toBe(RequestStatus::Failed)
        ->and($fresh->processingAttempts)->toHaveCount(3)
        ->and($freshRunning->status)->toBe(AttemptStatus::Failed)
        ->and($freshRunning->finished_at)->not->toBeNull()
        ->and($freshRunning->updated_at->equalTo($freshRunning->finished_at))->toBeTrue()
        ->and($freshRunning->error)->toContain('Falha técnica definitiva')
        ->and(mb_strlen((string) $freshRunning->error))->toBe(5000)
        ->and($freshSucceeded->status)->toBe(AttemptStatus::Succeeded)
        ->and($freshSucceeded->finished_at)->not->toBeNull()
        ->and($freshSucceeded->error)->toBeNull()
        ->and($freshFailed->status)->toBe(AttemptStatus::Failed)
        ->and($freshFailed->error)->toBe('Erro anterior');

    Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context = []) use ($request, $state) {
        return str_contains($message, 'Falha técnica definitiva')
            && ($context['request_uuid'] ?? null) === $request->uuid
            && ($context['previous_status'] ?? null) === $state
            && ($context['updated_to_failed'] ?? null) === true
            && str_contains((string) ($context['error'] ?? ''), 'Falha técnica definitiva');
    })->once();
})->with([
    'pendente' => ['pending'],
    'processando' => ['processing'],
]);

test('failed() nunca sobrescreve solicitação já processada e preserva o histórico', function () {
    Log::spy();

    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->processed()->create([
        'total_requested_cents' => 15000,
        'total_approved_cents' => 15000,
        'approved_count' => 1,
    ]);
    $attempt = $request->processingAttempts()->create([
        'attempt' => 1,
        'status' => 'succeeded',
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
    ]);

    $job = new ProcessReimbursementRequest($request->uuid);
    $job->failed(new RuntimeException('Erro técnico tardio após conclusão'));

    $fresh = $request->fresh()->load('processingAttempts');

    expect($fresh->status)->toBe(RequestStatus::Processed)
        ->and($fresh->total_approved_cents)->toBe(15000)
        ->and($fresh->processingAttempts)->toHaveCount(1)
        ->and($fresh->processingAttempts->first()->uuid)->toBe($attempt->uuid)
        ->and($fresh->processingAttempts->first()->status)->toBe(AttemptStatus::Succeeded);

    Log::shouldHaveReceived('error')->withArgs(function (string $message, array $context = []) use ($request) {
        return str_contains($message, 'Falha técnica definitiva')
            && ($context['request_uuid'] ?? null) === $request->uuid
            && ($context['previous_status'] ?? null) === 'processed'
            && ($context['updated_to_failed'] ?? null) === false
            && str_contains((string) ($context['error'] ?? ''), 'Erro técnico tardio');
    })->once();
});
