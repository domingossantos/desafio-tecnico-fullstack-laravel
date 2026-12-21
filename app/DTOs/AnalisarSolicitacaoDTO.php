<?php

namespace App\DTOs;

final readonly class AnalisarSolicitacaoDTO
{
    /**
     * @param  string  $dataReferencia  Data civil no formato Y-m-d, definida no início da tentativa.
     */
    public function __construct(
        public int $solicitacaoId,
        public string $dataReferencia,
    ) {}
}
