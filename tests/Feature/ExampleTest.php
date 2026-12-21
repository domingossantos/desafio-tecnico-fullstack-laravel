<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_a_rota_raiz_redireciona_para_o_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_tela_de_login_tem_link_para_criar_conta(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Ainda não tem conta?')
            ->assertSee(route('register'), false);
    }
}
