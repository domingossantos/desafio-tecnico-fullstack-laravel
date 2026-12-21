<?php

namespace App\Services;

use App\DTOs\ExcluirCategoriaDespesaDTO;
use App\DTOs\SalvarCategoriaDespesaDTO;
use App\Models\CategoriaDespesa;
use App\Repositories\CategoriaDespesaRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CategoriaDespesaService
{
    public function __construct(
        private readonly CategoriaDespesaRepository $categoriaRepository,
    ) {}

    /** @return list<array{id: int, nome: string, em_uso: bool}> */
    public function listar(): array
    {
        return $this->categoriaRepository->listar();
    }

    public function salvar(SalvarCategoriaDespesaDTO $dados): void
    {
        try {
            DB::transaction(function () use ($dados): void {
                if ($dados->categoriaId === null) {
                    $this->categoriaRepository->criar($dados->nome);

                    return;
                }

                $categoria = $this->categoriaRepository->buscarParaEdicao($dados->categoriaId);

                $this->autorizarAlteracao('editar', $categoria);

                $this->categoriaRepository->atualizarNome($categoria, $dados->nome);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'nome' => 'Já existe uma categoria com esse nome.',
            ]);
        }
    }

    public function excluir(ExcluirCategoriaDespesaDTO $dados): void
    {
        DB::transaction(function () use ($dados): void {
            $categoria = $this->categoriaRepository->buscarParaEdicao($dados->categoriaId);

            $this->autorizarAlteracao('excluir', $categoria);

            $this->categoriaRepository->excluir($categoria);
        });
    }

    private function autorizarAlteracao(string $acao, CategoriaDespesa $categoria): void
    {
        $autorizacao = Gate::inspect($acao, $categoria);

        if ($autorizacao->denied()) {
            throw ValidationException::withMessages([
                'categoria' => $autorizacao->message(),
            ]);
        }
    }
}
