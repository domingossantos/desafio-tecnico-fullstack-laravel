<?php

namespace App\Repositories;

use App\Models\User;

class UsuarioRepository
{
    public function buscarPorId(int $usuarioId): User
    {
        return User::findOrFail($usuarioId);
    }

    public function salvar(User $usuario): void
    {
        $usuario->save();
    }

    public function atualizarAparencia(int $usuarioId, string $aparencia): void
    {
        $usuario = $this->buscarPorId($usuarioId);
        $usuario->aparencia = $aparencia;
        $this->salvar($usuario);
    }

    public function atualizarSenha(int $usuarioId, string $senha): void
    {
        $usuario = $this->buscarPorId($usuarioId);
        $usuario->password = $senha;
        $this->salvar($usuario);
    }

    public function excluirPorId(int $usuarioId): void
    {
        $this->buscarPorId($usuarioId)->delete();
    }
}
