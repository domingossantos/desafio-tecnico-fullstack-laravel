<?php

use App\Enums\AttemptStatus;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function expectConstraintViolation(Closure $callback): void
{
    // Cada teste roda dentro da transação do RefreshDatabase; o savepoint evita
    // que uma violação de constraint aborte a transação toda no PostgreSQL.
    expect(fn () => DB::transaction(fn () => $callback()))
        ->toThrow(QueryException::class);
}

function constraintsRequestRow(User $user, array $overrides = []): array
{
    return array_merge([
        'uuid' => (string) Str::uuid7(),
        'user_id' => $user->uuid,
        'protocol' => null,
        'status' => 'draft',
        'requester_name' => 'Pessoa Teste',
        'cpf' => '52998224725',
        'email' => 'pessoa@example.com',
        'department' => 'TI',
        'justification' => 'Teste de constraint',
        'total_requested_cents' => 0,
        'total_approved_cents' => 0,
        'total_rejected_cents' => 0,
        'approved_count' => 0,
        'rejected_count' => 0,
        'submitted_at' => null,
        'processed_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides);
}

function constraintsExpenseRow(string $requestUuid, array $overrides = []): array
{
    return array_merge([
        'uuid' => (string) Str::uuid7(),
        'reimbursement_request_id' => $requestUuid,
        'category' => 'food',
        'description' => 'Despesa teste',
        'spent_on' => '2026-12-01',
        'amount_cents' => 1000,
        'receipt_number' => 'REC-TEST',
        'notes' => null,
        'result' => null,
        'rejection_reasons' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides);
}

function constraintsAttemptRow(string $requestUuid, array $overrides = []): array
{
    return array_merge([
        'uuid' => (string) Str::uuid7(),
        'reimbursement_request_id' => $requestUuid,
        'attempt' => 1,
        'status' => 'running',
        'started_at' => now(),
        'finished_at' => null,
        'error' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ], $overrides);
}

test('aceita CPF com exatamente 11 dígitos', function () {
    $request = ReimbursementRequest::factory()->create(['cpf' => '52998224725']);

    expect($request->fresh()->cpf)->toBe('52998224725');
});

test('rejeita CPF fora do formato de 11 dígitos', function (string $cpf) {
    expectConstraintViolation(fn () => ReimbursementRequest::factory()->create(['cpf' => $cpf]));
})->with([
    'curto' => '1234567890',
    'muito curto' => '123',
    'com letra' => '1234567890a',
    'com máscara' => '529.982.247-25',
    '13 dígitos' => '1234567890123',
]);

test('rejeita amount_cents menor ou igual a zero', function (int $amountCents) {
    expectConstraintViolation(fn () => Expense::factory()->create(['amount_cents' => $amountCents]));
})->with([
    'zero' => 0,
    'negativo' => -1,
    'negativo grande' => -10000,
]);

test('aceita amount_cents positivo', function () {
    $expense = Expense::factory()->create(['amount_cents' => 1]);

    expect($expense->fresh()->amount_cents)->toBe(1);
});

test('rejeita totais e contagens negativos na solicitação', function (string $column) {
    expectConstraintViolation(fn () => ReimbursementRequest::factory()->create([$column => -1]));
})->with([
    'total_requested_cents',
    'total_approved_cents',
    'total_rejected_cents',
    'approved_count',
    'rejected_count',
]);

test('rejeita status de solicitação fora dos valores permitidos no banco', function (string $status) {
    $user = User::factory()->create();

    expectConstraintViolation(fn () => DB::table('reimbursement_requests')->insert(
        constraintsRequestRow($user, ['status' => $status])
    ));
})->with([
    'invalido' => 'invalid',
    'vazio' => '',
    'maiúsculo' => 'DRAFT',
]);

test('aceita todos os status de solicitação permitidos no banco', function (string $status) {
    $user = User::factory()->create();

    DB::table('reimbursement_requests')->insert(
        constraintsRequestRow($user, ['status' => $status])
    );

    expect(DB::table('reimbursement_requests')->where('status', $status)->exists())->toBeTrue();
})->with([
    'draft',
    'pending',
    'processing',
    'processed',
    'failed',
]);

test('rejeita result de despesa fora dos valores permitidos no banco', function (string $result) {
    $request = ReimbursementRequest::factory()->create();

    expectConstraintViolation(fn () => DB::table('expenses')->insert(
        constraintsExpenseRow($request->uuid, ['result' => $result])
    ));
})->with([
    'invalido' => 'maybe',
    'vazio' => '',
    'maiúsculo' => 'APPROVED',
]);

test('aceita result nulo, approved e rejected', function (?string $result) {
    $request = ReimbursementRequest::factory()->create();

    DB::table('expenses')->insert(
        constraintsExpenseRow($request->uuid, ['result' => $result])
    );

    expect(DB::table('expenses')->where('result', $result)->count())->toBe(1);
})->with([
    'nulo' => null,
    'approved' => 'approved',
    'rejected' => 'rejected',
]);

test('rejeita status de tentativa fora dos valores permitidos no banco', function (string $status) {
    $request = ReimbursementRequest::factory()->create();

    expectConstraintViolation(fn () => DB::table('processing_attempts')->insert(
        constraintsAttemptRow($request->uuid, ['status' => $status])
    ));
})->with([
    'invalido' => 'unknown',
    'vazio' => '',
    'maiúsculo' => 'RUNNING',
]);

test('aceita todos os status de tentativa permitidos no banco', function (string $status) {
    $request = ReimbursementRequest::factory()->create();

    DB::table('processing_attempts')->insert(
        constraintsAttemptRow($request->uuid, ['status' => $status])
    );

    expect(DB::table('processing_attempts')->where('status', $status)->exists())->toBeTrue();
})->with([
    'running',
    'succeeded',
    'failed',
]);

test('protocolo é único e múltiplos rascunhos com protocolo nulo são permitidos', function () {
    $protocol = 'REQ-2026-UNICO';
    ReimbursementRequest::factory()->create(['protocol' => $protocol]);

    expectConstraintViolation(fn () => ReimbursementRequest::factory()->create(['protocol' => $protocol]));

    $user = User::factory()->create();
    ReimbursementRequest::factory()->forUser($user)->draft()->create();
    ReimbursementRequest::factory()->forUser($user)->draft()->create();

    expect(ReimbursementRequest::query()->whereNull('protocol')->count())->toBe(2);
});

test('usuário com solicitações não pode ser removido (FK RESTRICT)', function () {
    $user = User::factory()->create();
    ReimbursementRequest::factory()->forUser($user)->create();

    expectConstraintViolation(fn () => $user->delete());

    expect(User::find($user->uuid))->not->toBeNull();
});

test('remover solicitação sem filhos permite remover o usuário', function () {
    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->forUser($user)->create();
    $request->delete();

    $user->delete();

    expect(User::find($user->uuid))->toBeNull();
});

test('remover solicitação aplica CASCADE em despesas e tentativas', function () {
    $request = ReimbursementRequest::factory()->create();
    $expense = Expense::factory()->for($request)->create();
    $attempt = ProcessingAttempt::factory()->for($request)->create();

    $request->delete();

    expect(Expense::find($expense->uuid))->toBeNull()
        ->and(ProcessingAttempt::find($attempt->uuid))->toBeNull()
        ->and(DB::table('expenses')->where('reimbursement_request_id', $request->uuid)->count())->toBe(0)
        ->and(DB::table('processing_attempts')->where('reimbursement_request_id', $request->uuid)->count())->toBe(0);
});

test('UNIQUE impede duas tentativas com o mesmo número na mesma solicitação', function () {
    $request = ReimbursementRequest::factory()->create();
    ProcessingAttempt::factory()->for($request)->withAttempt(1)->create();

    expectConstraintViolation(fn () => ProcessingAttempt::factory()->for($request)->withAttempt(1)->create());

    $otherRequest = ReimbursementRequest::factory()->create();
    $second = ProcessingAttempt::factory()->for($request)->withAttempt(2)->create();
    $other = ProcessingAttempt::factory()->for($otherRequest)->withAttempt(1)->create();

    expect($second->attempt)->toBe(2)->and($other->attempt)->toBe(1);
});

test('tentativa é criada com status running e cast de enum', function () {
    $attempt = ProcessingAttempt::factory()->create();

    expect($attempt->fresh()->status)->toBe(AttemptStatus::Running);
});

test('schema contém índices e colunas esperados', function () {
    $indexes = collect(DB::select(
        'select indexname from pg_indexes where schemaname = current_schema()'
    ))->pluck('indexname')->all();

    expect($indexes)->toContain(
        'users_uuid_unique',
        'sessions_user_id_index',
        'reimbursement_requests_uuid_unique',
        'reimbursement_requests_protocol_unique',
        'reimbursement_requests_user_id_status_created_at_index',
        'expenses_uuid_unique',
        'expenses_reimbursement_request_id_index',
        'expenses_result_index',
        'processing_attempts_uuid_unique',
        'processing_attempts_reimbursement_request_id_index',
        'processing_attempts_reimbursement_request_id_attempt_unique',
    );

    $sessionUserId = DB::selectOne(<<<'SQL'
        select data_type, character_maximum_length, is_nullable
        from information_schema.columns
        where table_name = 'sessions' and column_name = 'user_id'
    SQL);

    expect($sessionUserId->data_type)->toBe('character varying')
        ->and((int) $sessionUserId->character_maximum_length)->toBe(36)
        ->and($sessionUserId->is_nullable)->toBe('YES');
});
