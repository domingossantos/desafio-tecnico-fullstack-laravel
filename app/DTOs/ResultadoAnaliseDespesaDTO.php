<?php

namespace App\DTOs;

use App\Enums\CodigoMotivoReprovacao;
use App\Enums\ResultadoDespesa;

final readonly class ResultadoAnaliseDespesaDTO
{
    /** @param list<CodigoMotivoReprovacao> $motivos */
    public function __construct(
        public int $despesaId,
        public int $valorCentavos,
        public ResultadoDespesa $resultado,
        public array $motivos,
    ) {}
}
