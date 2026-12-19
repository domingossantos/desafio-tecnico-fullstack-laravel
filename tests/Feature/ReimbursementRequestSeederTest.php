<?php

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('database seeder creates demo requests in every status', function () {
    $this->seed(DatabaseSeeder::class);

    $demo = User::where('email', 'demo@example.com')->firstOrFail();

    expect($demo->reimbursementRequests()->pluck('status')->map->value->sort()->values()->all())
        ->toBe(['draft', 'failed', 'pending', 'processed']);

    $other = User::where('email', 'outro@example.com')->firstOrFail();

    expect($other->reimbursementRequests()->count())->toBe(2);
});

test('seeded totals match the expenses', function () {
    $this->seed(DatabaseSeeder::class);

    ReimbursementRequest::with('expenses')->get()->each(function (ReimbursementRequest $request) {
        expect($request->total_requested_cents)->toBe($request->expenses->sum('amount_cents'))
            ->and($request->total_approved_cents + $request->total_rejected_cents)
            ->toBe($request->status === RequestStatus::Processed ? $request->total_requested_cents : 0);
    });
});

test('database seeder can run more than once', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::count())->toBe(2)
        ->and(ReimbursementRequest::count())->toBe(6);
});
