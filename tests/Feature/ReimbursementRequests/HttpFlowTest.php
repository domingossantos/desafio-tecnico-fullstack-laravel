<?php

use App\Enums\AttemptStatus;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Console\WorkCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['queue.default' => 'database']);
    WorkCommand::flushState();
});

function hfrIdentification(array $overrides = []): array
{
    return array_merge([
        'requester_name' => 'Maria Souza',
        'cpf' => '529.982.247-25',
        'email' => 'maria@example.com',
        'department' => 'Financeiro',
        'justification' => 'Viagem a trabalho para reunião comercial.',
    ], $overrides);
}

function hfrExpense(string $amount = '150,00', string $receipt = 'REC-001', array $overrides = []): array
{
    return array_merge([
        'category' => 'food',
        'description' => 'Almoço de negócios',
        'spent_on' => '2026-12-10',
        'amount' => $amount,
        'receipt_number' => $receipt,
        'notes' => 'Observação',
    ], $overrides);
}

function hfrPayload(array $expenses = [], array $identificationOverrides = []): array
{
    return array_merge(hfrIdentification($identificationOverrides), [
        'expenses' => $expenses,
    ]);
}

function hfrCreateDraft(User $owner, array $attributes = [], array $expenses = []): ReimbursementRequest
{
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create($attributes);

    foreach ($expenses as $expense) {
        $draft->expenses()->create($expense);
    }

    if ($expenses !== []) {
        $draft->forceFill([
            'total_requested_cents' => (int) $draft->expenses()->sum('amount_cents'),
        ])->save();
    }

    return $draft->refresh();
}

function hfrWorkOnce(): void
{
    Artisan::call('queue:work', [
        'connection' => 'database',
        '--once' => true,
        '--sleep' => 0,
    ]);
}

test('convidados são redirecionados para login em todas as rotas de solicitações', function () {
    $request = ReimbursementRequest::factory()->create();

    $this->get(route('reimbursement-requests.index'))->assertRedirect(route('login'));
    $this->get(route('reimbursement-requests.create'))->assertRedirect(route('login'));
    $this->post(route('reimbursement-requests.store'), hfrPayload())->assertRedirect(route('login'));
    $this->get(route('reimbursement-requests.edit', $request->uuid))->assertRedirect(route('login'));
    $this->put(route('reimbursement-requests.update', $request->uuid), hfrPayload())->assertRedirect(route('login'));
    $this->post(route('reimbursement-requests.submit', $request->uuid), hfrPayload([hfrExpense()]))->assertRedirect(route('login'));
    $this->get(route('reimbursement-requests.show', $request->uuid))->assertRedirect(route('login'));
    $this->post(route('reimbursement-requests.retry', $request->uuid))->assertRedirect(route('login'));
});

test('usuários autenticados acessam índice e criação com componente Inertia correto', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('reimbursement-requests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('reimbursement-requests/index'));

    $this->actingAs($user)
        ->get(route('reimbursement-requests.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('reimbursement-requests/form'));
});

test('listagem traz apenas solicitações do usuário autenticado com props seguras e ordenação', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $older = ReimbursementRequest::factory()->forUser($owner)->processed()->create([
        'protocol' => 'REQ-2026-OLD001',
        'total_requested_cents' => 123456,
        'created_at' => now()->subDays(2),
        'processed_at' => now()->subDays(2)->addMinutes(5),
    ]);
    $older->expenses()->create([
        'category' => 'food',
        'description' => 'Despesa A',
        'spent_on' => '2026-12-01',
        'amount' => '150,00',
        'receipt_number' => 'REC-1',
        'notes' => null,
    ]);

    $newer = ReimbursementRequest::factory()->forUser($owner)->pending()->create([
        'protocol' => 'REQ-2026-NEW001',
        'total_requested_cents' => 50000,
        'created_at' => now()->subDay(),
        'processed_at' => null,
    ]);

    ReimbursementRequest::factory()->forUser($other)->processed()->create([
        'protocol' => 'REQ-2026-OTHER1',
        'created_at' => now(),
    ]);

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursement-requests/index')
            ->has('requests.data', 2)
            ->where('requests.data.0.uuid', $newer->uuid)
            ->where('requests.data.0.protocol', 'REQ-2026-NEW001')
            ->where('requests.data.0.status', 'pending')
            ->where('requests.data.0.status_label', 'Aguardando processamento')
            ->where('requests.data.0.total_requested_cents', 50000)
            ->where('requests.data.0.expenses_count', 0)
            ->where('requests.data.0.processed_at', null)
            ->has('requests.data.0.created_at')
            ->where('requests.data.1.uuid', $older->uuid)
            ->where('requests.data.1.total_requested_cents', 123456)
            ->where('requests.data.1.expenses_count', 1)
            ->where('requests.data.1.status', 'processed')
            ->where('requests.data.1.status_label', 'Processada')
            ->has('requests.data.1.processed_at')
            ->missing('requests.data.0.id')
            ->missing('requests.data.0.cpf')
            ->missing('requests.data.0.requester_name')
            ->missing('requests.data.0.email')
            ->where('filters.status', null)
            ->where('filters.from', null)
            ->where('filters.to', null)
            ->has('statusOptions', 5)
            ->where('statusOptions.0.value', 'draft')
            ->where('statusOptions.0.label', 'Rascunho')
            ->where('statusOptions.4.value', 'failed')
            ->where('statusOptions.4.label', 'Falha')
            ->where('requests.total', 2)
            ->where('requests.per_page', 10)
        );

    expect($newer->uuid)->not->toBe($older->uuid);
});

