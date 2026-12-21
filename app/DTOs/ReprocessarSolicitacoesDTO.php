<?php

namespace App\DTOs;

final readonly class ReprocessarSolicitacoesDTO
{
    /** @param list<ReprocessarSolicitacaoDTO> $solicitacoes */
    public function __construct(
        public array $solicitacoes,
    ) {}
}
