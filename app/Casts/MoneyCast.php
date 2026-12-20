<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Converte texto monetário no formato brasileiro (ex.: "1.234,56", "R$ 150,00")
 * para centavos inteiros em coluna *_cents, usando somente operações inteiras.
 *
 * @implements CastsAttributes<string|null, string|int|null>
 */
class MoneyCast implements CastsAttributes
{
    /**
     * Converte texto no formato brasileiro em centavos inteiros.
     *
     * Formatos aceitos: "150,00", "1.234,56", "1234", "150,5", "R$ 1.234,56",
     * "r$1.234,56" e sinal negativo opcional ("-700,00", "-R$ 700,00").
     *
     * @throws InvalidArgumentException quando o valor não é um texto monetário válido ou excede o bigint
     */
    public static function parse(mixed $value): int
    {
        if (! is_string($value)) {
            throw new InvalidArgumentException('O valor monetário deve ser informado como texto no formato brasileiro.');
        }

        $normalized = trim($value);

        // Remove o prefixo opcional R$ (maiúsculo ou minúsculo), inclusive com espaços/NBSP ao redor.
        $normalized = preg_replace('/^r\$\s*/iu', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $normalized) ?? $normalized;

        $negative = false;

        if (str_starts_with($normalized, '-')) {
            $negative = true;
            $normalized = substr($normalized, 1);
        } elseif (str_starts_with($normalized, '+')) {
            $normalized = substr($normalized, 1);
        }

        $normalized = preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/^r\$\s*/iu', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u', '', $normalized) ?? $normalized;

        if ($normalized === '' || ! preg_match('/^(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/', $normalized)) {
            throw new InvalidArgumentException("Valor monetário inválido: [{$value}].");
        }

        [$reais, $decimals] = array_pad(explode(',', $normalized, 2), 2, '');

        $reaisDigits = ltrim(str_replace('.', '', $reais), '0');
        $reaisDigits = $reaisDigits === '' ? '0' : $reaisDigits;
        $decimals = str_pad($decimals, 2, '0');

        $centsDigits = ltrim($reaisDigits.$decimals, '0');
        $centsDigits = $centsDigits === '' ? '0' : $centsDigits;

        $maxDigits = (string) PHP_INT_MAX;

        if (strlen($centsDigits) > strlen($maxDigits)
            || (strlen($centsDigits) === strlen($maxDigits) && strcmp($centsDigits, $maxDigits) > 0)) {
            throw new InvalidArgumentException("Valor monetário excede o limite permitido: [{$value}].");
        }

        $cents = (int) $centsDigits;

        return $negative ? -$cents : $cents;
    }

    /**
     * Formata centavos inteiros no formato brasileiro (sem prefixo R$).
     */
    public static function format(int $cents): string
    {
        $negative = $cents < 0;
        $digits = ltrim((string) $cents, '-');
        $digits = str_pad($digits, 3, '0', STR_PAD_LEFT);

        $reais = substr($digits, 0, -2);
        $decimals = substr($digits, -2);

        $reais = ltrim($reais, '0');
        $reais = $reais === '' ? '0' : $reais;

        $grouped = strrev(implode('.', str_split(strrev($reais), 3)));

        return ($negative ? '-' : '').$grouped.','.$decimals;
    }

    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        $centsKey = self::centsKey($key);

        if (! array_key_exists($centsKey, $attributes) || $attributes[$centsKey] === null) {
            return null;
        }

        return self::format((int) $attributes[$centsKey]);
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        $centsKey = self::centsKey($key);

        if ($value === null) {
            return [$centsKey => null];
        }

        return [$centsKey => self::parse($value)];
    }

    public static function centsKey(string $key): string
    {
        return Str::snake($key).'_cents';
    }
}
