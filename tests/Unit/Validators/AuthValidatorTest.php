<?php

namespace Tests\Unit\Validators;

use App\Models\User;
use App\Validators\AuthValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AuthValidatorTest extends TestCase
{
    use RefreshDatabase;

    private AuthValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = app(AuthValidator::class);
    }

    private function errors(callable $validate): array
    {
        try {
            $validate();
        } catch (ValidationException $e) {
            return array_keys($e->errors());
        }

        return [];
    }

    private function registerData(array $override = []): array
    {
        return $override + [
            'name' => 'Ana', 'email' => 'ana@example.com', 'cpf' => '529.982.247-25',
            'password' => 'senha-forte-123', 'password_confirmation' => 'senha-forte-123',
        ];
    }

    public function test_cadastro_devolve_cpf_so_com_digitos_e_sem_a_confirmacao(): void
    {
        $validated = $this->validator->register($this->registerData());

        $this->assertSame('52998224725', $validated['cpf']);
        $this->assertSame(['name', 'email', 'cpf', 'password'], array_keys($validated));
    }

    public function test_cadastro_exige_todos_os_campos_e_confirmacao_de_senha(): void
    {
        $this->assertEqualsCanonicalizing(
            ['name', 'email', 'cpf', 'password'],
            $this->errors(fn () => $this->validator->register([]))
        );
        $this->assertSame(['password'], $this->errors(fn () => $this->validator->register($this->registerData(['password_confirmation' => 'outra']))));
        $this->assertSame(['password'], $this->errors(fn () => $this->validator->register($this->registerData(['password' => 'curta', 'password_confirmation' => 'curta']))));
        $this->assertSame(['cpf'], $this->errors(fn () => $this->validator->register($this->registerData(['cpf' => '123.456.789-00']))));
    }

    public function test_cadastro_recusa_email_e_cpf_repetidos(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'cpf' => '52998224725']);

        $this->assertEqualsCanonicalizing(
            ['email', 'cpf'],
            $this->errors(fn () => $this->validator->register($this->registerData()))
        );
    }

    public function test_login_usa_o_prefixo_form_nos_erros(): void
    {
        $this->assertEqualsCanonicalizing(
            ['form.email', 'form.password'],
            $this->errors(fn () => $this->validator->login([]))
        );
        $this->assertSame(['form.email'], $this->errors(fn () => $this->validator->login(['email' => 'x', 'password' => 'y'])));
        $this->assertSame([], $this->errors(fn () => $this->validator->login(['email' => 'a@a.com', 'password' => 'y', 'remember' => true])));
    }

    public function test_recuperacao_e_redefinicao_de_senha(): void
    {
        $this->assertSame(['email'], $this->errors(fn () => $this->validator->forgotPassword(['email' => 'não-é-email'])));
        $this->assertSame([], $this->errors(fn () => $this->validator->forgotPassword(['email' => 'a@a.com'])));

        $ok = ['token' => 't', 'email' => 'a@a.com', 'password' => 'senha-forte-123', 'password_confirmation' => 'senha-forte-123'];
        $this->assertSame([], $this->errors(fn () => $this->validator->resetPassword($ok)));
        $this->assertSame(['token'], $this->errors(fn () => $this->validator->resetPassword(['token' => ''] + $ok)));
        $this->assertSame(['password'], $this->errors(fn () => $this->validator->resetPassword(['password_confirmation' => 'x'] + $ok)));
    }

    public function test_confirmacao_de_senha_exige_o_campo(): void
    {
        $this->assertSame(['password'], $this->errors(fn () => $this->validator->confirmPassword([])));
        $this->assertSame([], $this->errors(fn () => $this->validator->confirmPassword(['password' => 'x'])));
    }

    public function test_troca_de_senha_exige_a_senha_atual_correta(): void
    {
        $user = User::factory()->create(['password' => Hash::make('senha-atual-123')]);
        $this->actingAs($user);
        $new = ['password' => 'nova-senha-123', 'password_confirmation' => 'nova-senha-123'];

        $this->assertSame([], $this->errors(fn () => $this->validator->updatePassword(['current_password' => 'senha-atual-123'] + $new)));
        $this->assertSame(['current_password'], $this->errors(fn () => $this->validator->updatePassword(['current_password' => 'errada'] + $new)));
        $this->assertSame(['password'], $this->errors(fn () => $this->validator->updatePassword(['current_password' => 'senha-atual-123', 'password' => 'curta', 'password_confirmation' => 'curta'])));
    }

    public function test_exclusao_de_conta_exige_a_senha_atual(): void
    {
        $this->actingAs(User::factory()->create(['password' => Hash::make('senha-atual-123')]));

        $this->assertSame([], $this->errors(fn () => $this->validator->deleteAccount(['password' => 'senha-atual-123'])));
        $this->assertSame(['password'], $this->errors(fn () => $this->validator->deleteAccount(['password' => 'errada'])));
        $this->assertSame(['password'], $this->errors(fn () => $this->validator->deleteAccount([])));
    }

    public function test_perfil_ignora_o_proprio_email_mas_recusa_o_de_outro(): void
    {
        $me = User::factory()->create(['email' => 'eu@example.com']);
        User::factory()->create(['email' => 'outro@example.com']);

        $this->assertSame([], $this->errors(fn () => $this->validator->updateProfile(['name' => 'Eu', 'email' => 'eu@example.com'], $me->id)));
        $this->assertSame(['email'], $this->errors(fn () => $this->validator->updateProfile(['name' => 'Eu', 'email' => 'outro@example.com'], $me->id)));
        $this->assertEqualsCanonicalizing(['name', 'email'], $this->errors(fn () => $this->validator->updateProfile([], $me->id)));
    }
}
