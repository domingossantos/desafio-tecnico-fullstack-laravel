<?php

namespace Database\Seeders;

use App\Models\Expense;
use App\Models\Reimbursement;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::firstOrCreate(
            ['email' => 'demo@example.com'],
            ['name' => 'Usuário Demonstração', 'password' => 'password'],
        );

        if ($user->reimbursements()->exists()) {
            return;
        }

        $draft = Reimbursement::factory()->for($user)->create();
        Expense::factory()->count(2)->for($draft)->create();
        $draft->forceFill(['total_cents' => $draft->expenses()->sum('amount_cents'), 'current_step' => 2])->save();
    }
}
