<?php

use App\Enums\AttemptStatus;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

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

test('seeder cobre rascunhos incompleto, completo e adicional com despesas', function () {
    $demo = User::query()->where('email', 'demo@example.com')->firstOrFail();
    $drafts = $demo->reimbursementRequests()->where('status', RequestStatus::Draft)->get();

    expect($drafts)->toHaveCount(3);

    $incomplete = $drafts->first(fn (ReimbursementRequest $request) => $request->expenses()->count() === 0);
    $complete = $drafts->firstWhere('justification', 'Viagem comercial para visita a cliente em Campinas.');
    $additional = $drafts->firstWhere('justification', 'Reserva de hotel para evento interno de dezembro.');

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

    expect($additional)->not->toBeNull()
        ->and($additional->protocol)->toBeNull()
        ->and($additional->expenses)->toHaveCount(1)
        ->and($additional->total_requested_cents)->toBe(35000)
        ->and($additional->submitted_at)->toBeNull();

    foreach ($drafts as $draft) {
        expect($draft->protocol)->toBeNull()
            ->and($draft->submitted_at)->toBeNull()
            ->and($draft->processed_at)->toBeNull()
            ->and($draft->processingAttempts)->toHaveCount(0);

        foreach ($draft->expenses as $expense) {
            expect($expense->result)->toBeNull()
                ->and($expense->rejection_reasons)->toBeNull()
                ->and($expense->amount_cents)->toBeGreaterThan(0);
        }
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

test('cada usuário demo tem ao menos três solicitações em cada situação', function () {
    $users = User::query()
        ->whereIn('email', [DemoUserSeeder::DEMO_EMAIL, DemoUserSeeder::OTHER_EMAIL])
        ->get();

    expect($users)->toHaveCount(2);

    foreach ($users as $user) {
        foreach (RequestStatus::cases() as $status) {
            expect($user->reimbursementRequests()->where('status', $status)->count())
                ->toBeGreaterThanOrEqual(3, "Usuário {$user->email} sem 3 solicitações em {$status->value}");
        }

        expect($user->reimbursementRequests()->count())->toBe(15);
    }
});

test('protocolos do seeder são únicos e sequenciais', function () {
    $protocols = ReimbursementRequest::query()
        ->whereNotNull('protocol')
        ->orderBy('protocol')
        ->pluck('protocol')
        ->all();

    $expected = collect(range(1, 24))
        ->map(fn (int $number): string => sprintf('REQ-2026-%04d', $number))
        ->all();

    expect($protocols)->toHaveCount(24)
        ->and(array_unique($protocols))->toHaveCount(24)
        ->and($protocols)->toBe($expected)
        ->and(ReimbursementRequest::query()->whereNull('protocol')->count())->toBe(6);
});

test('seeder mantém totais, contagens e estados coerentes em todos os cenários', function () {
    $requests = ReimbursementRequest::query()
        ->with(['expenses', 'processingAttempts'])
        ->get();

    expect($requests)->toHaveCount(30);

    foreach ($requests as $request) {
        $expenses = $request->expenses;
        $requested = (int) $expenses->sum('amount_cents');

        expect($request->total_requested_cents)->toBe($requested)
            ->and($request->total_approved_cents)->toBeGreaterThanOrEqual(0)
            ->and($request->total_rejected_cents)->toBeGreaterThanOrEqual(0)
            ->and($request->approved_count)->toBeGreaterThanOrEqual(0)
            ->and($request->rejected_count)->toBeGreaterThanOrEqual(0);

        if ($request->status === RequestStatus::Processed) {
            $approved = $expenses->where('result', ExpenseResult::Approved);
            $rejected = $expenses->where('result', ExpenseResult::Rejected);

            expect($request->total_approved_cents)->toBe((int) $approved->sum('amount_cents'))
                ->and($request->total_rejected_cents)->toBe((int) $rejected->sum('amount_cents'))
                ->and($request->total_approved_cents + $request->total_rejected_cents)->toBe($requested)
                ->and($request->approved_count)->toBe($approved->count())
                ->and($request->rejected_count)->toBe($rejected->count())
                ->and($request->submitted_at)->not->toBeNull()
                ->and($request->processed_at)->not->toBeNull()
                ->and($request->processed_at->greaterThanOrEqualTo($request->submitted_at))->toBeTrue()
                ->and($request->processingAttempts->where('status', AttemptStatus::Succeeded)->count())->toBe(1);

            foreach ($expenses as $expense) {
                expect($expense->result)->not->toBeNull();

                if ($expense->result === ExpenseResult::Rejected) {
                    expect($expense->rejection_reasons)->not->toBeEmpty();
                } else {
                    expect($expense->rejection_reasons)->toBeNull();
                }
            }

            continue;
        }

        expect($request->total_approved_cents)->toBe(0)
            ->and($request->total_rejected_cents)->toBe(0)
            ->and($request->approved_count)->toBe(0)
            ->and($request->rejected_count)->toBe(0);

        foreach ($expenses as $expense) {
            expect($expense->result)->toBeNull()
                ->and($expense->rejection_reasons)->toBeNull();
        }

        if ($request->status === RequestStatus::Draft) {
            expect($request->protocol)->toBeNull()
                ->and($request->submitted_at)->toBeNull()
                ->and($request->processed_at)->toBeNull()
                ->and($request->processingAttempts)->toHaveCount(0);

            continue;
        }

        expect($request->protocol)->not->toBeNull()
            ->and($request->submitted_at)->not->toBeNull()
            ->and($request->processed_at)->toBeNull();

        if ($request->status === RequestStatus::Pending) {
            expect($request->processingAttempts)->toHaveCount(0);
        }

        if ($request->status === RequestStatus::Processing) {
            expect($request->processingAttempts)->toHaveCount(1)
                ->and($request->processingAttempts->first()->attempt)->toBe(1)
                ->and($request->processingAttempts->first()->status)->toBe(AttemptStatus::Running)
                ->and($request->processingAttempts->first()->started_at)->not->toBeNull()
                ->and($request->processingAttempts->first()->finished_at)->toBeNull()
                ->and($request->processingAttempts->first()->error)->toBeNull();
        }

        if ($request->status === RequestStatus::Failed) {
            expect($request->processingAttempts)->toHaveCount(3)
                ->and($request->processingAttempts->pluck('attempt')->sort()->values()->all())->toBe([1, 2, 3]);

            foreach ($request->processingAttempts as $attempt) {
                expect($attempt->status)->toBe(AttemptStatus::Failed)
                    ->and($attempt->started_at)->not->toBeNull()
                    ->and($attempt->finished_at)->not->toBeNull()
                    ->and($attempt->error)->not->toBeEmpty();
            }
        }
    }
});

test('seeder distribui datas entre novembro e dezembro de 2026 com coerência temporal', function () {
    $requests = ReimbursementRequest::query()->with('user')->get();
    $start = CarbonImmutable::parse('2026-11-01 00:00:00');
    $end = CarbonImmutable::parse('2026-12-31 23:59:59');

    expect($requests->map(fn (ReimbursementRequest $request): string => $request->created_at->format('Y-m'))->unique()->sort()->values()->all())
        ->toBe(['2026-11', '2026-12'])
        ->and($requests->map(fn (ReimbursementRequest $request): string => $request->created_at->toDateString())->unique()->count())
        ->toBeGreaterThanOrEqual(20);

    foreach ($requests as $request) {
        expect($request->created_at->between($start, $end))->toBeTrue()
            ->and($request->updated_at->greaterThanOrEqualTo($request->created_at))->toBeTrue();

        if ($request->submitted_at !== null) {
            expect($request->submitted_at->greaterThanOrEqualTo($request->created_at))->toBeTrue();
        }

        if ($request->processed_at !== null) {
            expect($request->processed_at->greaterThanOrEqualTo($request->submitted_at))->toBeTrue();
        }
    }

    foreach ([DemoUserSeeder::DEMO_EMAIL, DemoUserSeeder::OTHER_EMAIL] as $email) {
        $user = User::query()->where('email', $email)->firstOrFail();

        foreach (RequestStatus::cases() as $status) {
            $months = $user->reimbursementRequests()
                ->where('status', $status)
                ->get()
                ->map(fn (ReimbursementRequest $request): string => $request->created_at->format('Y-m'))
                ->unique()
                ->sort()
                ->values()
                ->all();

            expect($months)->toBe(['2026-11', '2026-12'], "Usuário {$email} sem novembro/dezembro em {$status->value}");
        }
    }
});

test('segundo usuário possui dados isolados das solicitações do usuário demo', function () {
    $demo = User::query()->where('email', 'demo@example.com')->firstOrFail();
    $other = User::query()->where('email', 'outro@example.com')->firstOrFail();

    $demoRequestIds = $demo->reimbursementRequests()->pluck('uuid')->all();
    $otherRequestIds = $other->reimbursementRequests()->pluck('uuid')->all();

    expect($demo->reimbursementRequests()->count())->toBe(15)
        ->and($other->reimbursementRequests()->count())->toBe(15)
        ->and(array_intersect($demoRequestIds, $otherRequestIds))->toBe([])
        ->and($other->reimbursementRequests()->where('protocol', 'REQ-2026-0004')->exists())->toBeTrue()
        ->and($demo->reimbursementRequests()->where('protocol', 'REQ-2026-0004')->exists())->toBeFalse()
        ->and($other->reimbursementRequests()->where('protocol', 'REQ-2026-0004')->first()->total_approved)->toBe('80,00')
        ->and($demo->reimbursementRequests()->where('protocol', 'REQ-2026-0014')->exists())->toBeFalse()
        ->and($other->reimbursementRequests()->where('protocol', 'REQ-2026-0014')->exists())->toBeTrue();
});

test('listagem com seed permite filtrar por situação e período', function () {
    $demo = User::query()->where('email', DemoUserSeeder::DEMO_EMAIL)->firstOrFail();

    $this->actingAs($demo);

    $expectedProtocols = [
        'pending' => ['REQ-2026-0007', 'REQ-2026-0006', 'REQ-2026-0005'],
        'processing' => ['REQ-2026-0010', 'REQ-2026-0009', 'REQ-2026-0008'],
        'processed' => ['REQ-2026-0002', 'REQ-2026-0001', 'REQ-2026-0011'],
        'failed' => ['REQ-2026-0013', 'REQ-2026-0003', 'REQ-2026-0012'],
    ];

    foreach (RequestStatus::cases() as $status) {
        $response = $this->get(route('reimbursement-requests.index', ['status' => $status->value]));

        $response->assertOk()->assertInertia(function (Assert $page) use ($status, $expectedProtocols) {
            $page->component('reimbursement-requests/index')
                ->has('requests.data', 3)
                ->where('requests.total', 3)
                ->where('filters.status', $status->value)
                ->where('requests.data', fn ($data) => collect($data)->every(
                    fn (array $item): bool => $item['status'] === $status->value,
                ));

            if (isset($expectedProtocols[$status->value])) {
                foreach ($expectedProtocols[$status->value] as $index => $protocol) {
                    $page->where("requests.data.{$index}.protocol", $protocol);
                }
            } else {
                foreach ([0, 1, 2] as $index) {
                    $page->where("requests.data.{$index}.protocol", null);
                }
            }
        });
    }

    $this->get(route('reimbursement-requests.index', [
        'from' => '2026-11-01',
        'to' => '2026-11-30',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 8)
        ->where('requests.total', 8)
        ->where('filters.from', '2026-11-01')
        ->where('filters.to', '2026-11-30')
        ->where('requests.data.0.protocol', 'REQ-2026-0003')
        ->where('requests.data', fn ($data) => collect($data)->every(
            fn (array $item): bool => str_starts_with($item['created_at'], '2026-11'),
        ))
    );

    $this->get(route('reimbursement-requests.index', [
        'from' => '2026-12-01',
        'to' => '2026-12-31',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 7)
        ->where('requests.total', 7)
        ->where('requests.data.0.protocol', 'REQ-2026-0013')
        ->where('requests.data', fn ($data) => collect($data)->every(
            fn (array $item): bool => str_starts_with($item['created_at'], '2026-12'),
        ))
    );

    $this->get(route('reimbursement-requests.index', [
        'status' => 'processed',
        'from' => '2026-12-01',
        'to' => '2026-12-31',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 1)
        ->where('requests.total', 1)
        ->where('requests.data.0.protocol', 'REQ-2026-0002')
        ->where('filters.status', 'processed')
        ->where('filters.from', '2026-12-01')
        ->where('filters.to', '2026-12-31')
    );

    $this->get(route('reimbursement-requests.index', [
        'status' => 'pending',
        'from' => '2026-11-01',
        'to' => '2026-11-30',
    ]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('requests.data', 1)
        ->where('requests.total', 1)
        ->where('requests.data.0.protocol', 'REQ-2026-0005')
    );

    $other = User::query()->where('email', DemoUserSeeder::OTHER_EMAIL)->firstOrFail();

    $this->actingAs($other)
        ->get(route('reimbursement-requests.index', ['status' => 'pending']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 3)
            ->where('requests.total', 3)
            ->where('requests.data.0.protocol', 'REQ-2026-0016')
            ->where('requests.data.1.protocol', 'REQ-2026-0015')
            ->where('requests.data.2.protocol', 'REQ-2026-0014')
            ->where('requests.data', fn ($data) => collect($data)->every(
                fn (array $item): bool => $item['status'] === 'pending' && str_starts_with((string) $item['protocol'], 'REQ-2026-001'),
            ))
        );
});

test('executar o seeder novamente é idempotente', function () {
    $snapshot = [
        'users' => User::query()->orderBy('uuid')->pluck('uuid')->all(),
        'requests' => ReimbursementRequest::query()->orderBy('uuid')->pluck('uuid')->all(),
        'expenses' => Expense::query()->orderBy('uuid')->pluck('uuid')->all(),
        'attempts' => ProcessingAttempt::query()->orderBy('uuid')->pluck('uuid')->all(),
        'counts' => [
            'users' => User::count(),
            'requests' => ReimbursementRequest::count(),
            'expenses' => Expense::count(),
            'attempts' => ProcessingAttempt::count(),
            'protocols' => ReimbursementRequest::query()->whereNotNull('protocol')->count(),
            'by_status' => ReimbursementRequest::query()
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->orderBy('status')
                ->pluck('total', 'status')
                ->all(),
        ],
    ];

    $this->seed(DatabaseSeeder::class);

    $counts = [
        'users' => User::count(),
        'requests' => ReimbursementRequest::count(),
        'expenses' => Expense::count(),
        'attempts' => ProcessingAttempt::count(),
        'protocols' => ReimbursementRequest::query()->whereNotNull('protocol')->count(),
        'by_status' => ReimbursementRequest::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->orderBy('status')
            ->pluck('total', 'status')
            ->all(),
    ];

    expect(User::query()->orderBy('uuid')->pluck('uuid')->all())->toBe($snapshot['users'])
        ->and(ReimbursementRequest::query()->orderBy('uuid')->pluck('uuid')->all())->toBe($snapshot['requests'])
        ->and(Expense::query()->orderBy('uuid')->pluck('uuid')->all())->toBe($snapshot['expenses'])
        ->and(ProcessingAttempt::query()->orderBy('uuid')->pluck('uuid')->all())->toBe($snapshot['attempts'])
        ->and($counts)->toBe($snapshot['counts'])
        ->and($counts['users'])->toBe(2)
        ->and($counts['requests'])->toBe(30)
        ->and($counts['expenses'])->toBe(53)
        ->and($counts['attempts'])->toBe(30)
        ->and($counts['protocols'])->toBe(24);

    $demo = User::query()->where('email', 'demo@example.com')->firstOrFail();

    expect(Hash::check('password', $demo->password))->toBeTrue();
});
