<?php

namespace App\Rules;

use App\Casts\MoneyCast;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

/**
 * Valor em reais no formato brasileiro ("1.234,56"), positivo e com até duas casas.
 */
class Money implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $cents = is_string($value) ? MoneyCast::parse($value) : throw new InvalidArgumentException;
        } catch (InvalidArgumentException) {
            $fail('O campo :attribute deve estar no formato 1.234,56.');

            return;
        }

        if ($cents <= 0) {
            $fail('O campo :attribute deve ser maior que zero.');
        }
    }
}
