<?php

use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Models\ProcessingAttempt;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('money cast writes the amount in cents and reads it back as text', function () {
    $expense = new Expense;

    $expense->amount = '1.234,56';

    expect($expense->amount_cents)->toBe(123456)
        ->and($expense->amount)->toBe('1.234,56');
});

test('money cast survives a round trip to the database', function () {
    $expense = Expense::factory()->create(['amount_cents' => 50_001]);

    expect($expense->fresh()->amount)->toBe('500,01')
        ->and($expense->fresh()->amount_cents)->toBe(50_001);
});

test('money cast can be filled from a form value', function () {
    $request = ReimbursementRequest::factory()->create();

    $expense = $request->expenses()->create([
        ...Expense::factory()->raw(['reimbursement_request_id' => $request->id]),
        'amount' => 'R$ 89,90',
    ]);

    expect($expense->fresh()->amount_cents)->toBe(8_990);
});

test('money cast refuses floats', function () {
    $expense = new Expense;

    $expense->amount = 10.5;
})->throws(InvalidArgumentException::class);

test('request totals are exposed as formatted text', function () {
    $request = ReimbursementRequest::factory()->create();
    $request->forceFill(['total_requested_cents' => 110_050, 'total_approved_cents' => 20_550])->save();

    expect($request->fresh()->total_requested)->toBe('1.100,50')
        ->and($request->fresh()->total_approved)->toBe('205,50')
        ->and($request->fresh()->total_rejected)->toBe('0,00');
});

test('new requests start as draft', function () {
    expect((new ReimbursementRequest)->status)->toBe(RequestStatus::Draft);
});

test('relationships are wired', function () {
    $user = User::factory()->create();
    $request = ReimbursementRequest::factory()->for($user)->withExpenses(2)->create();
    ProcessingAttempt::factory()->for($request)->create();

    expect($user->reimbursementRequests)->toHaveCount(1)
        ->and($request->user->is($user))->toBeTrue()
        ->and($request->expenses)->toHaveCount(2)
        ->and($request->processingAttempts)->toHaveCount(1)
        ->and($request->expenses->first()->reimbursementRequest->is($request))->toBeTrue()
        ->and($request->total_requested_cents)->toBe($request->expenses->sum('amount_cents'));
});

test('rejection reasons are stored as enums', function () {
    $expense = Expense::factory()
        ->rejected(RejectionReason::AmountAboveLimit, RejectionReason::DuplicateReceipt)
        ->create();

    $fresh = $expense->fresh();

    expect($fresh->result)->toBe(ExpenseResult::Rejected)
        ->and($fresh->rejection_reasons->all())->toBe([
            RejectionReason::AmountAboveLimit,
            RejectionReason::DuplicateReceipt,
        ]);
});
