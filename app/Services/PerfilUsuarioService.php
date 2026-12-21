<?php

namespace App\Services;

use App\DTOs\AtualizarPerfilUsuarioDTO;
use App\DTOs\ExcluirContaDTO;
use App\Repositories\UsuarioRepository;

class PerfilUsuarioService
{
    public function __construct(
        private readonly UsuarioRepository $usuarioRepository,
    ) {}

    public function atualizar(AtualizarPerfilUsuarioDTO $dados): void
    {
        $usuario = $this->usuarioRepository->buscarPorId($dados->usuarioId);
        $usuario->name = $dados->nome;
        $usuario->email = $dados->email;

        if ($usuario->isDirty('email')) {
            $usuario->email_verified_at = null;
        }

        $this->usuarioRepository->salvar($usuario);
    }

    public function excluir(ExcluirContaDTO $dados): void
    {
        $this->usuarioRepository->excluirPorId($dados->usuarioId);
    }
}
