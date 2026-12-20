<?php

use App\Actions\ReimbursementRequests\SaveDraft;
use App\Enums\ExpenseCategory;
use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function sdIdentification(array $overrides = []): array
{
    return array_merge([
        'requester_name' => 'Maria Souza',
        'cpf' => '529.982.247-25',
        'email' => 'maria@example.com',
        'department' => 'Financeiro',
        'justification' => 'Viagem a trabalho para reunião comercial.',
    ], $overrides);
}

function sdExpense(string $amount, string $receipt, array $overrides = []): array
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

function sdPayload(array $expenses = [], array $identificationOverrides = []): array
{
    return array_merge(sdIdentification($identificationOverrides), [
        'expenses' => $expenses,
    ]);
}

test('SaveDraft cria rascunho com despesas, normaliza CPF e recalcula o total em centavos', function () {
    $user = User::factory()->create();

    $result = (new SaveDraft)->handle($user, null, sdPayload([
        sdExpense('150,00', 'REC-001', ['category' => 'food', 'description' => 'Alimentação']),
        sdExpense('250,00', 'REC-002', ['category' => 'transport', 'description' => 'Transporte', 'notes' => null]),
    ]));

    $fresh = $result->fresh()->load('expenses');

    expect($result->status)->toBe(RequestStatus::Draft)
        ->and($fresh->status)->toBe(RequestStatus::Draft)
        ->and($fresh->user_id)->toBe($user->uuid)
        ->and($fresh->cpf)->toBe('52998224725')
        ->and($fresh->requester_name)->toBe('Maria Souza')
        ->and($fresh->protocol)->toBeNull()
        ->and($fresh->submitted_at)->toBeNull()
        ->and($fresh->processed_at)->toBeNull()
        ->and($fresh->total_requested_cents)->toBe(40000)
        ->and($fresh->total_requested)->toBe('400,00')
        ->and($fresh->total_approved_cents)->toBe(0)
        ->and($fresh->total_rejected_cents)->toBe(0)
        ->and($fresh->approved_count)->toBe(0)
        ->and($fresh->rejected_count)->toBe(0)
        ->and($fresh->expenses)->toHaveCount(2)
        ->and($fresh->expenses->firstWhere('receipt_number', 'REC-001')->category)->toBe(ExpenseCategory::Food)
        ->and($fresh->expenses->firstWhere('receipt_number', 'REC-001')->amount_cents)->toBe(15000)
        ->and($fresh->expenses->firstWhere('receipt_number', 'REC-001')->amount)->toBe('150,00')
        ->and($fresh->expenses->firstWhere('receipt_number', 'REC-002')->amount_cents)->toBe(25000)
        ->and($fresh->expenses->firstWhere('receipt_number', 'REC-002')->notes)->toBeNull()
        ->and($fresh->expenses->firstWhere('receipt_number', 'REC-001')->result)->toBeNull()
        ->and($fresh->expenses->firstWhere('receipt_number', 'REC-001')->rejection_reasons)->toBeNull()
        ->and($fresh->toArray())->not->toHaveKey('id');
});

test('SaveDraft aceita rascunho sem despesas com total zero', function (array $extra) {
    $user = User::factory()->create();

    $result = (new SaveDraft)->handle($user, null, array_merge(sdIdentification(['cpf' => '52998224725']), $extra));
    $fresh = $result->fresh()->load('expenses');

    expect($fresh->status)->toBe(RequestStatus::Draft)
        ->and($fresh->cpf)->toBe('52998224725')
        ->and($fresh->expenses)->toHaveCount(0)
        ->and($fresh->total_requested_cents)->toBe(0)
        ->and($fresh->total_requested)->toBe('0,00');
})->with([
    'sem chave expenses' => [[]],
    'expenses vazio' => [['expenses' => []]],
    'expenses nulo' => [['expenses' => null]],
]);