test('listagem desempata created_at igual pela ordem de criação (id interno)', function () {
    $owner = User::factory()->create();
    $sameMoment = now()->setDate(2026, 12, 15)->setTime(10, 0);

    $first = ReimbursementRequest::factory()->forUser($owner)->draft()->create([
        'created_at' => $sameMoment,
    ]);
    $second = ReimbursementRequest::factory()->forUser($owner)->draft()->create([
        'created_at' => $sameMoment,
    ]);

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 2)
            ->where('requests.data.0.uuid', $second->uuid)
            ->where('requests.data.1.uuid', $first->uuid)
        );
});

test('listagem filtra por situação, período e combinação de filtros sobre created_at', function () {
    $owner = User::factory()->create();
    $base = now()->startOfDay();

    $decemberProcessed = ReimbursementRequest::factory()->forUser($owner)->processed()->create([
        'created_at' => $base->copy()->setDate(2026, 12, 10)->setTime(10, 0),
    ]);
    $decemberFailed = ReimbursementRequest::factory()->forUser($owner)->failed()->create([
        'created_at' => $base->copy()->setDate(2026, 12, 20)->setTime(10, 0),
    ]);
    $novemberProcessed = ReimbursementRequest::factory()->forUser($owner)->processed()->create([
        'created_at' => $base->copy()->setDate(2026, 11, 30)->setTime(23, 59),
    ]);
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create([
        'created_at' => $base->copy()->setDate(2026, 12, 15)->setTime(12, 0),
    ]);

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.index', ['status' => 'processed']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 2)
            ->where('requests.data.0.uuid', $decemberProcessed->uuid)
            ->where('requests.data.1.uuid', $novemberProcessed->uuid)
            ->where('filters.status', 'processed')
        );

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.index', [
            'status' => 'processed',
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 1)
            ->where('requests.data.0.uuid', $decemberProcessed->uuid)
            ->where('filters.status', 'processed')
            ->where('filters.from', '2026-12-01')
            ->where('filters.to', '2026-12-31')
        );

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.index', [
            'from' => '2026-12-01',
            'to' => '2026-12-31',
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 3)
            ->where('requests.data.0.uuid', $decemberFailed->uuid)
            ->where('requests.data.1.uuid', $draft->uuid)
            ->where('requests.data.2.uuid', $decemberProcessed->uuid)
        );

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.index', ['status' => 'pending']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 0)
            ->where('requests.total', 0)
        );
});

test('listagem pagina de 10 em 10 e preserva filtros na query string', function () {
    $owner = User::factory()->create();

    foreach (range(1, 12) as $index) {
        ReimbursementRequest::factory()->forUser($owner)->processed()->create([
            'created_at' => now()->subMinutes($index),
        ]);
    }

    $first = $this->actingAs($owner)
        ->get(route('reimbursement-requests.index', ['status' => 'processed']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 10)
            ->where('requests.current_page', 1)
            ->where('requests.last_page', 2)
            ->where('requests.total', 12)
            ->where('requests.from', 1)
            ->where('requests.to', 10)
        );

    $props = $first->viewData('page')['props'];

    expect($props['requests']['next_page_url'])->toContain('status=processed')
        ->and($props['requests']['next_page_url'])->toContain('page=2');

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.index', [
            'status' => 'processed',
            'page' => 2,
        ]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 2)
            ->where('requests.current_page', 2)
            ->where('requests.from', 11)
            ->where('requests.to', 12)
            ->where('filters.status', 'processed')
        );
});

test('listagem rejeita filtros inválidos com mensagem pt-BR', function () {
    $owner = User::factory()->create();

    $this->actingAs($owner)
        ->from(route('reimbursement-requests.index'))
        ->get(route('reimbursement-requests.index', [
            'status' => 'inexistente',
            'from' => '31/12/2026',
        ]))
        ->assertRedirect(route('reimbursement-requests.index'))
        ->assertSessionHasErrors([
            'status',
            'from' => 'O campo from deve corresponder ao formato Y-m-d.',
        ]);
});

test('create renderiza wizard com defaults do usuário, opções e sem id numérico', function () {
    $user = User::factory()->create([
        'name' => 'Maria Fernanda',
        'email' => 'maria@example.com',
    ]);

    $this->actingAs($user)
        ->get(route('reimbursement-requests.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursement-requests/form')
            ->where('mode', 'create')
            ->where('request', null)
            ->where('defaults.requester_name', 'Maria Fernanda')
            ->where('defaults.email', 'maria@example.com')
            ->missing('statusOptions')
            ->has('categoryOptions', 6)
            ->where('categoryOptions.0.value', 'food')
            ->where('categoryOptions.0.label', 'Alimentação')
            ->where('amountLimitLabel', 'R$ 500,00')
            ->where('step', 1)
            ->missing('defaults.id')
        );
});

