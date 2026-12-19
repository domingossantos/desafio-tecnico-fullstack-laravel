<?php

use App\Casts\MoneyCast;

test('formats cents as brazilian currency text', function (int $cents, string $expected) {
    expect(MoneyCast::format($cents))->toBe($expected);
})->with([
    [0, '0,00'],
    [5, '0,05'],
    [50, '0,50'],
    [100, '1,00'],
    [123456, '1.234,56'],
    [50000, '500,00'],
    [123456789012, '1.234.567.890,12'],
    [-123456, '-1.234,56'],
]);

test('parses brazilian currency text into cents', function (string $text, int $expected) {
    expect(MoneyCast::parse($text))->toBe($expected);
})->with([
    ['0,01', 1],
    ['0,5', 50],
    ['1', 100],
    ['1234', 123400],
    ['1234,56', 123456],
    ['1.234,56', 123456],
    ['R$ 1.234,56', 123456],
    [' 500,00 ', 50000],
    ['1.234.567,89', 123456789],
]);

test('rejects invalid currency text', function (string $text) {
    MoneyCast::parse($text);
})->throws(InvalidArgumentException::class)->with([
    '',
    'abc',
    '1,234.56',
    '12,345',
    '-10,00',
    '1.23,45',
    '10.5',
]);

test('format and parse are inverse operations', function (int $cents) {
    expect(MoneyCast::parse(MoneyCast::format($cents)))->toBe($cents);
})->with([1, 99, 100, 50001, 9876543210]);
