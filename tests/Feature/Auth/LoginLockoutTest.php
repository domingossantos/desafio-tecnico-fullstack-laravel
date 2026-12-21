<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Volt\Volt;
use Tests\TestCase;

class LoginLockoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_credencial_errada_mostra_erro_no_campo_email_sem_autenticar(): void
    {
        $user = User::factory()->create();

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'senha-errada')
            ->call('login')
            ->assertHasErrors(['form.email']);

        $this->assertGuest();
    }

    public function test_campos_vazios_geram_erro_de_validacao(): void
    {
        Volt::test('pages.auth.login')
            ->call('login')
            ->assertHasErrors(['form.email' => 'required', 'form.password' => 'required']);
    }

    public function test_bloqueia_apos_cinco_tentativas_mesmo_com_a_senha_certa(): void
    {
        $user = User::factory()->create();
        $component = Volt::test('pages.auth.login')->set('form.email', $user->email);

        foreach (range(1, 5) as $i) {
            $component->set('form.password', 'errada')->call('login')->assertHasErrors(['form.email']);
        }

        $component->set('form.password', 'password')->call('login')->assertHasErrors(['form.email']);
        $this->assertGuest();
    }

    public function test_login_correto_continua_funcionando(): void
    {
        $user = User::factory()->create();

        Volt::test('pages.auth.login')
            ->set('form.email', $user->email)
            ->set('form.password', 'password')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticated();
    }
}