test('create e edit restauram a etapa do wizard pela query string com fallback para a primeira', function () {
    $owner = User::factory()->create();
    $draft = hfrCreateDraft($owner);

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.create', ['step' => 3]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursement-requests/form')
            ->where('step', 3)
        );

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.edit', ['reimbursementRequest' => $draft->uuid, 'step' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursement-requests/form')
            ->where('mode', 'edit')
            ->where('step', 2)
        );

    foreach (['0', '4', 'abc', '2abc'] as $invalidStep) {
        $this->actingAs($owner)
            ->get(route('reimbursement-requests.edit', ['reimbursementRequest' => $draft->uuid, 'step' => $invalidStep]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('step', 1));
    }
});

test('store e update preservam a etapa atual no redirect de retorno ao rascunho', function () {
    $owner = User::factory()->create();

    $store = $this->actingAs($owner)->post(route('reimbursement-requests.store'), [
        ...hfrPayload(),
        'step' => 2,
    ]);

    $draft = $owner->reimbursementRequests()->firstOrFail();

    $store->assertRedirect(route('reimbursement-requests.edit', [
        'reimbursementRequest' => $draft->uuid,
        'step' => 2,
    ]));

    $update = $this->actingAs($owner)->put(route('reimbursement-requests.update', $draft->uuid), [
        ...hfrPayload([hfrExpense()]),
        'step' => 3,
    ]);

    $update->assertRedirect(route('reimbursement-requests.edit', [
        'reimbursementRequest' => $draft->uuid,
        'step' => 3,
    ]));

    $withoutStep = $this->actingAs($owner)->put(route('reimbursement-requests.update', $draft->uuid), hfrPayload([hfrExpense()]));

    $withoutStep->assertRedirect(route('reimbursement-requests.edit', $draft->uuid));
});

test('store rejeita etapa inválida com mensagem pt-BR e não cria rascunho', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('reimbursement-requests.create'))
        ->post(route('reimbursement-requests.store'), [
            ...hfrPayload(),
            'step' => 4,
        ])
        ->assertRedirect(route('reimbursement-requests.create'))
        ->assertSessionHasErrors(['step' => 'O campo etapa deve estar entre 1 e 3.']);

    expect(ReimbursementRequest::query()->count())->toBe(0);
});

test('edit renderiza rascunho com despesas, valores BR e enums', function () {
    $owner = User::factory()->create();

    $draft = hfrCreateDraft($owner, [
        'requester_name' => 'Maria Souza',
        'cpf' => '52998224725',
        'email' => 'maria@example.com',
        'department' => 'Comercial',
        'justification' => 'Viagem comercial.',
    ], [
        [
            'category' => 'food',
            'description' => 'Almoço',
            'spent_on' => '2026-12-05',
            'amount' => '150,00',
            'receipt_number' => 'REC-001',
            'notes' => 'Nota fiscal',
        ],
        [
            'category' => 'transport',
            'description' => 'Táxi',
            'spent_on' => '2026-12-06',
            'amount' => '50,50',
            'receipt_number' => 'REC-002',
            'notes' => null,
        ],
    ]);

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.edit', $draft->uuid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursement-requests/form')
            ->where('mode', 'edit')
            ->where('request.uuid', $draft->uuid)
            ->where('request.status', 'draft')
            ->where('request.status_label', 'Rascunho')
            ->where('request.requester_name', 'Maria Souza')
            ->where('request.cpf', '52998224725')
            ->where('request.total_requested_cents', 20050)
            ->has('request.expenses', 2)
            ->where('request.expenses.0.category', 'food')
            ->where('request.expenses.0.category_label', 'Alimentação')
            ->where('request.expenses.0.description', 'Almoço')
            ->where('request.expenses.0.spent_on', '2026-12-05')
            ->where('request.expenses.0.amount', '150,00')
            ->where('request.expenses.0.amount_cents', 15000)
            ->where('request.expenses.0.receipt_number', 'REC-001')
            ->where('request.expenses.0.notes', 'Nota fiscal')
            ->where('request.expenses.1.amount', '50,50')
            ->where('request.expenses.1.amount_cents', 5050)
            ->missing('request.id')
            ->missing('request.user_id')
            ->missing('request.expenses.0.id')
            ->has('categoryOptions', 6)
            ->where('amountLimitLabel', 'R$ 500,00')
            ->where('step', 1)
        );
});

test('store cria rascunho via Action, normaliza CPF e redireciona para edição com flash', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('reimbursement-requests.store'), hfrPayload([
        hfrExpense('150,00', 'REC-001'),
        hfrExpense('250,00', 'REC-002', ['category' => 'transport', 'description' => 'Transporte']),
    ], ['cpf' => '529.982.247-25']));

    $draft = $user->reimbursementRequests()->firstOrFail();

    $response->assertRedirect(route('reimbursement-requests.edit', $draft->uuid))
        ->assertSessionHas('status', 'Rascunho salvo com sucesso.');

    expect($draft->status)->toBe(RequestStatus::Draft)
        ->and($draft->cpf)->toBe('52998224725')
        ->and($draft->total_requested_cents)->toBe(40000)
        ->and($draft->protocol)->toBeNull()
        ->and($draft->expenses)->toHaveCount(2);
});

