<?php

use App\Models\User;
use App\Rules\Money;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use LaravelLegends\PtBrValidator\Rules\Cpf;

uses(RefreshDatabase::class);

test('aplicação usa localização padrão pt_BR, fallback en e fuso America/Sao_Paulo', function () {
    expect(app()->getLocale())->toBe('pt_BR')
        ->and(config('app.locale'))->toBe('pt_BR')
        ->and(config('app.fallback_locale'))->toBe('en')
        ->and(config('app.faker_locale'))->toBe('pt_BR')
        ->and(config('app.timezone'))->toBe('America/Sao_Paulo');
});

test('validador retorna mensagens em pt-BR para regras comuns e de domínio', function () {
    $validator = Validator::make(
        [
            'name' => '',
            'email' => 'invalido',
            'requester_name' => str_repeat('a', 256),
            'description' => str_repeat('b', 256),
            'category' => 'inexistente',
            'department' => '',
            'justification' => 'curta',
            'spent_on' => 'data-invalida',
            'amount' => 'abc',
            'notes' => '1.5',
            'expenses' => 'nao-lista',
            'receipt_number' => 'minusculo',
            'cpf' => '111.111.111-11',
            'password' => 'senha',
            'password_confirmation' => 'outra',
        ],
        [
            'name' => ['required', 'string'],
            'email' => ['required', 'email'],
            'requester_name' => ['max:255'],
            'description' => ['max:255'],
            'category' => ['in:food,transport'],
            'department' => ['required'],
            'justification' => ['min:10'],
            'spent_on' => ['date'],
            'amount' => ['numeric'],
            'notes' => ['integer'],
            'expenses' => ['array'],
            'receipt_number' => ['regex:/^[A-Z0-9]+$/'],
            'cpf' => [new Cpf],
            'password' => ['confirmed'],
        ],
    );

    $errors = $validator->errors();

    expect($errors->first('name'))->toBe('O campo nome é obrigatório.')
        ->and($errors->first('email'))->toBe('O campo e-mail deve ser um endereço de e-mail válido.')
        ->and($errors->first('requester_name'))->toBe('O campo nome do solicitante não pode ter mais de 255 caracteres.')
        ->and($errors->first('description'))->toBe('O campo descrição não pode ter mais de 255 caracteres.')
        ->and($errors->first('category'))->toBe('O valor selecionado para categoria é inválido.')
        ->and($errors->first('department'))->toBe('O campo departamento é obrigatório.')
        ->and($errors->first('justification'))->toBe('O campo justificativa deve ter pelo menos 10 caracteres.')
        ->and($errors->first('spent_on'))->toBe('O campo data da despesa deve ser uma data válida.')
        ->and($errors->first('amount'))->toBe('O campo valor deve ser um número.')
        ->and($errors->first('notes'))->toBe('O campo observações deve ser um número inteiro.')
        ->and($errors->first('expenses'))->toBe('O campo despesas deve ser uma lista.')
        ->and($errors->first('receipt_number'))->toBe('O formato do campo número do comprovante é inválido.')
        ->and($errors->first('cpf'))->toBe('O campo CPF não é um CPF válido.')
        ->and($errors->first('password'))->toBe('A confirmação do campo senha não confere.');
});

test('validador traduz regras adicionais em pt-BR', function () {
    $existing = User::factory()->create([
        'email' => 'existente@example.com',
    ]);

    $validator = Validator::make(
        [
            'spent_on' => '2026-12-19',
            'amount' => '12.3',
            'notes' => '0',
            'receipt_number' => str_repeat('A', 11),
            'email' => $existing->email,
            'token' => 'inexistente@example.com',
            'department' => 'Financeiro',
            'expenses' => ['food', 'transport', 'lodging', 'fuel'],
        ],
        [
            'spent_on' => ['after_or_equal:2026-12-20'],
            'amount' => ['decimal:2'],
            'notes' => ['gt:0'],
            'receipt_number' => ['size:10'],
            'email' => ['unique:users,email'],
            'token' => ['exists:users,email'],
            'department' => ['between:1,3'],
            'expenses' => ['array', 'max:2'],
        ],
    );

    $errors = $validator->errors();

    expect($errors->first('spent_on'))->toBe('O campo data da despesa deve ser uma data igual ou posterior a 2026-12-20.')
        ->and($errors->first('amount'))->toBe('O campo valor deve ter 2 casas decimais.')
        ->and($errors->first('notes'))->toBe('O campo observações deve ser maior que 0.')
        ->and($errors->first('receipt_number'))->toBe('O campo número do comprovante deve ter 10 caracteres.')
        ->and($errors->first('email'))->toBe('O campo e-mail já está em uso.')
        ->and($errors->first('token'))->toBe('O valor selecionado para token é inválido.')
        ->and($errors->first('department'))->toBe('O campo departamento deve ter entre 1 e 3 caracteres.')
        ->and($errors->first('expenses'))->toBe('O campo despesas não pode ter mais de 2 itens.');
});

