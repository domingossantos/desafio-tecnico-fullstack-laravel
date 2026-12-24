<?php

namespace App\Support;

use InvalidArgumentException;

/** Valores monetários são inteiros em centavos; nunca passam por float. */
final class Money
{
    /** Aceita "1234", "1234,5", "1234.56" e "1.234,56". */
    public static function toCents(?string $value): ?int
    {
        $value = trim((string) $value);

        if (preg_match('/^\d{1,3}(\.\d{3})+,\d{1,2}$/', $value)) {
            $value = str_replace('.', '', $value);
        }

        if (! preg_match('/^(\d{1,9})(?:[.,](\d{1,2}))?$/', $value, $m)) {
            return null;
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    public static function format(?int $cents): string
    {
        if ($cents === null) {
            return '—';
        }

        if ($cents < 0) {
            throw new InvalidArgumentException('Valor negativo.');
        }

        $integer = number_format(intdiv($cents, 100), 0, '', '.');

        return sprintf('R$ %s,%02d', $integer, $cents % 100);
    }

    public static function toInput(?int $cents): string
    {
        return $cents === null ? '' : sprintf('%d,%02d', intdiv($cents, 100), $cents % 100);
    }
}
