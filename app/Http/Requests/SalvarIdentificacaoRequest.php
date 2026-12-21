<?php

namespace App\Http\Requests;

use App\Concerns\RegrasValidacaoIdentificacao;
use App\Enums\AcaoIdentificacao;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalvarIdentificacaoRequest extends FormRequest
{
    use RegrasValidacaoIdentificacao;

    protected function prepareForValidation(): void
    {
        $cpf = $this->input('cpf');

        if (is_string($cpf) && preg_match('/^[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2}$/D', $cpf)) {
            $this->merge(['cpf' => str_replace(['.', '-'], '', $cpf)]);
        }
    }

    public function rules(): array
    {
        $completa = in_array($this->input('acao'), [
            AcaoIdentificacao::AVANCAR->value,
            AcaoIdentificacao::REVISAR->value,
        ], true);

        return [
            'acao' => ['required', Rule::enum(AcaoIdentificacao::class)],
            ...$this->regrasIdentificacao($completa),
        ];
    }

    public function attributes(): array
    {
        return $this->atributosIdentificacao();
    }

    public function messages(): array
    {
        return ['acao.enum' => 'Selecione uma ação válida.'];
    }
}
