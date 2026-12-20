<?php

use App\Enums\AttemptStatus;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('todos os models geram UUID v7 como chave Eloquent', function () {
    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->create();
    $expense = Expense::factory()->for($request)->create();
    $attempt = ProcessingAttempt::factory()->for($request)->create();

    foreach ([$user, $request, $expense, $attempt] as $model) {
        expect($model->getKeyName())->toBe('uuid')
            ->and($model->getKeyType())->toBe('string')
            ->and($model->getIncrementing())->toBeFalse()
            ->and($model->getKey())->toBe($model->uuid)
            ->and($model->getRouteKey())->toBe($model->uuid)
            ->and($model->getRouteKeyName())->toBe('uuid')
            ->and(Str::isUuid($model->uuid))->toBeTrue()
            ->and($model->uuid[14])->toBe('7');
    }
});

test('id interno não é preenchido no create sem refresh e não é exposto', function () {
    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->create();
    $expense = Expense::factory()->for($request)->create();
    $attempt = ProcessingAttempt::factory()->for($request)->create();

    foreach ([$user, $request, $expense, $attempt] as $model) {
        expect($model->getRawOriginal('id'))->toBeNull()
            ->and(array_key_exists('id', $model->toArray()))->toBeFalse()
            ->and($model->fresh()->id)->toBeInt()
            ->and($model->fresh()->id)->toBeGreaterThan(0);
    }
});

test('User oculta id e atributos sensíveis na serialização', function () {
    $user = User::factory()->create();

    $array = $user->fresh()->toArray();

    expect($array)->toHaveKey('uuid')
        ->and($array)->not->toHaveKey('id')
        ->and($array)->not->toHaveKey('password')
        ->and($array)->not->toHaveKey('two_factor_secret')
        ->and($array)->not->toHaveKey('two_factor_recovery_codes')
        ->and($array)->not->toHaveKey('remember_token');
});

test('relacionamentos usam UUID como chave', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->create();
    $expense = Expense::factory()->for($request)->create();
    $attempt = ProcessingAttempt::factory()->for($request)->create();
    ReimbursementRequest::factory()->forUser($otherUser)->create();

    expect($user->reimbursementRequests())->toBeInstanceOf(HasMany::class)
        ->and($request->user())->toBeInstanceOf(BelongsTo::class)
        ->and($request->expenses())->toBeInstanceOf(HasMany::class)
        ->and($request->processingAttempts())->toBeInstanceOf(HasMany::class)
        ->and($expense->reimbursementRequest())->toBeInstanceOf(BelongsTo::class)
        ->and($attempt->reimbursementRequest())->toBeInstanceOf(BelongsTo::class);

    expect($user->reimbursementRequests)->toHaveCount(1)
        ->and($user->reimbursementRequests->first()->uuid)->toBe($request->uuid)
        ->and($request->user->uuid)->toBe($user->uuid)
        ->and($request->expenses->first()->uuid)->toBe($expense->uuid)
        ->and($request->processingAttempts->first()->uuid)->toBe($attempt->uuid)
        ->and($expense->reimbursementRequest->uuid)->toBe($request->uuid)
        ->and($attempt->reimbursementRequest->uuid)->toBe($request->uuid);
});

