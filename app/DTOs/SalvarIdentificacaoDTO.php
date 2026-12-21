<?php

namespace App\DTOs;

use App\Enums\AcaoIdentificacao;

final readonly class SalvarIdentificacaoDTO
{
    public function __construct(
        public int $usuarioId,
        public string $protocolo,
        public ?string $nomeSolicitante,
        public ?string $cpf,
        public ?string $email,
        public ?string $departamento,
        public ?string $justificativa,
        public AcaoIdentificacao $acao,
    ) {}
}
