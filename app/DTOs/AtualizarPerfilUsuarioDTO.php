<?php

namespace App\DTOs;

final readonly class AtualizarPerfilUsuarioDTO
{
    public function __construct(
        public int $usuarioId,
        public string $nome,
        public string $email,
    ) {}
}
