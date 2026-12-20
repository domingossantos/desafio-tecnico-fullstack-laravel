<?php

use App\Enums\AttemptStatus;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

test('seeders criam os usuários fictícios de demonstração verificados', function () {
    $demo = User::query()->where('email', 'demo@example.com')->first();
    $other = User::query()->where('email', 'outro@example.com')->first();

    expect($demo)->not->toBeNull()
        ->and($other)->not->toBeNull()
        ->and(User::count())->toBe(2)
        ->and($demo->name)->toBe('Maria Fernanda Lima')
        ->and($other->name)->toBe('João Pedro Almeida')
        ->and($demo->email_verified_at)->not->toBeNull()
        ->and($other->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', $demo->password))->toBeTrue()
        ->and(Hash::check('password', $other->password))->toBeTrue()
        ->and($demo->uuid)->not->toBe($other->uuid);
});

test('credenciais demo funcionam no login', function (string $email) {
    $response = $this->post(route('login.store'), [
        'email' => $email,
        'password' => 'password',
    ]);

    $this->assertAuthenticated();
    $response->assertRedirect(route('dashboard', absolute: false));
})->with([
    'demo' => 'demo@example.com',
    'outro' => 'outro@example.com',
]);

test('seeder cobre rascunho incompleto e rascunho completo com despesas', function () {
    $demo = User::query()->where('email', 'demo@example.com')->firstOrFail();
    $drafts = $demo->reimbursementRequests()->where('status', RequestStatus::Draft)->get();

    expect($drafts)->toHaveCount(2);

    $incomplete = $drafts->first(fn (ReimbursementRequest $request) => $request->expenses()->count() === 0);
    $complete = $drafts->first(fn (ReimbursementRequest $request) => $request->expenses()->count() > 0);

    expect($incomplete)->not->toBeNull()
        ->and($incomplete->protocol)->toBeNull()
        ->and($incomplete->submitted_at)->toBeNull()
        ->and($incomplete->processed_at)->toBeNull()
        ->and($incomplete->total_requested_cents)->toBe(0);

    expect($complete)->not->toBeNull()
        ->and($complete->protocol)->toBeNull()
        ->and($complete->expenses)->toHaveCount(2)
        ->and($complete->total_requested_cents)->toBe(40000)
        ->and($complete->total_requested)->toBe('400,00')
        ->and($complete->submitted_at)->toBeNull();

    foreach ($complete->expenses as $expense) {
        expect($expense->result)->toBeNull()
            ->and($expense->rejection_reasons)->toBeNull()
            ->and($expense->amount_cents)->toBeGreaterThan(0);
    }
});

test('seeder cobre solicitação processada com o exemplo do README', function () {
    $request = ReimbursementRequest::query()
        ->where('protocol', 'REQ-2026-0001')
        ->with(['expenses', 'user'])
        ->firstOrFail();

    expect($request->status)->toBe(RequestStatus::Processed)
        ->and($request->user->email)->toBe('demo@example.com')
        ->and($request->total_requested_cents)->toBe(135000)
        ->and($request->total_approved_cents)->toBe(65000)
        ->and($request->total_rejected_cents)->toBe(70000)
        ->and($request->approved_count)->toBe(3)
        ->and($request->rejected_count)->toBe(1)
        ->and($request->total_requested)->toBe('1.350,00')
        ->and($request->total_approved)->toBe('650,00')
        ->and($request->total_rejected)->toBe('700,00')
        ->and($request->submitted_at)->not->toBeNull()
        ->and($request->processed_at)->not->toBeNull()
        ->and($request->expenses)->toHaveCount(4)
        ->and($request->expenses->where('result', ExpenseResult::Approved))->toHaveCount(3)
        ->and($request->expenses->where('result', ExpenseResult::Rejected))->toHaveCount(1);

    $rejected = $request->expenses->firstWhere('result', ExpenseResult::Rejected);

    expect($rejected->amount_cents)->toBe(70000)
        ->and($rejected->rejection_reasons->all())->toBe([RejectionReason::AmountAboveLimit])
        ->and($request->expenses->pluck('receipt_number')->unique())->toHaveCount(4)
        ->and($request->expenses->sum('amount_cents'))->toBe(135000)
        ->and($request->expenses->where('result', ExpenseResult::Approved)->sum('amount_cents'))->toBe(65000)
        ->and($request->expenses->where('result', ExpenseResult::Rejected)->sum('amount_cents'))->toBe(70000);
});

test('seeder cobre solicitação processada com os três motivos de reprovação', function () {
    $request = ReimbursementRequest::query()
        ->where('protocol', 'REQ-2026-0002')
        ->with('expenses')
        ->firstOrFail();

    $reasons = $request->expenses
        ->flatMap(fn (Expense $expense) => $expense->rejection_reasons?->map(fn (RejectionReason $reason) => $reason->value)->all() ?? [])
        ->unique()
        ->sort()
        ->values()
        ->all();

    $expectedReasons = collect(RejectionReason::cases())->map->value->sort()->values()->all();

    expect($request->status)->toBe(RequestStatus::Processed)
        ->and($request->total_requested_cents)->toBe(80000)
        ->and($request->total_approved_cents)->toBe(0)
        ->and($request->total_rejected_cents)->toBe(80000)
        ->and($request->approved_count)->toBe(0)
        ->and($request->rejected_count)->toBe(4)
        ->and($request->expenses)->toHaveCount(4)
        ->and($reasons)->toBe($expectedReasons);

    foreach ($request->expenses as $expense) {
        expect($expense->result)->toBe(ExpenseResult::Rejected)
            ->and($expense->rejection_reasons)->not->toBeEmpty();
    }

    $duplicateReceipts = $request->expenses->where('receipt_number', 'REC-0002-DUP');

    expect($duplicateReceipts)->toHaveCount(2)
        ->and($duplicateReceipts->every(fn (Expense $expense) => $expense->rejection_reasons->contains(RejectionReason::DuplicateReceipt)))->toBeTrue();

    $futureExpense = $request->expenses->first(fn (Expense $expense) => $expense->rejection_reasons->contains(RejectionReason::DateAfterProcessing));

    expect($futureExpense)->not->toBeNull()
        ->and($futureExpense->spent_on->toDateString())->toBe('2026-12-03')
        ->and($request->processed_at->toDateString())->toBe('2026-12-02');
});

test('seeder cobre solicitação com falha e três tentativas registradas', function () {
    $request = ReimbursementRequest::query()
        ->where('protocol', 'REQ-2026-0003')
        ->with(['expenses', 'processingAttempts'])
        ->firstOrFail();

    expect($request->status)->toBe(RequestStatus::Failed)
        ->and($request->processed_at)->toBeNull()
        ->and($request->submitted_at)->not->toBeNull()
        ->and($request->total_requested_cents)->toBe(25000)
        ->and($request->total_approved_cents)->toBe(0)
        ->and($request->total_rejected_cents)->toBe(0)
        ->and($request->expenses)->toHaveCount(2)
        ->and($request->processingAttempts)->toHaveCount(3)
        ->and($request->processingAttempts->pluck('attempt')->sort()->values()->all())->toBe([1, 2, 3]);

    foreach ($request->processingAttempts as $attempt) {
        expect($attempt->status)->toBe(AttemptStatus::Failed)
            ->and($attempt->started_at)->not->toBeNull()
            ->and($attempt->finished_at)->not->toBeNull()
            ->and($attempt->error)->not->toBeEmpty();
    }

    foreach ($request->expenses as $expense) {
        expect($expense->result)->toBeNull()
            ->and($expense->rejection_reasons)->toBeNull();
    }
});

test('segundo usuário possui dados isolados das solicitações do usuário demo', function () {
    $demo = User::query()->where('email', 'demo@example.com')->firstOrFail();
    $other = User::query()->where('email', 'outro@example.com')->firstOrFail();

    $demoRequestIds = $demo->reimbursementRequests()->pluck('uuid')->all();
    $otherRequestIds = $other->reimbursementRequests()->pluck('uuid')->all();

    expect($demo->reimbursementRequests()->count())->toBe(5)
        ->and($other->reimbursementRequests()->count())->toBe(2)
        ->and(array_intersect($demoRequestIds, $otherRequestIds))->toBe([])
        ->and($other->reimbursementRequests()->where('protocol', 'REQ-2026-0004')->exists())->toBeTrue()
        ->and($demo->reimbursementRequests()->where('protocol', 'REQ-2026-0004')->exists())->toBeFalse()
        ->and($other->reimbursementRequests()->where('status', RequestStatus::Processed)->first()->total_approved)->toBe('80,00');
});

test('executar o seeder novamente é idempotente', function () {
    $snapshot = [
        'users' => User::query()->orderBy('uuid')->pluck('uuid')->all(),
        'requests' => ReimbursementRequest::query()->orderBy('uuid')->pluck('uuid')->all(),
        'expenses' => Expense::query()->orderBy('uuid')->pluck('uuid')->all(),
        'attempts' => ProcessingAttempt::query()->orderBy('uuid')->pluck('uuid')->all(),
    ];

    $this->seed(DatabaseSeeder::class);

    expect(User::query()->orderBy('uuid')->pluck('uuid')->all())->toBe($snapshot['users'])
        ->and(ReimbursementRequest::query()->orderBy('uuid')->pluck('uuid')->all())->toBe($snapshot['requests'])
        ->and(Expense::query()->orderBy('uuid')->pluck('uuid')->all())->toBe($snapshot['expenses'])
        ->and(ProcessingAttempt::query()->orderBy('uuid')->pluck('uuid')->all())->toBe($snapshot['attempts'])
        ->and(User::count())->toBe(2)
        ->and(ReimbursementRequest::count())->toBe(7)
        ->and(Expense::count())->toBe(13)
        ->and(ProcessingAttempt::count())->toBe(6)
        ->and(ReimbursementRequest::query()->whereNotNull('protocol')->count())->toBe(4);

    $demo = User::query()->where('email', 'demo@example.com')->firstOrFail();

    expect(Hash::check('password', $demo->password))->toBeTrue();
});
