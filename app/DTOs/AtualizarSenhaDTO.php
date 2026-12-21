<?php

namespace App\DTOs;

final readonly class AtualizarSenhaDTO
{
    public function __construct(
        public int $usuarioId,
        public string $senha,
    ) {}
}
