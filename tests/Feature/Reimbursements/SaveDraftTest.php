<?php

use App\Actions\SaveDraft;
use App\Enums\RequestStatus;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function draftAttributes(array $overrides = []): array
{
    return [
        'requester_name' => 'Maria Fictícia',
        'cpf' => '529.982.247-25',
        'email' => 'maria@example.com',
        'department' => 'Comercial',
        'justification' => 'Visita a cliente.',
        ...$overrides,
    ];
}

function expenseRow(array $overrides = []): array
{
    return [
        'id' => null,
        'category' => 'food',
        'description' => 'Almoço com cliente',
        'spent_on' => '2026-03-01',
        'amount' => '45,90',
        'receipt_number' => 'NF-'.fake()->unique()->numerify('#####'),
        'notes' => '',
        ...$overrides,
    ];
}

test('creates a draft for the user with the cpf stored as digits', function () {
    $user = User::factory()->create();

    $request = app(SaveDraft::class)->handle($user, null, draftAttributes());

    expect($request->exists)->toBeTrue()
        ->and($request->user_id)->toBe($user->id)
        ->and($request->status)->toBe(RequestStatus::Draft)
        ->and($request->cpf)->toBe('52998224725')
        ->and($request->protocol)->toBeNull()
        ->and($request->expenses()->count())->toBe(0);
});

test('saves several expenses and the requested total', function () {
    $request = ReimbursementRequest::factory()->create();

    app(SaveDraft::class)->handle($request->user, $request, expenses: [
        expenseRow(['amount' => '45,90']),
        expenseRow(['amount' => '1.200,00', 'category' => 'lodging']),
        expenseRow(['amount' => '0,10', 'notes' => 'Troco']),
    ]);

    $request->refresh();

    expect($request->expenses()->count())->toBe(3)
        ->and($request->total_requested_cents)->toBe(4_590 + 120_000 + 10)
        ->and($request->expenses()->where('notes', 'Troco')->exists())->toBeTrue();
});

test('updates, removes and adds expenses in the same save', function () {
    $request = ReimbursementRequest::factory()->create();
    [$kept, $removed] = Expense::factory()->for($request)->count(2)->create(['amount_cents' => 10_000]);

    app(SaveDraft::class)->handle($request->user, $request, expenses: [
        expenseRow(['id' => $kept->id, 'amount' => '250,00', 'receipt_number' => $kept->receipt_number]),
        expenseRow(['amount' => '30,00']),
    ]);

    $request->refresh();

    expect($kept->fresh()->amount_cents)->toBe(25_000)
        ->and($removed->fresh())->toBeNull()
        ->and($request->expenses()->count())->toBe(2)
        ->and($request->total_requested_cents)->toBe(28_000);
});

test('does not touch expenses of another request', function () {
    $request = ReimbursementRequest::factory()->create();
    $foreign = Expense::factory()->create(['amount_cents' => 10_000]);

    app(SaveDraft::class)->handle($request->user, $request, expenses: [
        expenseRow(['id' => $foreign->id, 'amount' => '1,00']),
    ]);

    expect($foreign->fresh()->amount_cents)->toBe(10_000)
        ->and($foreign->fresh()->reimbursement_request_id)->not->toBe($request->id)
        ->and($request->expenses()->sole()->amount_cents)->toBe(100);
});

test('refuses to change a request that is no longer a draft', function () {
    $request = ReimbursementRequest::factory()->pending()->create(['department' => 'Comercial']);

    expect(fn () => app(SaveDraft::class)->handle($request->user, $request, draftAttributes(['department' => 'Outro'])))
        ->toThrow(LogicException::class);

    expect($request->fresh()->department)->toBe('Comercial');
});
