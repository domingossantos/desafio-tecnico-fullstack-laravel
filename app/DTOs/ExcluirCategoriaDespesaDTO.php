<?php

namespace App\DTOs;

final readonly class ExcluirCategoriaDespesaDTO
{
    public function __construct(
        public int $categoriaId,
    ) {}
}
