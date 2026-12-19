<?php

use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
 * Cada operação que deve falhar roda dentro de DB::transaction, que vira um
 * savepoint dentro da transação do RefreshDatabase. Assim o PostgreSQL não
 * fica com a transação abortada depois do erro.
 */

test('expense amount must be greater than zero', function (int $cents) {
    $request = ReimbursementRequest::factory()->create();

    expect(fn () => DB::transaction(
        fn () => Expense::factory()->for($request)->create(['amount_cents' => $cents])
    ))->toThrow(QueryException::class, 'expenses_amount_cents_positive');

    expect(Expense::count())->toBe(0);
})->with([0, -1, -10_000]);

test('expense with a positive amount is accepted', function () {
    Expense::factory()->create(['amount_cents' => 1]);

    expect(Expense::count())->toBe(1);
});

test('expense must belong to an existing request', function () {
    expect(fn () => DB::transaction(
        fn () => Expense::factory()->create(['reimbursement_request_id' => 999_999])
    ))->toThrow(QueryException::class, 'foreign key');
});

test('processing attempt must belong to an existing request', function () {
    expect(fn () => DB::transaction(
        fn () => ProcessingAttempt::factory()->create(['reimbursement_request_id' => 999_999])
    ))->toThrow(QueryException::class, 'foreign key');
});

test('request must belong to an existing user', function () {
    expect(fn () => DB::transaction(
        fn () => ReimbursementRequest::factory()->create(['user_id' => 999_999])
    ))->toThrow(QueryException::class, 'foreign key');
});

test('deleting a request deletes its expenses and attempts', function () {
    $request = ReimbursementRequest::factory()->withExpenses(3)->create();
    ProcessingAttempt::factory()->for($request)->create();

    $request->delete();

    expect(Expense::count())->toBe(0)
        ->and(ProcessingAttempt::count())->toBe(0);
});

test('a user with requests cannot be deleted', function () {
    $user = User::factory()->create();
    ReimbursementRequest::factory()->for($user)->create();

    expect(fn () => DB::transaction(fn () => $user->delete()))
        ->toThrow(QueryException::class, 'foreign key');

    expect(User::whereKey($user->id)->exists())->toBeTrue();
});

test('cpf must have exactly 11 digits', function (string $cpf) {
    expect(fn () => DB::transaction(
        fn () => ReimbursementRequest::factory()->create(['cpf' => $cpf])
    ))->toThrow(QueryException::class);
})->with(['1234567890a', '123.456.789-09', '1234567890']);

test('protocol is unique', function () {
    ReimbursementRequest::factory()->pending()->create(['protocol' => 'REE-2026-000001']);

    expect(fn () => DB::transaction(
        fn () => ReimbursementRequest::factory()->pending()->create(['protocol' => 'REE-2026-000001'])
    ))->toThrow(QueryException::class, 'unique');
});

test('many drafts can exist without a protocol', function () {
    ReimbursementRequest::factory()->count(3)->create();

    expect(ReimbursementRequest::whereNull('protocol')->count())->toBe(3);
});
