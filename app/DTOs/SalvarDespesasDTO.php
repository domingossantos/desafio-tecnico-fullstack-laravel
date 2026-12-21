<?php

namespace App\DTOs;

use App\Enums\AcaoDespesas;

final readonly class SalvarDespesasDTO
{
    /** @param list<DespesaDTO> $despesas */
    public function __construct(
        public int $usuarioId,
        public string $protocolo,
        public AcaoDespesas $acao,
        public array $despesas,
    ) {}
}
