<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('visitante precisa autenticar-se para iniciar uma solicitação', function () {
    $this->get(route('solicitacoes.nova'))
        ->assertRedirect(route('login'));
});

test('usuário autenticado pode acessar a identificação da nova solicitação', function () {
    $usuario = User::factory()->make();

    $this->actingAs($usuario)
        ->get(route('solicitacoes.nova'))
        ->assertOk()
        ->assertInertia(fn (Assert $pagina) => $pagina
            ->component('solicitacoes/nova')
            ->where('auth.user.name', $usuario->name)
            ->where('auth.user.email', $usuario->email)
        );
});