test('regra Money usa o nome pt-BR do campo nas mensagens', function () {
    $validator = Validator::make(
        ['amount' => '0,00'],
        ['amount' => [new Money]],
    );

    expect($validator->errors()->first('amount'))
        ->toBe('O campo valor deve ser maior que zero.');
});

test('login com credenciais inválidas retorna mensagem pt-BR', function () {
    $user = User::factory()->create();

    $response = $this->from(route('login'))->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'senha-incorreta',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'email' => 'Essas credenciais não correspondem aos nossos registros.',
        ]);

    $this->assertGuest();
});

test('registro com campos obrigatórios retorna mensagens pt-BR', function () {
    $response = $this->from(route('register'))->post(route('register.store'), []);

    $response->assertSessionHasErrors([
        'name' => 'O campo nome é obrigatório.',
        'email' => 'O campo e-mail é obrigatório.',
        'password' => 'O campo senha é obrigatório.',
    ]);
});

test('registro com e-mail inválido e senha não confirmada retorna mensagens pt-BR', function () {
    $response = $this->from(route('register'))->post(route('register.store'), [
        'name' => 'Pessoa Teste',
        'email' => 'email-invalido',
        'password' => 'senha-segura',
        'password_confirmation' => 'outra-senha',
    ]);

    $response->assertSessionHasErrors([
        'email' => 'O campo e-mail deve ser um endereço de e-mail válido.',
        'password' => 'A confirmação do campo senha não confere.',
    ]);

    $this->assertGuest();
});

test('solicitação de redefinição de senha valida e-mail obrigatório, inválido e inexistente em pt-BR', function () {
    $this->from(route('password.request'))
        ->post(route('password.email'), [])
        ->assertSessionHasErrors([
            'email' => 'O campo e-mail é obrigatório.',
        ]);

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'email-invalido'])
        ->assertSessionHasErrors([
            'email' => 'O campo e-mail deve ser um endereço de e-mail válido.',
        ]);

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'inexistente@example.com'])
        ->assertSessionHasErrors([
            'email' => 'Não encontramos um usuário com esse endereço de e-mail.',
        ]);
});

test('redefinição de senha com token inválido retorna mensagem pt-BR', function () {
    $user = User::factory()->create();

    $response = $this->from(route('password.reset', 'token-invalido'))
        ->post(route('password.update'), [
            'token' => 'token-invalido',
            'email' => $user->email,
            'password' => 'nova-senha',
            'password_confirmation' => 'nova-senha',
        ]);

    $response->assertSessionHasErrors([
        'email' => 'Este token de redefinição de senha é inválido.',
    ]);
});

test('redefinição de senha com confirmação divergente retorna mensagem pt-BR', function () {
    Notification::fake();

    $user = User::factory()->create();

    $this->post(route('password.email'), ['email' => $user->email]);

    $token = null;

    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    $response = $this->from(route('password.reset', $token))
        ->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'nova-senha',
            'password_confirmation' => 'outra-senha',
        ]);

    $response->assertSessionHasErrors([
        'password' => 'A confirmação do campo senha não confere.',
    ]);
});

test('senha atual incorreta na segurança retorna mensagem pt-BR', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->from(route('security.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'senha-incorreta',
            'password' => 'nova-senha',
            'password_confirmation' => 'nova-senha',
        ]);

    $response->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors([
            'current_password' => 'A senha informada está incorreta.',
        ]);
});
