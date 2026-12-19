<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

test('application uses pt_BR locale and Sao Paulo timezone', function () {
    expect(app()->getLocale())->toBe('pt_BR')
        ->and(config('app.timezone'))->toBe('America/Sao_Paulo');
});

// Os textos das telas ficam nos componentes React (resources/js/pages), já em
// português. Aqui conferimos que cada rota entrega a tela certa e que as
// mensagens geradas pelo servidor estão traduzidas.
test('auth screens are rendered by the react pages', function (string $route, string $component) {
    $this->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component($component));
})->with([
    'login' => ['login', 'auth/login'],
    'cadastro' => ['register', 'auth/register'],
    'esqueci a senha' => ['password.request', 'auth/forgot-password'],
]);

test('the html document is in portuguese', function () {
    $this->get(route('login'))->assertSee('<html lang="pt-BR"', false);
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
