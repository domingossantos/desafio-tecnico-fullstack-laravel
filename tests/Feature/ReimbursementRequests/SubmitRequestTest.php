<?php

use App\Actions\ReimbursementRequests\SaveDraft;
use App\Actions\ReimbursementRequests\SubmitRequest;
use App\Enums\RequestStatus;
use App\Jobs\ProcessReimbursementRequest;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['queue.default' => 'database']);
});

function srIdentification(array $overrides = []): array
{
    return array_merge([
        'requester_name' => 'Maria Souza',
        'cpf' => '529.982.247-25',
        'email' => 'maria@example.com',
        'department' => 'Financeiro',
        'justification' => 'Viagem a trabalho para reunião comercial.',
    ], $overrides);
}

function srExpense(string $amount, string $receipt, array $overrides = []): array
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

function srPayload(array $expenses, array $identificationOverrides = []): array
{
    return array_merge(srIdentification($identificationOverrides), [
        'expenses' => $expenses,
    ]);
}

function srQueuedJobRequestUuid(): string
{
    $job = DB::table('jobs')->orderBy('id')->first();
    $payload = json_decode((string) $job->payload, true);

    return unserialize($payload['data']['command'])->requestUuid;
}

test('SubmitRequest envia rascunho, recalcula total, gera protocolo e despacha Job após commit', function () {
    $owner = User::factory()->create();
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create();
    $draft->expenses()->create([
        'category' => 'food',
        'description' => 'Despesa antiga',
        'spent_on' => '2026-12-01',
        'amount' => '10,00',
        'receipt_number' => 'REC-OLD',
        'notes' => null,
    ]);

    $result = (new SubmitRequest)->handle($owner, $draft, srPayload(
        [
            srExpense('150,00', 'REC-A'),
            srExpense('250,00', 'REC-B', ['category' => 'transport', 'description' => 'Transporte']),
        ],
        ['requester_name' => 'Nome Atualizado', 'cpf' => '52998224725', 'department' => 'Operações'],
    ));

    $fresh = $result->fresh()->load('expenses');

    expect($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->protocol)->toMatch('/^REQ-\d{8}-[A-Z0-9]{6}$/')
        ->and($fresh->requester_name)->toBe('Nome Atualizado')
        ->and($fresh->cpf)->toBe('52998224725')
        ->and($fresh->department)->toBe('Operações')
        ->and($fresh->total_requested_cents)->toBe(40000)
        ->and($fresh->total_requested)->toBe('400,00')
        ->and($fresh->total_approved_cents)->toBe(0)
        ->and($fresh->total_rejected_cents)->toBe(0)
        ->and($fresh->approved_count)->toBe(0)
        ->and($fresh->rejected_count)->toBe(0)
        ->and($fresh->submitted_at)->not->toBeNull()
        ->and($fresh->processed_at)->toBeNull()
        ->and($fresh->expenses)->toHaveCount(2)
        ->and($fresh->expenses->pluck('receipt_number')->sort()->values()->all())->toBe(['REC-A', 'REC-B'])
        ->and($fresh->expenses->every(fn ($expense) => $expense->result === null && $expense->rejection_reasons === null))->toBeTrue()
        ->and($fresh->processingAttempts)->toHaveCount(0)
        ->and($fresh->toArray())->not->toHaveKey('id');

    $jobRow = DB::table('jobs')->first();
    $payload = json_decode((string) $jobRow->payload, true);

    expect(DB::table('jobs')->count())->toBe(1)
        ->and($payload['displayName'])->toBe(ProcessReimbursementRequest::class)
        ->and($payload['maxTries'])->toBe(3)
        ->and($payload['backoff'])->toBe('5,15')
        ->and(srQueuedJobRequestUuid())->toBe($fresh->uuid);
});

test('SubmitRequest gera protocolo único em envios distintos', function () {
    $owner = User::factory()->create();
    $first = ReimbursementRequest::factory()->forUser($owner)->draft()->create();
    $second = ReimbursementRequest::factory()->forUser($owner)->draft()->create();

    $resultOne = (new SubmitRequest)->handle($owner, $first, srPayload([srExpense('10,00', 'REC-1')]));
    $resultTwo = (new SubmitRequest)->handle($owner, $second, srPayload([srExpense('20,00', 'REC-2')]));

    expect($resultOne->protocol)->not->toBeNull()
        ->and($resultTwo->protocol)->not->toBeNull()
        ->and($resultOne->protocol)->not->toBe($resultTwo->protocol)
        ->and($resultOne->protocol)->toMatch('/^REQ-\d{8}-[A-Z0-9]{6}$/')
        ->and($resultTwo->protocol)->toMatch('/^REQ-\d{8}-[A-Z0-9]{6}$/')
        ->and(DB::table('jobs')->count())->toBe(2);
});

