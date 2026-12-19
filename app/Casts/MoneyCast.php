<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Expõe uma coluna em centavos ("{atributo}_cents") como texto no formato
 * brasileiro ("1.234,56"). Ex.: 'amount' => MoneyCast::class lê e grava
 * a coluna amount_cents. Nenhuma conversão passa por float.
 */
class MoneyCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        $cents = $attributes[$key.'_cents'] ?? null;

        return $cents === null ? null : self::format((int) $cents);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, int|null>
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException('O valor monetário deve ser um texto no formato "1.234,56".');
        }

        return [$key.'_cents' => $value === null ? null : self::parse($value)];
    }

    /**
     * Converte centavos em texto: 123456 => "1.234,56".
     */
    public static function format(int $cents): string
    {
        $sign = $cents < 0 ? '-' : '';
        $cents = abs($cents);

        $reais = strrev(implode('.', str_split(strrev((string) intdiv($cents, 100)), 3)));
        $centavos = str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);

        return "{$sign}{$reais},{$centavos}";
    }

    /**
     * Converte texto em centavos: "R$ 1.234,56" => 123456.
     * Aceita "1234,56", "1.234,56", "1234", "0,5" (50 centavos) e o prefixo "R$".
     */
    public static function parse(string $value): int
    {
        $normalized = preg_replace('/\s+/u', '', str_replace('R$', '', $value));

        if (! preg_match('/^(\d{1,3}(?:\.\d{3})+|\d+)(?:,(\d{1,2}))?$/', $normalized, $matches)) {
            throw new InvalidArgumentException("Valor monetário inválido: \"{$value}\".");
        }

        $reais = str_replace('.', '', $matches[1]);
        $centavos = str_pad($matches[2] ?? '', 2, '0');

        return (int) ($reais.$centavos);
    }
}
