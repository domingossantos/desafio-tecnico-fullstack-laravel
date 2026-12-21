<?php

namespace App\DTOs;

final readonly class DespesaDTO
{
    public function __construct(
        public ?int $id,
        public ?int $categoriaId,
        public ?string $descricao,
        public ?string $dataDespesa,
        public ?int $valorCentavos,
        public ?string $numeroComprovante,
        public ?string $observacoes,
    ) {}
}
