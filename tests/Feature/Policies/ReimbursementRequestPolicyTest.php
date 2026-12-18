<?php

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('owner can view their request', function () {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->for($owner)->create();

    expect($owner->can('view', $request))->toBeTrue();
});

test('a user cannot view or edit another user request', function (RequestStatus $status) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);
    $intruder = User::factory()->create();

    expect($intruder->can('view', $request))->toBeFalse()
        ->and($intruder->can('update', $request))->toBeFalse();
})->with(RequestStatus::cases());

test('only the owner can submit, and only a draft', function (RequestStatus $status, bool $ownerCan) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);

    expect($request->user->can('submit', $request))->toBe($ownerCan)
        ->and(User::factory()->create()->can('submit', $request))->toBeFalse();
})->with(array_map(fn (RequestStatus $status) => [$status, $status === RequestStatus::Draft], RequestStatus::cases()));

test('only the owner can retry, and only a failed request', function (RequestStatus $status, bool $ownerCan) {
    $request = ReimbursementRequest::factory()->create(['status' => $status]);

    expect($request->user->can('retry', $request))->toBe($ownerCan)
        ->and(User::factory()->create()->can('retry', $request))->toBeFalse();
})->with(array_map(fn (RequestStatus $status) => [$status, $status === RequestStatus::Failed], RequestStatus::cases()));

test('owner can edit a draft', function () {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->for($owner)->create();

    expect($owner->can('update', $request))->toBeTrue();
});

test('owner cannot edit a request that is no longer a draft', function (RequestStatus $status) {
    $owner = User::factory()->create();
    $request = ReimbursementRequest::factory()->for($owner)->create(['status' => $status]);

    expect($owner->can('view', $request))->toBeTrue()
        ->and($owner->can('update', $request))->toBeFalse();
})->with(array_values(array_filter(RequestStatus::cases(), fn (RequestStatus $status) => $status !== RequestStatus::Draft)));
