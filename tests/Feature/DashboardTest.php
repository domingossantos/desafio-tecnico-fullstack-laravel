<?php

use App\Enums\RequestStatus;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('drafts', 0)
        );
});

test('the dashboard lists only the users own drafts, newest first', function () {
    $user = User::factory()->create();
    $older = ReimbursementRequest::factory()->for($user)->create(['department' => 'Antigo', 'updated_at' => now()->subDay()]);
    $newer = ReimbursementRequest::factory()->for($user)->create(['department' => 'Recente']);
    ReimbursementRequest::factory()->for($user)->create(['status' => RequestStatus::Pending]);
    ReimbursementRequest::factory()->create(['department' => 'De outra pessoa']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('drafts', 2)
            ->where('drafts.0.id', $newer->id)
            ->where('drafts.0.department', 'Recente')
            ->where('drafts.0.editUrl', route('reimbursements.edit', $newer))
            ->where('drafts.1.id', $older->id)
        );
});

test('the dashboard shows the flash message', function () {
    $this->actingAs(User::factory()->create())
        ->withSession(['status' => 'Tudo certo.'])
        ->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('flash.status', 'Tudo certo.'));
});
