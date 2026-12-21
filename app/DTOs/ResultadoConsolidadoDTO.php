<?php

namespace App\DTOs;

final readonly class ResultadoConsolidadoDTO
{
    public function __construct(
        public int $totalSolicitadoCentavos,
        public int $totalAprovadoCentavos,
        public int $totalReprovadoCentavos,
        public int $quantidadeAprovada,
        public int $quantidadeReprovada,
    ) {}
}
