<?php

use App\Rules\Cpf;

test('accepts valid cpfs with or without mask', function (string $cpf) {
    expect(Cpf::isValid($cpf))->toBeTrue();
})->with([
    'com máscara' => '529.982.247-25',
    'sem máscara' => '52998224725',
    'outro válido' => '111.444.777-35',
    'dígito verificador zero' => '123.456.789-09',
    'espaços nas pontas' => ' 529.982.247-25 ',
]);

test('rejects invalid cpfs', function (string $cpf) {
    expect(Cpf::isValid($cpf))->toBeFalse();
})->with([
    'vazio' => '',
    'primeiro dígito errado' => '529.982.247-35',
    'segundo dígito errado' => '529.982.247-24',
    'todos iguais' => '111.111.111-11',
    'zeros' => '000.000.000-00',
    'curto' => '5299822472',
    'longo' => '529982247250',
    'máscara pela metade' => '529982.247-25',
    'letras' => '529.982.24A-25',
]);

test('removes and applies the mask', function () {
    expect(Cpf::digits('529.982.247-25'))->toBe('52998224725')
        ->and(Cpf::format('52998224725'))->toBe('529.982.247-25');
});
