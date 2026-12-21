<?php

namespace App\DTOs;

final readonly class ConsultarSolicitacaoDTO
{
    public function __construct(
        public int $usuarioId,
        public string $protocolo,
    ) {}
}
