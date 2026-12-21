<?php

namespace App\DTOs;

use App\Enums\SituacaoSolicitacao;

final readonly class ListarSolicitacoesDTO
{
    public function __construct(
        public int $usuarioId,
        public ?SituacaoSolicitacao $situacao,
        public ?string $inicio,
        public ?string $fim,
        public int $pagina,
        public ?string $protocolo = null,
        public ?string $nomeSolicitante = null,
    ) {}
}
