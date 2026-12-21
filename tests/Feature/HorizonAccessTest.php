<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Painel de filas (Laravel Horizon): só os e-mails de HORIZON_ALLOWED_EMAILS entram. */
class HorizonAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['horizon.allowed_emails' => ['admin@example.com']]);
    }

    public function test_visitante_sem_login_nao_acessa_o_painel(): void
    {
        $this->get('/horizon')->assertForbidden();
    }

    public function test_usuario_comum_nao_acessa_o_painel(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'ana@example.com']))
            ->get('/horizon')->assertForbidden();
    }

    public function test_usuario_comum_nao_acessa_a_api_do_painel(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'ana@example.com']))
            ->getJson('/horizon/api/stats')->assertForbidden();
    }

    public function test_usuario_liberado_por_email_acessa_o_painel(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'admin@example.com']))
            ->get('/horizon')->assertOk()
            ->assertSee('Voltar ao sistema')
            ->assertSee('href="'.url('dashboard').'"', false);
    }

    public function test_lista_vazia_nao_libera_ninguem(): void
    {
        config(['horizon.allowed_emails' => []]);

        $this->actingAs(User::factory()->create(['email' => 'admin@example.com']))
            ->get('/horizon')->assertForbidden();
    }

    public function test_link_do_dashboard_so_aparece_para_quem_tem_acesso(): void
    {
        $this->actingAs(User::factory()->create(['email' => 'ana@example.com']))
            ->get('/dashboard')->assertOk()->assertDontSee('Monitoramento das filas');

        $this->actingAs(User::factory()->create(['email' => 'admin@example.com']))
            ->get('/dashboard')->assertOk()->assertSee('Monitoramento das filas');
    }

    public function test_link_do_menu_so_aparece_para_quem_tem_acesso(): void
    {
        $link = 'href="'.url('horizon').'"';

        $this->actingAs(User::factory()->create(['email' => 'ana@example.com']))
            ->get('/app/departments')->assertOk()->assertDontSee($link, false);

        $this->actingAs(User::factory()->create(['email' => 'admin@example.com']))
            ->get('/app/departments')->assertOk()->assertSee($link, false);
    }
}
