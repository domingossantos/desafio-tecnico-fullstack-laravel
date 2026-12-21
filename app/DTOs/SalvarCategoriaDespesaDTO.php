<?php

namespace App\DTOs;

final readonly class SalvarCategoriaDespesaDTO
{
    public function __construct(
        public string $nome,
        public ?int $categoriaId = null,
    ) {}
}
