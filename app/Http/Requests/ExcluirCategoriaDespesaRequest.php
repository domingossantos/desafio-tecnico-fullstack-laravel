<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ExcluirCategoriaDespesaRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'categoria_id' => $this->route('categoria'),
        ]);
    }

    public function rules(): array
    {
        return [
            'categoria_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'categoria_id.required' => 'Informe o identificador da categoria.',
            'categoria_id.integer' => 'Informe um identificador de categoria válido.',
            'categoria_id.min' => 'Informe um identificador de categoria válido.',
        ];
    }
}
