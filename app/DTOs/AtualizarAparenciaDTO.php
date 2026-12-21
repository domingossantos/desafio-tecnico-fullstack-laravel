<?php

namespace App\DTOs;

final readonly class AtualizarAparenciaDTO
{
    public function __construct(
        public int $usuarioId,
        public string $aparencia,
    ) {}
}
