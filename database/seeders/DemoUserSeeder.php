<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoUserSeeder extends Seeder
{
    public const DEMO_EMAIL = 'demo@example.com';

    public const OTHER_EMAIL = 'outro@example.com';

    public const PASSWORD = 'password';

    /**
     * Seed the demo users (fictitious data, idempotent).
     */
    public function run(): void
    {
        $this->ensureUser('Maria Fernanda Lima', self::DEMO_EMAIL);
        $this->ensureUser('João Pedro Almeida', self::OTHER_EMAIL);
    }

    private function ensureUser(string $name, string $email): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);

        $user->name = $name;
        $user->email_verified_at ??= now();

        if (! $user->exists || ! Hash::check(self::PASSWORD, (string) $user->password)) {
            $user->password = self::PASSWORD;
        }

        $user->save();

        return $user;
    }
}
