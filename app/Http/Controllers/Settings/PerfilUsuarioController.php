<?php

namespace App\Http\Controllers\Settings;

use App\DTOs\AtualizarPerfilUsuarioDTO;
use App\DTOs\ExcluirContaDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AtualizarPerfilUsuarioRequest;
use App\Http\Requests\Settings\ExcluirContaRequest;
use App\Services\PerfilUsuarioService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class PerfilUsuarioController extends Controller
{
    public function editar(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function atualizar(AtualizarPerfilUsuarioRequest $request, PerfilUsuarioService $perfilUsuarioService): RedirectResponse
    {
        $dados = new AtualizarPerfilUsuarioDTO(
            usuarioId: $request->user()->id,
            nome: $request->validated('name'),
            email: $request->validated('email'),
        );

        $perfilUsuarioService->atualizar($dados);

        return to_route('profile.edit');
    }

    public function excluir(ExcluirContaRequest $request, PerfilUsuarioService $perfilUsuarioService): RedirectResponse
    {
        $dados = new ExcluirContaDTO(usuarioId: $request->user()->id);

        Auth::logout();

        $perfilUsuarioService->excluir($dados);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
