<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida um CPF com ou sem máscara ("123.456.789-09" ou "12345678909"),
 * conferindo os dois dígitos verificadores.
 */
class Cpf implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isValid($value)) {
            $fail('O :attribute informado é inválido.');
        }
    }

    public static function isValid(string $value): bool
    {
        if (! preg_match('/^(\d{3}\.\d{3}\.\d{3}-\d{2}|\d{11})$/', trim($value))) {
            return false;
        }

        $digits = self::digits($value);

        // Sequências como 111.111.111-11 passam no cálculo, mas não são CPFs válidos.
        if (preg_match('/^(\d)\1{10}$/', $digits)) {
            return false;
        }

        foreach ([9, 10] as $length) {
            $sum = 0;

            for ($i = 0; $i < $length; $i++) {
                $sum += (int) $digits[$i] * ($length + 1 - $i);
            }

            $checkDigit = ($sum * 10) % 11 % 10;

            if ($checkDigit !== (int) $digits[$length]) {
                return false;
            }
        }

        return true;
    }

    /**
     * Remove a máscara: "123.456.789-09" => "12345678909".
     */
    public static function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value);
    }

    /**
     * Aplica a máscara: "12345678909" => "123.456.789-09".
     */
    public static function format(string $digits): string
    {
        return preg_replace('/^(\d{3})(\d{3})(\d{3})(\d{2})$/', '$1.$2.$3-$4', $digits);
    }
}
