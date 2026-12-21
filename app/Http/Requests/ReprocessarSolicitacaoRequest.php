<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReprocessarSolicitacaoRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'protocolo' => $this->route('protocolo'),
        ]);
    }

    public function rules(): array
    {
        return [
            'protocolo' => ['required', 'string', 'ulid'],
            'ciclo_processamento' => ['required', 'integer', 'min:1'],
            'retornar_aos_detalhes' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'ciclo_processamento' => 'ciclo de processamento',
            'retornar_aos_detalhes' => 'retorno aos detalhes',
        ];
    }
}
