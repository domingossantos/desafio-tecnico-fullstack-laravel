<?php

namespace App\Services;

use App\DTOs\AtualizarSenhaDTO;
use App\Repositories\UsuarioRepository;

class SenhaService
{
    public function __construct(
        private readonly UsuarioRepository $usuarioRepository,
    ) {}

    public function atualizar(AtualizarSenhaDTO $dados): void
    {
        $this->usuarioRepository->atualizarSenha($dados->usuarioId, $dados->senha);
    }
}
