<?php

namespace App\Concerns;

use App\Rules\CpfValido;

trait RegrasValidacaoIdentificacao
{
    protected function regrasIdentificacao(bool $completa): array
    {
        $obrigatoriedade = $completa ? 'required' : 'nullable';

        return [
            'nome_solicitante' => [$obrigatoriedade, 'string', 'max:255'],
            'cpf' => [$obrigatoriedade, 'bail', new CpfValido],
            'email' => [$obrigatoriedade, 'string', 'email', 'max:255'],
            'departamento' => [$obrigatoriedade, 'string', 'max:255'],
            'justificativa' => [$obrigatoriedade, 'string'],
        ];
    }

    protected function atributosIdentificacao(): array
    {
        return [
            'nome_solicitante' => 'nome do solicitante',
            'cpf' => 'CPF',
            'email' => 'e-mail',
            'departamento' => 'departamento',
            'justificativa' => 'justificativa',
        ];
    }
}
