<?php

namespace App\Http\Controllers\Settings;

use App\DTOs\AtualizarSenhaDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AtualizarSenhaRequest;
use App\Services\SenhaService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function editar(): Response
    {
        return Inertia::render('settings/password');
    }

    public function atualizar(AtualizarSenhaRequest $request, SenhaService $senhaService): RedirectResponse
    {
        $dados = new AtualizarSenhaDTO(
            usuarioId: $request->user()->id,
            senha: $request->validated('password'),
        );

        $senhaService->atualizar($dados);

        return back();
    }
}
