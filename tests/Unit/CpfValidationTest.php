<?php

use Illuminate\Support\Facades\Validator;
use LaravelLegends\PtBrValidator\Rules\Cpf;
use LaravelLegends\PtBrValidator\ValidatorProvider;

function strictCpfValidationRules(): array
{
    return [
        'bail',
        'required',
        'string',
        'regex:/^(\d{3}\.\d{3}\.\d{3}-\d{2}|\d{11})$/D',
        'cpf',
    ];
}

test('provider da biblioteca é auto-descoberto e a regra cpf está registrada', function () {
    expect(app()->getLoadedProviders())->toHaveKey(ValidatorProvider::class);

    $validator = Validator::make(
        ['cpf' => '111.111.111-11'],
        ['cpf' => 'cpf'],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('cpf'))->toBe('O campo cpf não é um CPF válido.');
});

test('regra oficial da biblioteca aceita CPF fictício válido com e sem máscara', function (string $cpf) {
    expect(Validator::make(['cpf' => $cpf], ['cpf' => 'cpf'])->passes())->toBeTrue()
        ->and(Validator::make(['cpf' => $cpf], ['cpf' => [new Cpf]])->passes())->toBeTrue();
})->with([
    'com máscara' => ['529.982.247-25'],
    'sem máscara' => ['52998224725'],
    'outro com máscara' => ['111.444.777-35'],
    'outro sem máscara' => ['11144477735'],
]);

test('regra oficial da biblioteca rejeita CPF com dígito inválido, tamanho inválido, sequência repetida e letras', function (string $cpf) {
    $validator = Validator::make(
        ['cpf' => $cpf],
        ['cpf' => ['required', 'cpf']],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('cpf'))->toBe('O campo cpf não é um CPF válido.');
})->with([
    'dígito verificador inválido' => ['529.982.247-24'],
    'tamanho curto' => ['529.982.247-2'],
    'tamanho longo' => ['529.982.247-250'],
    'sequência repetida com máscara' => ['111.111.111-11'],
    'sequência repetida sem máscara' => ['00000000000'],
    'letras' => ['abc'],
]);

test('regra oficial da biblioteca rejeita CPF vazio', function () {
    $validator = Validator::make(
        ['cpf' => ''],
        ['cpf' => ['required', 'cpf']],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->has('cpf'))->toBeTrue();
});

test('regra da biblioteca remove caracteres não numéricos antes de validar os dígitos', function () {
    // Comportamento da regra oficial: letras/símbolos são descartados por preg_replace('/\D/', '', ...).
    expect(Validator::make(['cpf' => '52998224725abc'], ['cpf' => 'cpf'])->passes())->toBeTrue();
});

test('formato estrito combinado com a regra oficial aceita CPF válido com ou sem máscara', function (string $cpf) {
    $validator = Validator::make(
        ['cpf' => $cpf],
        ['cpf' => strictCpfValidationRules()],
    );

    expect($validator->passes())->toBeTrue();
})->with([
    'com máscara' => ['529.982.247-25'],
    'sem máscara' => ['52998224725'],
    'outro com máscara' => ['390.533.447-05'],
    'outro sem máscara' => ['98765432100'],
]);

test('formato estrito combinado rejeita letras, símbolos, espaços, tipo inválido, vazio e CPF inválido', function (mixed $cpf) {
    $validator = Validator::make(
        ['cpf' => $cpf],
        ['cpf' => strictCpfValidationRules()],
    );

    expect($validator->fails())->toBeTrue();
})->with([
    'letras após dígitos' => ['52998224725abc'],
    'símbolo após máscara' => ['529.982.247-25!'],
    'espaços nas bordas' => [' 529.982.247-25 '],
    'quebra de linha final' => ["529.982.247-25\n"],
    'quebra de linha final sem máscara' => ["52998224725\n"],
    'separador inválido' => ['529.982.247/25'],
    'tamanho inválido' => ['123'],
    'sequência repetida' => ['111.111.111-11'],
    'dígito inválido' => ['529.982.247-24'],
    'letras' => ['abcdefghijk'],
    'vazio' => [''],
    'nulo' => [null],
    'array' => [['52998224725']],
    'inteiro' => [52998224725],
]);
