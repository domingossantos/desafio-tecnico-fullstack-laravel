<?php

use App\Casts\MoneyCast;
use InvalidArgumentException;

test('formata centavos no padrão brasileiro', function (int $cents, string $expected) {
    expect(MoneyCast::format($cents))->toBe($expected);
})->with([
    'zero' => [0, '0,00'],
    'centavos' => [5, '0,05'],
    'um real' => [100, '1,00'],
    'centavos com milhar' => [123456, '1.234,56'],
    'milhões' => [123456789, '1.234.567,89'],
    'negativo' => [-70000, '-700,00'],
    'negativo com centavos' => [-5, '-0,05'],
    'maior bigint' => [PHP_INT_MAX, '92.233.720.368.547.758,07'],
]);

test('interpreta texto brasileiro em centavos inteiros', function (string $input, int $expected) {
    expect(MoneyCast::parse($input))->toBe($expected);
})->with([
    'inteiro com centavos' => ['150,00', 15000],
    'milhar com centavos' => ['1.234,56', 123456],
    'milhões' => ['1.234.567,89', 123456789],
    'sem centavos decimais' => ['150', 15000],
    'uma casa decimal' => ['150,5', 15050],
    'prefixo R$' => ['R$ 1.234,56', 123456],
    'prefixo R$ sem espaço' => ['R$1.234,56', 123456],
    'prefixo r$ minúsculo com espaços' => ['   r$ 150,00  ', 15000],
    'zero' => ['0', 0],
    'zero com centavos' => ['0,00', 0],
    'um centavo' => ['0,01', 1],
    'ponto como milhar sem centavos' => ['1.234', 123400],
    'negativo' => ['-700,00', -70000],
    'negativo com prefixo R$' => ['-R$ 700,00', -70000],
    'maior bigint exato' => ['92.233.720.368.547.758,07', PHP_INT_MAX],
]);

test('formata e interpreta de volta o mesmo valor (round-trip)', function (int $cents) {
    expect(MoneyCast::parse(MoneyCast::format($cents)))->toBe($cents);
})->with([
    0,
    1,
    5,
    99,
    100,
    123456,
    135000,
    -70000,
    PHP_INT_MAX,
]);

test('rejeita textos monetários inválidos', function (mixed $invalid) {
    expect(fn () => MoneyCast::parse($invalid))->toThrow(InvalidArgumentException::class);
})->with([
    'string vazia' => '',
    'somente espaços' => '   ',
    'somente prefixo' => 'R$',
    'texto' => 'abc',
    'formato americano' => '1,234.56',
    'ponto decimal com duas casas' => '12.34',
    'agrupamento inválido' => '1.23,45',
    'três casas decimais' => '1,234',
    'mais de duas casas decimais' => '1,2345',
    'espaço no meio' => '1 234,56',
    'duas vírgulas' => '1,2,3',
    'dois sinais' => '--1,00',
    'vírgula sem número' => 'R$ ,00',
    'ponto duplicado' => '1..234,56',
    'valor acima do bigint' => '92.233.720.368.547.758,08',
    'float' => 12.34,
    'inteiro php' => 150,
    'nulo' => null,
]);

test('mantém precisão de inteiros grandes sem ponto flutuante', function () {
    $value = '9.007.199.254.740.991,00'; // 2^53 + 1 em centavos: impreciso em double

    $cents = MoneyCast::parse($value);

    expect($cents)->toBe(900719925474099100)
        ->and(MoneyCast::format($cents))->toBe('9.007.199.254.740.991,00');
});

test('expõe helpers públicos de formatação e parsing inversos', function () {
    $formatted = MoneyCast::format(123456);

    expect($formatted)->toBe('1.234,56')
        ->and(MoneyCast::parse($formatted))->toBe(123456)
        ->and(MoneyCast::centsKey('total_requested'))->toBe('total_requested_cents')
        ->and(MoneyCast::centsKey('amount'))->toBe('amount_cents');
});