test('ReimbursementRequest faz cast de status, datas e totais em centavos', function () {
    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->processed()->create([
        'total_requested_cents' => 135000,
        'total_approved_cents' => 65000,
        'total_rejected_cents' => 70000,
        'approved_count' => 3,
        'rejected_count' => 1,
    ])->fresh();

    expect($request->status)->toBe(RequestStatus::Processed)
        ->and($request->total_requested_cents)->toBe(135000)
        ->and($request->total_approved_cents)->toBe(65000)
        ->and($request->total_rejected_cents)->toBe(70000)
        ->and($request->approved_count)->toBe(3)
        ->and($request->rejected_count)->toBe(1)
        ->and($request->submitted_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($request->processed_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($request->total_requested)->toBe('1.350,00')
        ->and($request->total_approved)->toBe('650,00')
        ->and($request->total_rejected)->toBe('700,00')
        ->and($request->toArray()['total_requested'])->toBe('1.350,00')
        ->and($request->toArray()['total_approved'])->toBe('650,00')
        ->and($request->toArray()['total_rejected'])->toBe('700,00');
});

test('totais aceitam escrita em texto brasileiro via MoneyCast', function () {
    $request = ReimbursementRequest::factory()->create();

    $request->forceFill([
        'total_requested' => 'R$ 1.350,00',
        'total_approved' => '650,00',
        'total_rejected' => '700,00',
    ])->save();

    $fresh = $request->fresh();

    expect($fresh->total_requested_cents)->toBe(135000)
        ->and($fresh->total_approved_cents)->toBe(65000)
        ->and($fresh->total_rejected_cents)->toBe(70000)
        ->and($fresh->total_requested)->toBe('1.350,00');
});

test('Expense faz cast de enums, data, money e motivos de reprovação', function () {
    $request = ReimbursementRequest::factory()->create();
    $expense = Expense::factory()->for($request)->rejected([
        RejectionReason::AmountAboveLimit,
        RejectionReason::DuplicateReceipt,
    ])->create([
        'category' => ExpenseCategory::Food,
        'spent_on' => '2026-12-01',
        'amount' => '1.234,56',
    ])->fresh();

    expect($expense->category)->toBe(ExpenseCategory::Food)
        ->and($expense->spent_on)->toBeInstanceOf(CarbonInterface::class)
        ->and($expense->spent_on->toDateString())->toBe('2026-12-01')
        ->and($expense->amount_cents)->toBe(123456)
        ->and($expense->amount)->toBe('1.234,56')
        ->and($expense->toArray()['amount'])->toBe('1.234,56')
        ->and($expense->result)->toBe(ExpenseResult::Rejected)
        ->and($expense->rejection_reasons)->toBeInstanceOf(Collection::class)
        ->and($expense->rejection_reasons->all())->toBe([
            RejectionReason::AmountAboveLimit,
            RejectionReason::DuplicateReceipt,
        ]);

    $storedReasons = json_decode(
        (string) DB::table('expenses')->where('uuid', $expense->uuid)->value('rejection_reasons'),
        true
    );

    expect($storedReasons)->toBe(['amount_above_limit', 'duplicate_receipt']);
});

test('Expense aprovada mantém result approved e rejection_reasons nulo', function () {
    $expense = Expense::factory()->approved()->create([
        'category' => 'transport',
        'amount' => '150,00',
    ])->fresh();

    expect($expense->category)->toBe(ExpenseCategory::Transport)
        ->and($expense->result)->toBe(ExpenseResult::Approved)
        ->and($expense->rejection_reasons)->toBeNull()
        ->and($expense->amount_cents)->toBe(15000)
        ->and($expense->amount)->toBe('150,00');
});

test('ProcessingAttempt faz cast de status, datas e tentativa', function () {
    $attempt = ProcessingAttempt::factory()->failed()->create([
        'attempt' => 2,
    ])->fresh();

    expect($attempt->attempt)->toBe(2)
        ->and($attempt->status)->toBe(AttemptStatus::Failed)
        ->and($attempt->started_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($attempt->finished_at)->toBeInstanceOf(CarbonInterface::class)
        ->and($attempt->error)->not->toBeNull();
});

test('ReimbursementRequest bloqueia status, protocolo, totais, datas e FK no fill', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $request = $user->reimbursementRequests()->create([
        'requester_name' => 'Maria Teste',
        'cpf' => '52998224725',
        'email' => 'maria@example.com',
        'department' => 'Financeiro',
        'justification' => 'Viagem a trabalho',
        'user_id' => $otherUser->uuid,
        'status' => 'processed',
        'protocol' => 'HACK-0001',
        'total_requested_cents' => 999999,
        'total_approved_cents' => 999999,
        'total_rejected_cents' => 999999,
        'approved_count' => 99,
        'rejected_count' => 99,
        'submitted_at' => now(),
        'processed_at' => now(),
    ])->fresh();

    expect($request->user_id)->toBe($user->uuid)
        ->and($request->status)->toBe(RequestStatus::Draft)
        ->and($request->protocol)->toBeNull()
        ->and($request->total_requested_cents)->toBe(0)
        ->and($request->total_approved_cents)->toBe(0)
        ->and($request->total_rejected_cents)->toBe(0)
        ->and($request->approved_count)->toBe(0)
        ->and($request->rejected_count)->toBe(0)
        ->and($request->submitted_at)->toBeNull()
        ->and($request->processed_at)->toBeNull();
});

test('Expense bloqueia result, rejection_reasons, FK e amount_cents no fill', function () {
    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->create();
    $otherRequest = ReimbursementRequest::factory()->forUser($user)->create();

    $expense = $request->expenses()->create([
        'category' => 'food',
        'description' => 'Almoço',
        'spent_on' => '2026-12-01',
        'amount' => '150,00',
        'receipt_number' => 'REC-0001',
        'notes' => 'Observação',
        'result' => 'approved',
        'rejection_reasons' => ['amount_above_limit'],
        'reimbursement_request_id' => $otherRequest->uuid,
        'amount_cents' => 999999,
    ])->fresh();

    expect($expense->reimbursement_request_id)->toBe($request->uuid)
        ->and($expense->result)->toBeNull()
        ->and($expense->rejection_reasons)->toBeNull()
        ->and($expense->amount_cents)->toBe(15000)
        ->and($expense->amount)->toBe('150,00');
});

test('ProcessingAttempt bloqueia FK no fill e mantém os demais campos fillable', function () {
    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->create();
    $otherRequest = ReimbursementRequest::factory()->forUser($user)->create();

    $attempt = $request->processingAttempts()->create([
        'attempt' => 1,
        'status' => 'failed',
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
        'error' => 'Falha técnica',
        'reimbursement_request_id' => $otherRequest->uuid,
    ])->fresh();

    expect($attempt->reimbursement_request_id)->toBe($request->uuid)
        ->and($attempt->status)->toBe(AttemptStatus::Failed)
        ->and($attempt->error)->toBe('Falha técnica');
});

test('factories oferecem estados coerentes com UUID', function () {
    $draft = ReimbursementRequest::factory()->draft()->create();
    $pending = ReimbursementRequest::factory()->pending()->create();
    $processing = ReimbursementRequest::factory()->processing()->create();
    $processed = ReimbursementRequest::factory()->processed()->create();
    $failed = ReimbursementRequest::factory()->failed()->create();

    expect($draft->status)->toBe(RequestStatus::Draft)->and($draft->protocol)->toBeNull()
        ->and($pending->status)->toBe(RequestStatus::Pending)->and($pending->protocol)->not->toBeNull()
        ->and($processing->status)->toBe(RequestStatus::Processing)->and($processing->protocol)->not->toBeNull()
        ->and($processed->status)->toBe(RequestStatus::Processed)->and($processed->protocol)->not->toBeNull()
        ->and($failed->status)->toBe(RequestStatus::Failed)->and($failed->protocol)->not->toBeNull();

    foreach ([$draft, $pending, $processing, $processed, $failed] as $request) {
        expect(Str::isUuid($request->uuid))->toBeTrue();
    }

    expect(ProcessingAttempt::factory()->running()->create()->status)->toBe(AttemptStatus::Running)
        ->and(ProcessingAttempt::factory()->succeeded()->create()->status)->toBe(AttemptStatus::Succeeded)
        ->and(ProcessingAttempt::factory()->failed()->create()->status)->toBe(AttemptStatus::Failed);
});
