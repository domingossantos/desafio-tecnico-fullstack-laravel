<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CpfValido implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! preg_match('/^[0-9]{11}$/D', $value) || preg_match('/^(\d)\1{10}$/D', $value)) {
            $fail('Informe um CPF válido.');

            return;
        }

        for ($posicao = 9; $posicao <= 10; $posicao++) {
            $soma = 0;

            for ($indice = 0; $indice < $posicao; $indice++) {
                $soma += (int) $value[$indice] * ($posicao + 1 - $indice);
            }

            $digito = (($soma * 10) % 11) % 10;

            if ((int) $value[$posicao] !== $digito) {
                $fail('Informe um CPF válido.');

                return;
            }
        }
    }
}