test('SaveDraft atualiza rascunho do dono substituindo despesas e ignora campos sensíveis', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    $draft = (new SaveDraft)->handle($owner, null, sdPayload([
        sdExpense('150,00', 'REC-OLD-1'),
        sdExpense('250,00', 'REC-OLD-2'),
    ]));
    $oldExpenseUuids = $draft->expenses()->pluck('uuid')->all();

    $updated = (new SaveDraft)->handle($owner, $draft, sdPayload(
        [sdExpense('99,90', 'REC-NEW', ['category' => 'office_supplies', 'description' => 'Papelaria'])],
        [
            'requester_name' => 'Nome Atualizado',
            'cpf' => '111.444.777-35',
            'department' => 'Operações',
            'status' => 'processed',
            'protocol' => 'HACK-0001',
            'user_id' => $other->uuid,
            'total_requested_cents' => 999999,
            'total_approved_cents' => 999999,
            'total_rejected_cents' => 999999,
            'approved_count' => 99,
            'rejected_count' => 99,
            'submitted_at' => now(),
            'processed_at' => now(),
        ],
    ));

    $fresh = $updated->fresh()->load('expenses');

    expect($fresh->uuid)->toBe($draft->uuid)
        ->and($fresh->user_id)->toBe($owner->uuid)
        ->and($fresh->requester_name)->toBe('Nome Atualizado')
        ->and($fresh->cpf)->toBe('11144477735')
        ->and($fresh->department)->toBe('Operações')
        ->and($fresh->status)->toBe(RequestStatus::Draft)
        ->and($fresh->protocol)->toBeNull()
        ->and($fresh->submitted_at)->toBeNull()
        ->and($fresh->processed_at)->toBeNull()
        ->and($fresh->total_requested_cents)->toBe(9990)
        ->and($fresh->total_requested)->toBe('99,90')
        ->and($fresh->total_approved_cents)->toBe(0)
        ->and($fresh->total_rejected_cents)->toBe(0)
        ->and($fresh->approved_count)->toBe(0)
        ->and($fresh->rejected_count)->toBe(0)
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->uuid)->not->toBeIn($oldExpenseUuids)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-NEW')
        ->and($fresh->expenses->first()->amount_cents)->toBe(9990)
        ->and(ReimbursementRequest::query()->where('protocol', 'HACK-0001')->exists())->toBeFalse();
});

test('SaveDraft zera protocolo, datas e totais consolidados ao salvar rascunho existente', function () {
    $owner = User::factory()->create();
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create([
        'protocol' => 'REQ-2026-OLD001',
        'submitted_at' => now()->subDay(),
        'processed_at' => now()->subDay(),
        'total_requested_cents' => 50000,
        'total_approved_cents' => 30000,
        'total_rejected_cents' => 20000,
        'approved_count' => 2,
        'rejected_count' => 1,
    ]);

    $result = (new SaveDraft)->handle($owner, $draft, sdPayload([
        sdExpense('40,00', 'REC-RESET'),
    ]));

    expect($result->protocol)->toBeNull()
        ->and($result->submitted_at)->toBeNull()
        ->and($result->processed_at)->toBeNull()
        ->and($result->total_requested_cents)->toBe(4000)
        ->and($result->total_approved_cents)->toBe(0)
        ->and($result->total_rejected_cents)->toBe(0)
        ->and($result->approved_count)->toBe(0)
        ->and($result->rejected_count)->toBe(0)
        ->and($result->status)->toBe(RequestStatus::Draft);
});

test('SaveDraft nega atualização de rascunho de outro usuário', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $draft = (new SaveDraft)->handle($owner, null, sdPayload([
        sdExpense('150,00', 'REC-ORIGINAL'),
    ]));

    expect(fn () => (new SaveDraft)->handle($other, $draft, sdPayload([
        sdExpense('10,00', 'REC-INVASOR'),
    ])))->toThrow(AuthorizationException::class);

    $fresh = $draft->fresh()->load('expenses');

    expect($fresh->user_id)->toBe($owner->uuid)
        ->and($fresh->total_requested_cents)->toBe(15000)
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-ORIGINAL');
});

test('SaveDraft nega atualização de solicitação fora de rascunho', function (string $state) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$state}()->create();

    expect(fn () => (new SaveDraft)->handle($owner, $request, sdPayload([
        sdExpense('10,00', 'REC-NAO-DRAFT'),
    ])))->toThrow(AuthorizationException::class);

    expect($request->fresh()->status)->toBe($request->status)
        ->and($request->fresh()->expenses)->toHaveCount(0);
})->with([
    'aguardando' => 'pending',
    'processando' => 'processing',
    'processada' => 'processed',
    'falha' => 'failed',
]);

test('SaveDraft mantém o rascunho anterior quando a transação falha no meio', function () {
    $owner = User::factory()->create();
    $draft = (new SaveDraft)->handle($owner, null, sdPayload([
        sdExpense('150,00', 'REC-ORIGINAL'),
    ]));

    expect(fn () => (new SaveDraft)->handle($owner, $draft, sdPayload(
        [sdExpense('invalido', 'REC-QUEBRA')],
        ['requester_name' => 'Nome Quebrado'],
    )))->toThrow(InvalidArgumentException::class);

    $fresh = $draft->fresh()->load('expenses');

    expect($fresh->requester_name)->toBe('Maria Souza')
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-ORIGINAL')
        ->and($fresh->total_requested_cents)->toBe(15000);
});
