<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('profile page is displayed', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('settings/profile'));
});

test('profile information can be updated', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => 'test@example.com',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    $user->refresh();

    expect($user->name)->toBe('Test User')
        ->and($user->email)->toBe('test@example.com')
        ->and($user->email_verified_at)->toBeNull();
});

test('email verification status is unchanged when email address is unchanged', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => 'Test User',
            'email' => $user->email,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('profile.edit'));

    expect($user->refresh()->email_verified_at)->not->toBeNull();
});

test('profile validation messages are in portuguese', function () {
    $this->actingAs(User::factory()->create())
        ->patch(route('profile.update'), ['name' => '', 'email' => 'invalido'])
        ->assertSessionHasErrors([
            'name' => 'O campo nome é obrigatório.',
            'email' => 'O campo e-mail deve ser um endereço de e-mail válido.',
        ]);
});

test('accounts cannot be deleted', function () {
    $user = User::factory()->create();

    // A exclusão de conta foi removida: as solicitações de reembolso são histórico financeiro.
    expect(Route::has('profile.destroy'))->toBeFalse();

    $this->actingAs($user)->delete('/settings/profile')->assertMethodNotAllowed();

    expect($user->fresh())->not->toBeNull();
});
