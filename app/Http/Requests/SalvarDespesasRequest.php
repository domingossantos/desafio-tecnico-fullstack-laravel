<?php

namespace App\Http\Requests;

use App\Concerns\RegrasValidacaoDespesas;
use App\Enums\AcaoDespesas;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalvarDespesasRequest extends FormRequest
{
    use RegrasValidacaoDespesas;

    public function rules(): array
    {
        return [
            'acao' => ['required', Rule::enum(AcaoDespesas::class)],
            ...$this->regrasDespesas($this->input('acao') === AcaoDespesas::AVANCAR->value),
        ];
    }

    public function attributes(): array
    {
        return [
            'acao' => 'ação',
            ...$this->atributosDespesas(),
        ];
    }

    public function messages(): array
    {
        return [
            'acao.enum' => 'Selecione uma ação válida.',
            ...$this->mensagensDespesas(),
        ];
    }
}