test('store permite salvar rascunho sem despesas', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post(route('reimbursement-requests.store'), hfrPayload([], [
        'cpf' => '529.982.247-25',
    ]));

    $draft = $user->reimbursementRequests()->firstOrFail();

    $response->assertRedirect(route('reimbursement-requests.edit', $draft->uuid));
    expect($draft->total_requested_cents)->toBe(0)
        ->and($draft->expenses)->toHaveCount(0);
});

test('store aceita etapa 2 sem despesas mas rejeita etapa 3 vazia sem criar rascunho', function () {
    $user = User::factory()->create();

    $stepTwo = $this->actingAs($user)->post(route('reimbursement-requests.store'), [
        ...hfrPayload([]),
        'step' => 2,
    ]);

    $draft = $user->reimbursementRequests()->firstOrFail();

    $stepTwo->assertRedirect(route('reimbursement-requests.edit', [
        'reimbursementRequest' => $draft->uuid,
        'step' => 2,
    ]));
    expect($draft->expenses)->toHaveCount(0);

    $before = ReimbursementRequest::query()->count();

    foreach ([
        'lista vazia' => [...hfrPayload([]), 'step' => 3],
        'despesas ausentes' => [...hfrIdentification(), 'step' => 3],
        'despesas nulas' => [...hfrIdentification(), 'expenses' => null, 'step' => 3],
    ] as $payload) {
        $this->actingAs($user)
            ->from(route('reimbursement-requests.create'))
            ->post(route('reimbursement-requests.store'), $payload)
            ->assertRedirect(route('reimbursement-requests.create'))
            ->assertSessionHasErrors([
                'expenses' => 'O campo despesas é obrigatório.',
            ]);
    }

    expect(ReimbursementRequest::query()->count())->toBe($before);
});

test('update rejeita etapa 3 sem despesas sem alterar o rascunho', function () {
    $owner = User::factory()->create();
    $draft = hfrCreateDraft($owner, [
        'requester_name' => 'Nome Original',
        'cpf' => '52998224725',
        'email' => 'original@example.com',
        'department' => 'Comercial',
        'justification' => 'Justificativa original.',
    ], [[
        'category' => 'food',
        'description' => 'Despesa original',
        'spent_on' => '2026-12-01',
        'amount' => '150,00',
        'receipt_number' => 'REC-ORIGINAL',
        'notes' => null,
    ]]);

    foreach ([
        'lista vazia' => hfrPayload([], ['step' => 3, 'requester_name' => 'Nome Alterado']),
        'despesas ausentes' => [...hfrIdentification(['requester_name' => 'Nome Alterado']), 'step' => 3],
    ] as $payload) {
        $this->actingAs($owner)
            ->from(route('reimbursement-requests.edit', $draft->uuid))
            ->put(route('reimbursement-requests.update', $draft->uuid), $payload)
            ->assertRedirect(route('reimbursement-requests.edit', $draft->uuid))
            ->assertSessionHasErrors([
                'expenses' => 'O campo despesas é obrigatório.',
            ]);
    }

    $fresh = $draft->fresh()->load('expenses');

    expect($fresh->requester_name)->toBe('Nome Original')
        ->and($fresh->total_requested_cents)->toBe(15000)
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-ORIGINAL');
});

test('store valida dados no servidor com erros pt-BR e não cria rascunho', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->from(route('reimbursement-requests.create'))
        ->post(route('reimbursement-requests.store'), [
            'requester_name' => '',
            'cpf' => '111.111.111-11',
            'email' => 'invalido',
            'department' => '',
            'justification' => '',
            'expenses' => [[
                'category' => 'inexistente',
                'description' => '',
                'spent_on' => '10/12/2026',
                'amount' => '0,00',
                'receipt_number' => '',
            ]],
        ]);

    $response->assertRedirect(route('reimbursement-requests.create'))
        ->assertSessionHasErrors([
            'requester_name' => 'O campo nome do solicitante é obrigatório.',
            'cpf' => 'O campo CPF não é um CPF válido.',
            'email' => 'O campo e-mail deve ser um endereço de e-mail válido.',
            'department' => 'O campo departamento é obrigatório.',
            'justification' => 'O campo justificativa é obrigatório.',
            'expenses.0.category' => 'O valor selecionado para categoria é inválido.',
            'expenses.0.description' => 'O campo descrição é obrigatório.',
            'expenses.0.spent_on' => 'O campo data da despesa deve corresponder ao formato Y-m-d.',
            'expenses.0.amount' => 'O campo valor deve ser maior que zero.',
            'expenses.0.receipt_number' => 'O campo número do comprovante é obrigatório.',
        ]);

    expect(ReimbursementRequest::query()->count())->toBe(0);
});

