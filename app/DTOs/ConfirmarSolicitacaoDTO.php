<?php

namespace App\DTOs;

final readonly class ConfirmarSolicitacaoDTO
{
    public function __construct(
        public int $usuarioId,
        public string $protocolo,
    ) {}
}
