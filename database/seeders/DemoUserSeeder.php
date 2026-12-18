<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DemoUserSeeder extends Seeder
{
    /**
     * Cria (ou atualiza) o usuário fictício usado para demonstração.
     */
    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => 'demo@example.com'],
            ['name' => 'Usuário Demonstração', 'password' => 'password'],
        );

        $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
    }
}
