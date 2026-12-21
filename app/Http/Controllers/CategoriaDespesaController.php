<?php

namespace App\Http\Controllers;

use App\DTOs\ExcluirCategoriaDespesaDTO;
use App\DTOs\SalvarCategoriaDespesaDTO;
use App\Http\Requests\AtualizarCategoriaDespesaRequest;
use App\Http\Requests\ExcluirCategoriaDespesaRequest;
use App\Http\Requests\SalvarCategoriaDespesaRequest;
use App\Services\CategoriaDespesaService;
use Illuminate\Http\RedirectResponse;

class CategoriaDespesaController extends Controller
{
    public function __construct(
        private readonly CategoriaDespesaService $categoriaService,
    ) {}

    public function cadastrar(SalvarCategoriaDespesaRequest $request): RedirectResponse
    {
        $this->categoriaService->salvar(new SalvarCategoriaDespesaDTO(
            nome: $request->validated('nome'),
        ));

        return back();
    }

    public function atualizar(AtualizarCategoriaDespesaRequest $request): RedirectResponse
    {
        $this->categoriaService->salvar(new SalvarCategoriaDespesaDTO(
            nome: $request->validated('nome'),
            categoriaId: (int) $request->validated('categoria_id'),
        ));

        return back();
    }

    public function excluir(ExcluirCategoriaDespesaRequest $request): RedirectResponse
    {
        $this->categoriaService->excluir(new ExcluirCategoriaDespesaDTO(
            categoriaId: (int) $request->validated('categoria_id'),
        ));

        return back();
    }
}
