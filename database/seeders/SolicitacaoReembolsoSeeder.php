<?php

namespace Database\Seeders;

use App\DTOs\GerarDadosDemonstracaoDTO;
use App\Models\User;
use App\Services\DadosDemonstracaoService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SolicitacaoReembolsoSeeder extends Seeder
{
    public function __construct(private readonly DadosDemonstracaoService $dadosService) {}

    public function run(): void
    {
        DB::transaction(function (): void {
            $usuario = User::firstOrCreate(
                ['email' => 'demo@example.com'],
                [
                    'name' => 'Usuário Demonstração',
                    'password' => 'demo-password-123',
                    'email_verified_at' => now(),
                ],
            );

            $this->dadosService->gerar(new GerarDadosDemonstracaoDTO($usuario->id));
        });
    }
}
