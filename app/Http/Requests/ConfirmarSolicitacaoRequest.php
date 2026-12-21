<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmarSolicitacaoRequest extends FormRequest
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
        ];
    }
}