test('update atualiza rascunho do dono, substitui despesas e redireciona com flash', function () {
    $owner = User::factory()->create();
    $draft = hfrCreateDraft($owner, [
        'requester_name' => 'Nome Antigo',
        'cpf' => '52998224725',
        'email' => 'antigo@example.com',
        'department' => 'Comercial',
        'justification' => 'Justificativa antiga.',
    ], [[
        'category' => 'food',
        'description' => 'Despesa antiga',
        'spent_on' => '2026-12-01',
        'amount' => '10,00',
        'receipt_number' => 'REC-OLD',
        'notes' => null,
    ]]);
    $oldExpenseUuid = $draft->expenses()->firstOrFail()->uuid;

    $response = $this->actingAs($owner)->put(route('reimbursement-requests.update', $draft->uuid), hfrPayload([
        hfrExpense('99,90', 'REC-NEW', ['category' => 'office_supplies', 'description' => 'Papelaria']),
    ], [
        'requester_name' => 'Nome Novo',
        'cpf' => '111.444.777-35',
        'department' => 'Operações',
    ]));

    $response->assertRedirect(route('reimbursement-requests.edit', $draft->uuid))
        ->assertSessionHas('status', 'Rascunho atualizado com sucesso.');

    $fresh = $draft->fresh()->load('expenses');

    expect($fresh->requester_name)->toBe('Nome Novo')
        ->and($fresh->cpf)->toBe('11144477735')
        ->and($fresh->department)->toBe('Operações')
        ->and($fresh->status)->toBe(RequestStatus::Draft)
        ->and($fresh->total_requested_cents)->toBe(9990)
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->uuid)->not->toBe($oldExpenseUuid)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-NEW');
});

test('edit e update são negados para não-dono sem alterar dados', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $draft = hfrCreateDraft($owner, [], [[
        'category' => 'food',
        'description' => 'Original',
        'spent_on' => '2026-12-01',
        'amount' => '150,00',
        'receipt_number' => 'REC-ORIGINAL',
        'notes' => null,
    ]]);

    $this->actingAs($other)
        ->get(route('reimbursement-requests.edit', $draft->uuid))
        ->assertForbidden();

    $this->actingAs($other)
        ->put(route('reimbursement-requests.update', $draft->uuid), hfrPayload([
            hfrExpense('10,00', 'REC-INVASOR'),
        ]))
        ->assertForbidden();

    $fresh = $draft->fresh()->load('expenses');

    expect($fresh->user_id)->toBe($owner->uuid)
        ->and($fresh->total_requested_cents)->toBe(15000)
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-ORIGINAL');
});

test('edit e update são negados para solicitação fora de rascunho sem alterar dados', function (string $state) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$state}()->create([
        'total_requested_cents' => 15000,
    ]);
    $protocol = $request->protocol;
    $status = $request->status;

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.edit', $request->uuid))
        ->assertForbidden();

    $this->actingAs($owner)
        ->put(route('reimbursement-requests.update', $request->uuid), hfrPayload([
            hfrExpense('10,00', 'REC-EDIT'),
        ]))
        ->assertForbidden();

    $fresh = $request->fresh();

    expect($fresh->status)->toBe($status)
        ->and($fresh->protocol)->toBe($protocol)
        ->and($fresh->total_requested_cents)->toBe(15000)
        ->and($fresh->expenses)->toHaveCount(0);
})->with([
    'aguardando' => 'pending',
    'processando' => 'processing',
    'processada' => 'processed',
    'falha' => 'failed',
]);

