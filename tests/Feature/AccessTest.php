<?php

namespace Tests\Feature;

use App\Livewire\ReimbursementList;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitante_vai_para_o_login(): void
    {
        $this->get('/solicitacoes')->assertRedirect('/login');
        $this->get('/solicitacoes/nova')->assertRedirect('/login');
    }

    public function test_cadastro_login_e_logout(): void
    {
        $this->post('/cadastro', [
            'name' => 'Teste', 'email' => 'teste@example.com',
            'password' => 'senha-segura', 'password_confirmation' => 'senha-segura',
        ])->assertRedirect('/solicitacoes');
        $this->assertAuthenticated();

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', ['email' => 'teste@example.com', 'password' => 'senha-segura'])
            ->assertRedirect('/solicitacoes');
        $this->assertAuthenticated();
    }

    public function test_outro_usuario_nao_acessa_nem_lista(): void
    {
        $r = Reimbursement::factory()->create();
        $this->actingAs(User::factory()->create());

        $this->get("/solicitacoes/{$r->id}")->assertNotFound();
        $this->get("/solicitacoes/{$r->id}/editar")->assertNotFound();
        Livewire::test(ReimbursementList::class)->assertDontSee($r->protocol);
    }

    public function test_solicitacao_enviada_nao_pode_ser_editada(): void
    {
        $r = Reimbursement::factory()->create();
        $r->forceFill(['status' => 'pending'])->save();

        $this->assertFalse($r->user->can('update', $r));
        $this->actingAs($r->user)->get("/solicitacoes/{$r->id}/editar")
            ->assertRedirect("/solicitacoes/{$r->id}");
    }

    public function test_listagem_filtra_por_situacao_e_periodo(): void
    {
        $user = User::factory()->create();
        $draft = Reimbursement::factory()->for($user)->create();
        $old = Reimbursement::factory()->for($user)->create(['created_at' => '2025-01-15 12:00:00']);
        $old->forceFill(['status' => 'processed'])->save();
        $this->actingAs($user);

        Livewire::test(ReimbursementList::class)
            ->set('status', 'processed')
            ->assertSee($old->protocol)->assertDontSee($draft->protocol)
            ->set('status', '')->set('from', '2025-01-01')->set('to', '2025-01-31')
            ->assertSee($old->protocol)->assertDontSee($draft->protocol);
    }
}
