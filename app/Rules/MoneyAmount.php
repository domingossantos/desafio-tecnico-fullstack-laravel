<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MoneyAmount implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $cents = is_string($value) ? Money::toCents($value) : null;

        if ($cents === null || $cents <= 0) {
            $fail('Informe um valor positivo com até duas casas decimais.');
        }
    }
}
