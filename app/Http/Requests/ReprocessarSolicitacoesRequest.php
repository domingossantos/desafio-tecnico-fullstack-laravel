<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReprocessarSolicitacoesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'solicitacoes' => ['required', 'array', 'list', 'max:15'],
            'solicitacoes.*' => ['required', 'array:protocolo,ciclo_processamento'],
            'solicitacoes.*.protocolo' => ['bail', 'required', 'string', 'ulid', 'distinct:ignore_case'],
            'solicitacoes.*.ciclo_processamento' => ['required', 'integer', 'min:1'],
        ];
    }

    public function attributes(): array
    {
        return [
            'solicitacoes' => 'solicitações',
            'solicitacoes.*' => 'solicitação',
            'solicitacoes.*.protocolo' => 'protocolo',
            'solicitacoes.*.ciclo_processamento' => 'ciclo de processamento',
        ];
    }

    public function messages(): array
    {
        return [
            'solicitacoes.required' => 'Selecione ao menos uma solicitação para reprocessar.',
            'solicitacoes.max' => 'Selecione até 15 solicitações por vez.',
            'solicitacoes.*.protocolo.distinct' => 'Cada solicitação pode ser selecionada apenas uma vez.',
        ];
    }
}
