<?php

namespace App\Http\Requests;

class AtualizarCategoriaDespesaRequest extends SalvarCategoriaDespesaRequest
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
            ...parent::rules(),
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
