<?php

namespace App\DTOs;

final readonly class ReprocessarSolicitacaoDTO
{
    public function __construct(
        public int $usuarioId,
        public string $protocolo,
        public int $cicloEsperado,
    ) {}
}
