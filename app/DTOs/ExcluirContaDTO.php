<?php

namespace App\DTOs;

final readonly class ExcluirContaDTO
{
    public function __construct(
        public int $usuarioId,
    ) {}
}
