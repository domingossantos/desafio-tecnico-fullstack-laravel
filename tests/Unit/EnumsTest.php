<?php

use App\Enums\AttemptStatus;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;

dataset('enums', [
    'RequestStatus' => [
        RequestStatus::class,
        [
            'draft' => 'Rascunho',
            'pending' => 'Aguardando processamento',
            'processing' => 'Processando',
            'processed' => 'Processada',
            'failed' => 'Falha',
        ],
    ],
    'ExpenseCategory' => [
        ExpenseCategory::class,
        [
            'food' => 'Alimentação',
            'transport' => 'Transporte',
            'lodging' => 'Hospedagem',
            'fuel' => 'Combustível',
            'office_supplies' => 'Material de escritório',
            'other' => 'Outros',
        ],
    ],
    'ExpenseResult' => [
        ExpenseResult::class,
        [
            'approved' => 'Aprovada',
            'rejected' => 'Reprovada',
        ],
    ],
    'RejectionReason' => [
        RejectionReason::class,
        [
            'amount_above_limit' => 'Valor acima de R$ 500,00',
            'date_after_processing' => 'Data posterior à data do processamento',
            'duplicate_receipt' => 'Comprovante repetido na solicitação',
        ],
    ],
    'AttemptStatus' => [
        AttemptStatus::class,
        [
            'running' => 'Em andamento',
            'succeeded' => 'Concluída',
            'failed' => 'Falhou',
        ],
    ],
]);

test('enum expõe exatamente os cases esperados com valores estáveis e labels pt-BR', function (string $enumClass, array $expected) {
    $actual = [];

    foreach ($enumClass::cases() as $case) {
        $actual[$case->value] = $case->label();
    }

    expect($actual)->toBe($expected)
        ->and(array_keys($actual))->toBe(array_keys($expected))
        ->and(count($enumClass::cases()))->toBe(count($expected));

    foreach ($actual as $label) {
        expect($label)->toBeString()->not->toBeEmpty();
    }
})->with('enums');

test('cases podem ser reconstruídos a partir do valor armazenado', function (string $enumClass, array $expected) {
    foreach (array_keys($expected) as $value) {
        expect($enumClass::from($value)->value)->toBe($value);
    }
})->with('enums');