test('submit envia rascunho, despacha Job e redireciona para detalhes com flash', function () {
    Queue::fake();

    $owner = User::factory()->create();
    $draft = hfrCreateDraft($owner);

    $response = $this->actingAs($owner)->post(route('reimbursement-requests.submit', $draft->uuid), hfrPayload([
        hfrExpense('150,00', 'REC-A'),
        hfrExpense('250,00', 'REC-B', ['category' => 'transport', 'description' => 'Transporte']),
    ], ['cpf' => '529.982.247-25']));

    $fresh = $draft->fresh()->load('expenses');

    $response->assertRedirect(route('reimbursement-requests.show', $draft->uuid))
        ->assertSessionHas('status', 'Solicitação enviada para processamento.');

    expect($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->protocol)->toMatch('/^REQ-\d{8}-[A-Z0-9]{6}$/')
        ->and($fresh->cpf)->toBe('52998224725')
        ->and($fresh->submitted_at)->not->toBeNull()
        ->and($fresh->processed_at)->toBeNull()
        ->and($fresh->total_requested_cents)->toBe(40000)
        ->and($fresh->expenses)->toHaveCount(2);

    Queue::assertPushed(ProcessReimbursementRequest::class, fn (ProcessReimbursementRequest $job): bool => $job->requestUuid === $fresh->uuid);
    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('submit valida ausência de despesas e campos inválidos com erros pt-BR', function () {
    $owner = User::factory()->create();
    $draft = hfrCreateDraft($owner);

    $this->actingAs($owner)
        ->from(route('reimbursement-requests.edit', $draft->uuid))
        ->post(route('reimbursement-requests.submit', $draft->uuid), hfrPayload([]))
        ->assertRedirect(route('reimbursement-requests.edit', $draft->uuid))
        ->assertSessionHasErrors([
            'expenses' => 'O campo despesas é obrigatório.',
        ]);

    $this->actingAs($owner)
        ->from(route('reimbursement-requests.edit', $draft->uuid))
        ->post(route('reimbursement-requests.submit', $draft->uuid), hfrPayload([
            hfrExpense('invalido', 'REC-X'),
        ], ['cpf' => '123']))
        ->assertSessionHasErrors([
            'cpf' => 'O formato do campo CPF é inválido.',
            'expenses.0.amount' => 'O campo valor deve estar no formato 1.234,56.',
        ]);

    expect($draft->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($draft->fresh()->protocol)->toBeNull()
        ->and(DB::table('jobs')->count())->toBe(0);
});

test('submit aceita despesas acima de R$ 500, data futura e comprovante duplicado (RF04 só na análise)', function () {
    $owner = User::factory()->create();
    $draft = hfrCreateDraft($owner);

    $response = $this->actingAs($owner)->post(route('reimbursement-requests.submit', $draft->uuid), hfrPayload([
        hfrExpense('700,00', 'REC-LIMITE'),
        hfrExpense('100,00', 'REC-FUTURO', ['spent_on' => '2099-12-31']),
        hfrExpense('50,00', 'REC-DUP'),
        hfrExpense('50,00', 'REC-DUP'),
    ]));

    $fresh = $draft->fresh()->load('expenses');

    $response->assertRedirect(route('reimbursement-requests.show', $draft->uuid));

    expect($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->total_requested_cents)->toBe(90000)
        ->and($fresh->expenses)->toHaveCount(4)
        ->and($fresh->expenses->every(fn ($expense) => $expense->result === null && $expense->rejection_reasons === null))->toBeTrue()
        ->and(DB::table('jobs')->count())->toBe(1);
});

test('submit é negado para não-dono e para solicitação fora de rascunho sem despachar Job', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $draft = hfrCreateDraft($owner, [], [[
        'category' => 'food',
        'description' => 'Original',
        'spent_on' => '2026-12-01',
        'amount' => '150,00',
        'receipt_number' => 'REC-ORIGINAL',
        'notes' => null,
    ]]);

    $this->actingAs($other)
        ->post(route('reimbursement-requests.submit', $draft->uuid), hfrPayload([hfrExpense()]))
        ->assertForbidden();

    $processed = ReimbursementRequest::factory()->forUser($owner)->processed()->create();

    $this->actingAs($owner)
        ->post(route('reimbursement-requests.submit', $processed->uuid), hfrPayload([hfrExpense()]))
        ->assertForbidden();

    expect($draft->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($draft->fresh()->protocol)->toBeNull()
        ->and($processed->fresh()->status)->toBe(RequestStatus::Processed)
        ->and(DB::table('jobs')->count())->toBe(0);
});

test('submit repetido não despacha segundo Job', function () {
    $owner = User::factory()->create();
    $draft = hfrCreateDraft($owner);

    $this->actingAs($owner)
        ->post(route('reimbursement-requests.submit', $draft->uuid), hfrPayload([hfrExpense('150,00', 'REC-A')]))
        ->assertRedirect(route('reimbursement-requests.show', $draft->uuid));

    $this->actingAs($owner)
        ->post(route('reimbursement-requests.submit', $draft->uuid), hfrPayload([hfrExpense('999,00', 'REC-B')]))
        ->assertForbidden();

    $fresh = $draft->fresh()->load('expenses');

    expect($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-A')
        ->and(DB::table('jobs')->count())->toBe(1);
});

test('show exibe detalhes completos do dono com totais, resultados, motivos e tentativas', function () {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->processed()->create([
        'protocol' => 'REQ-2026-DETAIL',
        'requester_name' => 'Maria Souza',
        'cpf' => '52998224725',
        'email' => 'maria@example.com',
        'department' => 'Comercial',
        'justification' => 'Viagem comercial.',
        'total_requested_cents' => 135000,
        'total_approved_cents' => 65000,
        'total_rejected_cents' => 70000,
        'approved_count' => 3,
        'rejected_count' => 1,
    ]);

    $request->expenses()->create([
        'category' => 'food',
        'description' => 'Alimentação em viagem',
        'spent_on' => '2026-11-29',
        'amount' => '150,00',
        'receipt_number' => 'REC-0001-01',
        'notes' => null,
    ]);

    $rejected = $request->expenses()->create([
        'category' => 'lodging',
        'description' => 'Hospedagem em São Paulo',
        'spent_on' => '2026-11-30',
        'amount' => '700,00',
        'receipt_number' => 'REC-0001-03',
        'notes' => 'Diária única',
    ]);
    $rejected->forceFill([
        'result' => ExpenseResult::Rejected,
        'rejection_reasons' => [RejectionReason::AmountAboveLimit],
    ])->save();

    $request->expenses()->first()->forceFill(['result' => ExpenseResult::Approved])->save();

    $request->processingAttempts()->create([
        'attempt' => 2,
        'status' => AttemptStatus::Succeeded,
        'started_at' => now()->subMinutes(2),
        'finished_at' => now()->subMinute(),
        'error' => null,
    ]);
    $rawError = 'SQLSTATE[42P01]: relação "segredo" não existe em /var/www/html/app/Jobs/ProcessReimbursementRequest.php';

    $request->processingAttempts()->create([
        'attempt' => 1,
        'status' => AttemptStatus::Failed,
        'started_at' => now()->subMinutes(10),
        'finished_at' => now()->subMinutes(9),
        'error' => $rawError,
    ]);

    $response = $this->actingAs($owner)
        ->get(route('reimbursement-requests.show', $request->uuid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reimbursement-requests/show')
            ->where('request.uuid', $request->uuid)
            ->where('request.protocol', 'REQ-2026-DETAIL')
            ->where('request.status', 'processed')
            ->where('request.status_label', 'Processada')
            ->where('request.requester_name', 'Maria Souza')
            ->where('request.cpf', '52998224725')
            ->where('request.email', 'maria@example.com')
            ->where('request.department', 'Comercial')
            ->where('request.justification', 'Viagem comercial.')
            ->where('request.total_requested_cents', 135000)
            ->where('request.total_approved_cents', 65000)
            ->where('request.total_rejected_cents', 70000)
            ->where('request.approved_count', 3)
            ->where('request.rejected_count', 1)
            ->has('request.expenses', 2)
            ->where('request.expenses.0.category_label', 'Alimentação')
            ->where('request.expenses.0.amount', '150,00')
            ->where('request.expenses.0.amount_cents', 15000)
            ->where('request.expenses.0.result', 'approved')
            ->where('request.expenses.0.result_label', 'Aprovada')
            ->where('request.expenses.0.rejection_reasons', [])
            ->where('request.expenses.1.category_label', 'Hospedagem')
            ->where('request.expenses.1.amount', '700,00')
            ->where('request.expenses.1.amount_cents', 70000)
            ->where('request.expenses.1.result', 'rejected')
            ->where('request.expenses.1.result_label', 'Reprovada')
            ->where('request.expenses.1.rejection_reasons.0.value', 'amount_above_limit')
            ->where('request.expenses.1.rejection_reasons.0.label', 'Valor acima de R$ 500,00')
            ->has('request.processingAttempts', 2)
            ->where('request.processingAttempts.0.attempt', 1)
            ->where('request.processingAttempts.0.status', 'failed')
            ->where('request.processingAttempts.0.status_label', 'Falhou')
            ->where('request.processingAttempts.0.error', 'Falha técnica durante o processamento. Os detalhes foram registrados nos logs.')
            ->where('request.processingAttempts.1.attempt', 2)
            ->where('request.processingAttempts.1.status', 'succeeded')
            ->where('request.processingAttempts.1.status_label', 'Concluída')
            ->where('request.processingAttempts.1.error', null)
            ->where('request.can.update', false)
            ->where('request.can.submit', false)
            ->where('request.can.retry', false)
            ->missing('request.id')
            ->missing('request.user_id')
            ->missing('request.expenses.0.id')
            ->missing('request.processingAttempts.0.id')
        );

    expect($response->getContent())
        ->not->toContain('SQLSTATE[42P01]')
        ->not->toContain('/var/www/html/app/Jobs/ProcessReimbursementRequest.php')
        ->and($request->processingAttempts()->where('attempt', 1)->value('error'))->toBe($rawError);
});

test('show expõe permissões coerentes por status para o dono', function (string $state, bool $update, bool $submit, bool $retry) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$state}()->create();

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.show', $request->uuid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('request.can.update', $update)
            ->where('request.can.submit', $submit)
            ->where('request.can.retry', $retry)
        );
})->with([
    'rascunho' => ['draft', true, true, false],
    'aguardando' => ['pending', false, false, false],
    'processando' => ['processing', false, false, false],
    'processada' => ['processed', false, false, false],
    'falha' => ['failed', false, false, true],
]);

test('show bloqueia IDOR de outro usuário e retorna 404 para UUID inexistente', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->processed()->create([
        'protocol' => 'REQ-2026-PRIVATE',
        'total_requested_cents' => 123400,
    ]);

    $this->actingAs($other)
        ->get(route('reimbursement-requests.show', $request->uuid))
        ->assertForbidden();

    $this->actingAs($owner)
        ->get('/reimbursement-requests/00000000-0000-7000-8000-000000000000')
        ->assertNotFound();

    $this->actingAs($owner)
        ->get('/reimbursement-requests/nao-existe')
        ->assertNotFound();
});

test('rotas dinâmicas rejeitam UUID malformado com 404 sem erro de banco', function () {
    $owner = User::factory()->create();

    $this->actingAs($owner)
        ->get('/reimbursement-requests/nao-existe')
        ->assertNotFound();

    $this->actingAs($owner)
        ->get('/reimbursement-requests/nao-existe/edit')
        ->assertNotFound();

    $this->actingAs($owner)
        ->put('/reimbursement-requests/nao-existe', hfrPayload([hfrExpense()]))
        ->assertNotFound();

    $this->actingAs($owner)
        ->post('/reimbursement-requests/nao-existe/submit', hfrPayload([hfrExpense()]))
        ->assertNotFound();

    $this->actingAs($owner)
        ->post('/reimbursement-requests/nao-existe/retry')
        ->assertNotFound();
});

test('retry do dono em solicitação failed volta para pending, preserva tentativas e redireciona com flash', function () {
    Queue::fake();

    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->failed()->create([
        'total_requested_cents' => 15000,
        'processed_at' => now(),
    ]);
    $protocol = $request->protocol;

    foreach ([1, 2, 3] as $attemptNumber) {
        $request->processingAttempts()->create([
            'attempt' => $attemptNumber,
            'status' => AttemptStatus::Failed,
            'started_at' => now()->subMinutes(5),
            'finished_at' => now()->subMinutes(4),
            'error' => 'Erro técnico da tentativa '.$attemptNumber,
        ]);
    }

    $response = $this->actingAs($owner)->post(route('reimbursement-requests.retry', $request->uuid));

    $response->assertRedirect(route('reimbursement-requests.show', $request->uuid))
        ->assertSessionHas('status', 'Solicitação reenviada para processamento.');

    $fresh = $request->fresh()->load('processingAttempts');

    expect($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->protocol)->toBe($protocol)
        ->and($fresh->processed_at)->toBeNull()
        ->and($fresh->processingAttempts)->toHaveCount(3);

    Queue::assertPushed(ProcessReimbursementRequest::class, fn (ProcessReimbursementRequest $job): bool => $job->requestUuid === $fresh->uuid);
    Queue::assertPushed(ProcessReimbursementRequest::class, 1);
});

test('retry é negado para outro usuário e para status diferente de failed', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $failed = ReimbursementRequest::factory()->forUser($owner)->failed()->create();

    $this->actingAs($other)
        ->post(route('reimbursement-requests.retry', $failed->uuid))
        ->assertForbidden();

    expect($failed->fresh()->status)->toBe(RequestStatus::Failed)
        ->and(DB::table('jobs')->count())->toBe(0);

    foreach (['draft', 'pending', 'processing', 'processed'] as $state) {
        $request = ReimbursementRequest::factory()->forUser($owner)->{$state}()->create();
        $originalStatus = $request->status;

        $this->actingAs($owner)
            ->post(route('reimbursement-requests.retry', $request->uuid))
            ->assertForbidden();

        expect($request->fresh()->status)->toBe($originalStatus);
    }

    expect(DB::table('jobs')->count())->toBe(0);
});

