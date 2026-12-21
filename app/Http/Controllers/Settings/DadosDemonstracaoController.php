<?php

namespace App\Http\Controllers\Settings;

use App\DTOs\GerarDadosDemonstracaoDTO;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\GerarDadosDemonstracaoRequest;
use App\Services\DadosDemonstracaoService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DadosDemonstracaoController extends Controller
{
    public function __construct(private readonly DadosDemonstracaoService $dadosService) {}

    public function editar(): Response
    {
        return Inertia::render('settings/dados-demonstracao');
    }

    public function gerar(GerarDadosDemonstracaoRequest $request): RedirectResponse
    {
        $quantidade = $this->dadosService->gerar(new GerarDadosDemonstracaoDTO($request->user()->id));

        $mensagem = match ($quantidade) {
            0 => 'Os dados de demonstração já estão disponíveis na sua conta.',
            1 => 'Uma solicitação fictícia foi criada na sua conta.',
            default => "{$quantidade} solicitações fictícias foram criadas na sua conta.",
        };

        return to_route('dashboard')->with('mensagem_confirmacao', $mensagem);
    }
}
