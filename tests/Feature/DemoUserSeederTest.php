<?php

use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('demo user seeder creates a verified user that can log in', function () {
    $this->seed(DemoUserSeeder::class);

    $user = User::where('email', 'demo@example.com')->firstOrFail();

    expect($user->hasVerifiedEmail())->toBeTrue();

    $this->post(route('login.store'), [
        'email' => 'demo@example.com',
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('demo user seeder can run more than once', function () {
    $this->seed(DemoUserSeeder::class);
    $this->seed(DemoUserSeeder::class);

    expect(User::where('email', 'demo@example.com')->count())->toBe(1);
});
