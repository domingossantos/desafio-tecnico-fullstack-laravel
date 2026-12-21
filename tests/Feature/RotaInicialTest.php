<?php

namespace Tests\Feature;

use Tests\TestCase;

class RotaInicialTest extends TestCase
{
    public function test_pagina_inicial_redireciona_para_login(): void
    {
        $response = $this->get(route('home'));

        $response->assertRedirect(route('login'));
    }
}
