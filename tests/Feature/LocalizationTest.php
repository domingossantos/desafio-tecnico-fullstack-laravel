<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('application uses pt_BR locale and Sao Paulo timezone', function () {
    expect(app()->getLocale())->toBe('pt_BR')
        ->and(config('app.timezone'))->toBe('America/Sao_Paulo');
});

test('login screen is translated', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Acesse sua conta')
        ->assertSee('Esqueceu sua senha?')
        ->assertSee('Entrar');
});

test('register screen is translated', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Crie sua conta')
        ->assertSee('Confirme a senha')
        ->assertSee('Criar conta');
});

test('logout button is translated', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Sair');
});

test('invalid credentials show a message in portuguese', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors([
        'email' => 'Estas credenciais não correspondem aos nossos registros.',
    ]);
});

test('registration validation messages are in portuguese', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->post(route('register.store'), [
        'name' => '',
        'email' => 'taken@example.com',
        'password' => 'password',
        'password_confirmation' => 'different',
    ])->assertSessionHasErrors([
        'name' => 'O campo nome é obrigatório.',
        'email' => 'Este e-mail já está em uso.',
        'password' => 'A confirmação do campo senha não confere.',
    ]);
});
