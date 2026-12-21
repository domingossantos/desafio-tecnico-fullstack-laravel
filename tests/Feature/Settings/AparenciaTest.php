<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AparenciaTest extends TestCase
{
    use DatabaseTransactions;

    public function test_aparencia_da_conta_e_restaurada_apos_novo_login(): void
    {
        $usuario = User::factory()->create();

        $this->assertSame('system', $usuario->refresh()->aparencia);

        $this->actingAs($usuario)
            ->patch(route('appearance.update'), ['aparencia' => 'dark'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('appearance.edit'));

        $this->assertSame('dark', $usuario->refresh()->aparencia);

        $this->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();

        $this->withUnencryptedCookie('appearance', 'light')
            ->get(route('login'))
            ->assertOk()
            ->assertViewHas('appearance', 'light');

        $this->post(route('login.store'), [
            'email' => $usuario->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($usuario);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertViewHas('appearance', 'dark')
            ->assertInertia(fn (Assert $pagina) => $pagina
                ->where('auth.user.aparencia', 'dark'));
    }

    public function test_aparencia_invalida_e_rejeitada(): void
    {
        $usuario = User::factory()->create();

        $this->actingAs($usuario)
            ->from(route('appearance.edit'))
            ->patch(route('appearance.update'), ['aparencia' => 'invalida'])
            ->assertSessionHasErrors('aparencia')
            ->assertRedirect(route('appearance.edit'));

        $this->assertSame('system', $usuario->refresh()->aparencia);
    }

    public function test_visitante_nao_pode_alterar_aparencia_de_uma_conta(): void
    {
        $this->patch(route('appearance.update'), ['aparencia' => 'dark'])
            ->assertRedirect(route('login'));
    }
}
