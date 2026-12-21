<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\ReimbursementRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Telas (Blade). Os dados chegam por fetch; aqui testamos o que o servidor decide:
 * quem pode abrir cada tela e o que ela recebe.
 */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Ana Souza', 'cpf' => '52998224725']);
    }

    private function draft(?User $owner = null, string $status = 'draft'): ReimbursementRequest
    {
        $request = ReimbursementRequest::create(['user_id' => ($owner ?? $this->user)->id]);
        $request->forceFill(['status' => $status])->save();

        return $request;
    }

    public function test_telas_exigem_login(): void
    {
        $request = $this->draft();

        foreach (['/app/departments', '/app/reimbursements', '/app/reimbursements/new',
            "/app/reimbursements/{$request->id}", "/app/reimbursements/{$request->id}/wizard"] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_abre_as_telas_principais(): void
    {
        $this->actingAs($this->user);
        $request = $this->draft();

        $this->get('/app/departments')->assertOk()->assertSee('departmentsPage', false);
        $this->get('/app/reimbursements')->assertOk()->assertSee('reimbursementsPage', false);
        $this->get('/app/reimbursements/new')->assertOk()->assertSee('wizardPage', false);
        $this->get("/app/reimbursements/{$request->id}/wizard")->assertOk();
        $this->get("/app/reimbursements/{$request->id}")->assertOk()->assertSee('detailsPage', false);
    }

    public function test_wizard_mostra_dados_do_usuario_com_cpf_mascarado(): void
    {
        $this->actingAs($this->user);

        $html = $this->get('/app/reimbursements/new')->assertOk()->getContent();

        $this->assertStringContainsString('Ana Souza', $html);
        $this->assertStringContainsString('***.***.247-25', $html);
        $this->assertStringNotContainsString('52998224725', $html, 'CPF completo não vai para a tela');
        $this->assertStringNotContainsString('529.982.247-25', $html);
    }

    public function test_rascunho_de_outro_usuario_da_404_nas_telas(): void
    {
        $other = $this->draft(User::factory()->create());
        $this->actingAs($this->user);

        $this->get("/app/reimbursements/{$other->id}/wizard")->assertNotFound();
        $this->get("/app/reimbursements/{$other->id}")->assertNotFound();
    }

    public function test_wizard_de_solicitacao_ja_enviada_redireciona_para_os_detalhes(): void
    {
        $this->actingAs($this->user);

        foreach (['pending', 'processing', 'processed', 'failed'] as $status) {
            $request = $this->draft(null, $status);
            $this->get("/app/reimbursements/{$request->id}/wizard")->assertRedirect("/app/reimbursements/{$request->id}");
        }
    }

    public function test_telas_inexistentes_dao_404(): void
    {
        $this->actingAs($this->user);

        $this->get('/app/reimbursements/9999')->assertNotFound();
        $this->get('/app/reimbursements/9999/wizard')->assertNotFound();
    }

    public function test_dashboard_e_navegacao_levam_as_telas(): void
    {
        $this->actingAs($this->user);

        $this->get('/dashboard')->assertOk()
            ->assertSee(route('pages.wizard.new'), false)
            ->assertSee(route('pages.reimbursements'), false)
            ->assertSee(route('pages.departments'), false);
    }

    public function test_listagens_tem_ordem_estavel_para_paginar(): void
    {
        $this->actingAs($this->user);
        $first = $this->draft();
        $second = $this->draft();
        $third = $this->draft();
        Department::create(['name' => 'Zeta']);
        Department::create(['name' => 'Alfa']);

        $this->getJson('/reimbursements?perPage=10')->assertOk()
            ->assertJsonPath('data.0.id', $third->id)
            ->assertJsonPath('data.1.id', $second->id)
            ->assertJsonPath('data.2.id', $first->id);

        $this->getJson('/departments?perPage=10')->assertOk()
            ->assertJsonPath('data.0.name', 'Alfa')
            ->assertJsonPath('data.1.name', 'Zeta');
    }

    public function test_departamentos_aparecem_na_listagem_json_usada_pela_tela(): void
    {
        $this->actingAs($this->user);
        Department::create(['name' => 'TI']);

        $this->getJson('/departments?perPage=8')->assertOk()->assertJsonPath('data.0.name', 'TI')->assertJsonPath('total', 1);
    }
}
