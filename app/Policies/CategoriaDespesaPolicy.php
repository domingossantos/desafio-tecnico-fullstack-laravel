<?php

namespace App\Policies;

use App\Models\CategoriaDespesa;
use App\Models\User;
use App\Repositories\CategoriaDespesaRepository;
use Illuminate\Auth\Access\Response;

class CategoriaDespesaPolicy
{
    public function __construct(
        private readonly CategoriaDespesaRepository $categoriaRepository,
    ) {}

    public function editar(User $usuario, CategoriaDespesa $categoria): Response
    {
        return $this->categoriaRepository->estaEmUso($categoria)
            ? Response::deny('Esta categoria está sendo utilizada em despesas e não pode ser alterada.')
            : Response::allow();
    }

    public function excluir(User $usuario, CategoriaDespesa $categoria): Response
    {
        return $this->categoriaRepository->estaEmUso($categoria)
            ? Response::deny('Esta categoria está sendo utilizada em despesas e não pode ser excluída.')
            : Response::allow();
    }
}
