<?php

namespace App\Rules;

use App\Casts\MoneyCast;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

class Money implements ValidationRule
{
    /**
     * Limite máximo seguro em centavos: R$ 1.000.000.000,00.
     *
     * Cabe folgadamente em bigint (PHP_INT_MAX é ~9,22e18) e evita valores
     * fora da faixa esperada pelo domínio.
     */
    public const MAX_CENTS = 100_000_000_000;

    public const MAX_FORMATTED = '1.000.000.000,00';

    /**
     * Executa também para valores vazios/nulos, rejeitando-os explicitamente.
     */
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('O campo :attribute deve estar no formato 1.234,56.');

            return;
        }

        // Rejeita ponto de milhar sem vírgula decimal (ex.: "10.999"), que é
        // ambíguo com um decimal americano de três casas.
        if (str_contains($value, '.') && ! str_contains($value, ',')) {
            $fail('O campo :attribute deve estar no formato 1.234,56.');

            return;
        }

        try {
            $cents = MoneyCast::parse($value);
        } catch (InvalidArgumentException $exception) {
            if (str_starts_with($exception->getMessage(), 'Valor monetário excede o limite permitido')) {
                $fail('O campo :attribute não pode ultrapassar R$ '.self::MAX_FORMATTED.'.');

                return;
            }

            $fail('O campo :attribute deve estar no formato 1.234,56.');

            return;
        }

        if ($cents <= 0) {
            $fail('O campo :attribute deve ser maior que zero.');

            return;
        }

        if ($cents > self::MAX_CENTS) {
            $fail('O campo :attribute não pode ultrapassar R$ '.self::MAX_FORMATTED.'.');
        }
    }
}