test('retry repetido não despacha segundo Job', function () {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->failed()->create();

    $this->actingAs($owner)
        ->post(route('reimbursement-requests.retry', $request->uuid))
        ->assertRedirect(route('reimbursement-requests.show', $request->uuid));

    $this->actingAs($owner)
        ->post(route('reimbursement-requests.retry', $request->uuid))
        ->assertForbidden();

    expect($request->fresh()->status)->toBe(RequestStatus::Pending)
        ->and(DB::table('jobs')->count())->toBe(1);
});

test('fluxo HTTP real de submit, worker, falha e retry atualiza a tela de detalhes', function () {
    $owner = User::factory()->create();
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create();

    $this->actingAs($owner)
        ->post(route('reimbursement-requests.submit', $draft->uuid), hfrPayload([
            hfrExpense('700,00', 'REC-HTTP-1'),
            hfrExpense('150,00', 'REC-HTTP-2'),
        ]))
        ->assertRedirect(route('reimbursement-requests.show', $draft->uuid));

    expect($draft->fresh()->status)->toBe(RequestStatus::Pending)
        ->and(DB::table('jobs')->count())->toBe(1);

    hfrWorkOnce();

    $this->actingAs($owner)
        ->get(route('reimbursement-requests.show', $draft->uuid))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('request.status', 'processed')
            ->where('request.status_label', 'Processada')
            ->where('request.total_requested_cents', 85000)
            ->where('request.total_approved_cents', 15000)
            ->where('request.total_rejected_cents', 70000)
            ->where('request.approved_count', 1)
            ->where('request.rejected_count', 1)
            ->where('request.expenses.0.result', 'rejected')
            ->where('request.expenses.0.rejection_reasons.0.value', 'amount_above_limit')
            ->where('request.expenses.1.result', 'approved')
            ->where('request.processingAttempts.0.status', 'succeeded')
        );

    config([
        'reimbursement.simulate_failure' => true,
        'reimbursement.job_tries' => 1,
        'reimbursement.job_backoff' => [0],
    ]);

    $secondDraft = ReimbursementRequest::factory()->forUser($owner)->draft()->create();

    $this->actingAs($owner)
        ->post(route('reimbursement-requests.submit', $secondDraft->uuid), hfrPayload([
            hfrExpense('50,00', 'REC-HTTP-3'),
        ]))
        ->assertRedirect(route('reimbursement-requests.show', $secondDraft->uuid));

    hfrWorkOnce();

    $failed = $secondDraft->fresh()->load('processingAttempts');

    expect($failed->status)->toBe(RequestStatus::Failed)
        ->and($failed->processingAttempts)->toHaveCount(1)
        ->and($failed->processingAttempts->first()->status)->toBe(AttemptStatus::Failed)
        ->and(DB::table('failed_jobs')->count())->toBe(1);

    config(['reimbursement.simulate_failure' => false]);

    $this->actingAs($owner)
        ->post(route('reimbursement-requests.retry', $secondDraft->uuid))
        ->assertRedirect(route('reimbursement-requests.show', $secondDraft->uuid))
        ->assertSessionHas('status', 'Solicitação reenviada para processamento.');

    expect($secondDraft->fresh()->status)->toBe(RequestStatus::Pending)
        ->and(DB::table('jobs')->count())->toBe(1);

    hfrWorkOnce();

    $processed = $secondDraft->fresh()->load('processingAttempts');

    expect($processed->status)->toBe(RequestStatus::Processed)
        ->and($processed->total_approved_cents)->toBe(5000)
        ->and($processed->processingAttempts)->toHaveCount(2)
        ->and($processed->processingAttempts->sortBy('attempt')->pluck('status')->values()->all())
        ->toBe([AttemptStatus::Failed, AttemptStatus::Succeeded]);
});
