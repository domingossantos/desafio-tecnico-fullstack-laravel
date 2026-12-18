<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    /**
     * Cria (ou atualiza) os usuários fictícios usados para demonstração.
     * O segundo usuário serve para conferir que um não vê as solicitações do outro.
     */
    public function run(): void
    {
        $this->user('demo@example.com', 'Usuário Demonstração');
        $this->user('outro@example.com', 'Outra Pessoa Demonstração');
    }

    private function user(string $email, string $name): void
    {
        $user = User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'password' => 'password'],
        );

        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
    }
}
