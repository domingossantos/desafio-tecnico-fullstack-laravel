<?php

namespace App\DTOs;

final readonly class ProcessarSolicitacaoDTO
{
    public function __construct(
        public int $solicitacaoId,
        public int $cicloProcessamento,
        public ?int $numeroReservaFila = null,
        public ?string $jobUuid = null,
    ) {}
}
