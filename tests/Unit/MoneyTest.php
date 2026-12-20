<?php

use App\Casts\MoneyCast;
use App\Rules\Money;
use Illuminate\Support\Facades\Validator;

test('regra Money aceita valores monetários brasileiros positivos', function (string $value, int $expectedCents) {
    $validator = Validator::make(
        ['valor' => $value],
        ['valor' => [new Money]],
    );

    expect($validator->passes())->toBeTrue()
        ->and(MoneyCast::parse($value))->toBe($expectedCents);
})->with([
    'valor simples' => ['150,00', 15000],
    'milhar' => ['1.234,56', 123456],
    'prefixo R$' => ['R$ 1.234,56', 123456],
    'menor valor positivo' => ['0,59', 59],
    'valor alto' => ['50000,00', 5000000],
    'inteiro sem decimais' => ['150', 15000],
    'espaços nas bordas' => ['  R$ 150,00  ', 15000],
    'limite máximo seguro' => [Money::MAX_FORMATTED, Money::MAX_CENTS],
]);

test('regra Money rejeita valores inválidos com mensagem pt-BR', function (mixed $value, string $message) {
    $validator = Validator::make(
        ['valor' => $value],
        ['valor' => [new Money]],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('valor'))->toBe($message);
})->with([
    'zero com centavos' => ['0,00', 'O campo valor deve ser maior que zero.'],
    'zero inteiro' => ['0', 'O campo valor deve ser maior que zero.'],
    'negativo' => ['-700,00', 'O campo valor deve ser maior que zero.'],
    'negativo pequeno' => ['-0,01', 'O campo valor deve ser maior que zero.'],
    'três casas com ponto' => ['10.999', 'O campo valor deve estar no formato 1.234,56.'],
    'três casas com vírgula' => ['10,999', 'O campo valor deve estar no formato 1.234,56.'],
    'texto' => ['abc', 'O campo valor deve estar no formato 1.234,56.'],
    'formato americano' => ['1,234.56', 'O campo valor deve estar no formato 1.234,56.'],
    'ponto decimal' => ['12.34', 'O campo valor deve estar no formato 1.234,56.'],
    'agrupamento inválido' => ['1.23,45', 'O campo valor deve estar no formato 1.234,56.'],
    'espaço no meio' => ['1 234,56', 'O campo valor deve estar no formato 1.234,56.'],
    'float' => [12.34, 'O campo valor deve estar no formato 1.234,56.'],
    'inteiro php' => [150, 'O campo valor deve estar no formato 1.234,56.'],
    'booleano' => [true, 'O campo valor deve estar no formato 1.234,56.'],
    'array' => [['150,00'], 'O campo valor deve estar no formato 1.234,56.'],
    'nulo' => [null, 'O campo valor deve estar no formato 1.234,56.'],
    'vazio' => ['', 'O campo valor deve estar no formato 1.234,56.'],
    'somente espaços' => ['   ', 'O campo valor deve estar no formato 1.234,56.'],
    'acima do limite' => ['1.000.000.000,01', 'O campo valor não pode ultrapassar R$ 1.000.000.000,00.'],
    'muito acima do limite' => ['2.000.000.000,00', 'O campo valor não pode ultrapassar R$ 1.000.000.000,00.'],
    'acima do bigint' => ['92.233.720.368.547.758,08', 'O campo valor não pode ultrapassar R$ 1.000.000.000,00.'],
    'texto contendo frase de limite' => ['excede o limite permitido', 'O campo valor deve estar no formato 1.234,56.'],
]);

test('limite máximo da regra Money é R$ 1.000.000.000,00 em centavos inteiros', function () {
    expect(Money::MAX_CENTS)->toBe(100_000_000_000)
        ->and(MoneyCast::parse(Money::MAX_FORMATTED))->toBe(Money::MAX_CENTS)
        ->and(MoneyCast::format(Money::MAX_CENTS))->toBe(Money::MAX_FORMATTED);
});
