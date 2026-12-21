<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class GerarDadosDemonstracaoRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'confirmacao' => ['required', 'accepted'],
            'usuario_id' => ['prohibited'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirmacao.required' => 'Confirme a geração dos dados fictícios.',
            'confirmacao.accepted' => 'Confirme a geração dos dados fictícios.',
            'usuario_id.prohibited' => 'Os dados fictícios são gerados para o usuário autenticado.',
        ];
    }
}
