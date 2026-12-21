<?php

namespace App\Http\Controllers\Settings;

use App\DTOs\AtualizarAparenciaDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AtualizarAparenciaRequest;
use App\Services\AparenciaService;
use Illuminate\Http\RedirectResponse;

class AparenciaController extends Controller
{
    public function atualizar(AtualizarAparenciaRequest $request, AparenciaService $aparenciaService): RedirectResponse
    {
        $dados = new AtualizarAparenciaDTO(
            usuarioId: $request->user()->id,
            aparencia: $request->validated('aparencia'),
        );

        $aparenciaService->atualizar($dados);

        return to_route('appearance.edit');
    }
}