test('SubmitRequest não bloqueia na submissão despesas que serão reprovadas pelo RF04', function () {
    $owner = User::factory()->create();
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create();

    $result = (new SubmitRequest)->handle($owner, $draft, srPayload([
        srExpense('700,00', 'REC-LIMITE'),
        srExpense('100,00', 'REC-FUTURO', ['spent_on' => '2099-12-31']),
        srExpense('50,00', 'REC-DUP'),
        srExpense('50,00', 'REC-DUP'),
    ]));

    $fresh = $result->fresh()->load('expenses');

    expect($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->total_requested_cents)->toBe(90000)
        ->and($fresh->expenses)->toHaveCount(4)
        ->and($fresh->expenses->every(fn ($expense) => $expense->result === null && $expense->rejection_reasons === null))->toBeTrue()
        ->and(DB::table('jobs')->count())->toBe(1);
});

test('SubmitRequest nega envio de rascunho de outro usuário', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $draft = (new SaveDraft)->handle($owner, null, array_merge(srIdentification(), [
        'expenses' => [srExpense('150,00', 'REC-A')],
    ]));

    expect(fn () => (new SubmitRequest)->handle($other, $draft, srPayload([
        srExpense('10,00', 'REC-INVASOR'),
    ])))->toThrow(AuthorizationException::class);

    $fresh = $draft->fresh()->load('expenses');

    expect($fresh->status)->toBe(RequestStatus::Draft)
        ->and($fresh->protocol)->toBeNull()
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-A')
        ->and(DB::table('jobs')->count())->toBe(0);
});

test('SubmitRequest rejeita envio de solicitação fora de rascunho com mensagem pt-BR', function (string $state) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($owner)->{$state}()->create();
    $exception = null;

    try {
        (new SubmitRequest)->handle($owner, $request, srPayload([srExpense('10,00', 'REC-X')]));
    } catch (ValidationException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(ValidationException::class)
        ->and($exception->errors()['status'][0] ?? null)
        ->toBe('Somente solicitações em rascunho podem ser enviadas para processamento.')
        ->and($request->fresh()->status->value)->toBe($state)
        ->and(DB::table('jobs')->count())->toBe(0);
})->with([
    'aguardando' => 'pending',
    'processando' => 'processing',
    'processada' => 'processed',
    'falha' => 'failed',
]);

test('SubmitRequest exige ao menos uma despesa e não despacha Job quando o envio é inválido', function () {
    $owner = User::factory()->create();
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create();
    $exception = null;

    try {
        (new SubmitRequest)->handle($owner, $draft, srPayload([]));
    } catch (ValidationException $caught) {
        $exception = $caught;
    }

    expect($exception)->toBeInstanceOf(ValidationException::class)
        ->and($exception->errors()['expenses'][0] ?? null)
        ->toBe('A solicitação deve conter pelo menos uma despesa para ser enviada.')
        ->and($draft->fresh()->status)->toBe(RequestStatus::Draft)
        ->and(DB::table('jobs')->count())->toBe(0);
});

test('SubmitRequest impede segundo envio e não despacha um novo Job', function () {
    $owner = User::factory()->create();
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create();

    $first = (new SubmitRequest)->handle($owner, $draft, srPayload([srExpense('150,00', 'REC-A')]));
    $firstProtocol = $first->protocol;

    $exception = null;

    try {
        (new SubmitRequest)->handle($owner, $draft, srPayload([srExpense('999,00', 'REC-B')]));
    } catch (ValidationException $caught) {
        $exception = $caught;
    }

    $fresh = $draft->fresh()->load('expenses');

    expect($exception)->toBeInstanceOf(ValidationException::class)
        ->and($exception->errors()['status'][0] ?? null)
        ->toBe('Somente solicitações em rascunho podem ser enviadas para processamento.')
        ->and($fresh->status)->toBe(RequestStatus::Pending)
        ->and($fresh->protocol)->toBe($firstProtocol)
        ->and($fresh->expenses)->toHaveCount(1)
        ->and($fresh->expenses->first()->receipt_number)->toBe('REC-A')
        ->and($fresh->total_requested_cents)->toBe(15000)
        ->and(DB::table('jobs')->count())->toBe(1);
});

test('SubmitRequest só enfileira o Job depois do commit da transação externa', function () {
    $owner = User::factory()->create();
    $draft = ReimbursementRequest::factory()->forUser($owner)->draft()->create();

    try {
        DB::transaction(function () use ($owner, $draft) {
            (new SubmitRequest)->handle($owner, $draft, srPayload([srExpense('150,00', 'REC-A')]));

            expect(DB::table('jobs')->count())->toBe(0);

            throw new RuntimeException('rollback proposital');
        });
    } catch (RuntimeException $exception) {
        expect($exception->getMessage())->toBe('rollback proposital');
    }

    expect($draft->fresh()->status)->toBe(RequestStatus::Draft)
        ->and($draft->fresh()->protocol)->toBeNull()
        ->and(DB::table('jobs')->count())->toBe(0);
});
