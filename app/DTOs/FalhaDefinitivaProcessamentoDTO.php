<?php

namespace App\DTOs;

final readonly class FalhaDefinitivaProcessamentoDTO
{
    public function __construct(
        public int $solicitacaoId,
        public int $cicloProcessamento,
        public string $erro,
        public ?int $numeroReservaFila = null,
        public ?string $jobUuid = null,
    ) {}
}
