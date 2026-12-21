<?php

namespace App\Services;

use App\DTOs\AtualizarAparenciaDTO;
use App\Repositories\UsuarioRepository;

class AparenciaService
{
    public function __construct(
        private readonly UsuarioRepository $usuarioRepository,
    ) {}

    public function atualizar(AtualizarAparenciaDTO $dados): void
    {
        $this->usuarioRepository->atualizarAparencia($dados->usuarioId, $dados->aparencia);
    }
}
