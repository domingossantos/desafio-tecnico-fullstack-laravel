<?php

use App\Enums\AttemptStatus;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Enums\RequestStatus;

test('every enum case has a label', function (string $enum) {
    foreach ($enum::cases() as $case) {
        expect($case->label())->toBeString()->not->toBeEmpty();
    }
})->with([
    RequestStatus::class,
    RejectionReason::class,
    ExpenseCategory::class,
    ExpenseResult::class,
    AttemptStatus::class,
]);

test('request status labels are in portuguese', function () {
    expect(RequestStatus::Draft->label())->toBe('Rascunho')
        ->and(RequestStatus::Pending->label())->toBe('Aguardando processamento')
        ->and(RequestStatus::Processing->label())->toBe('Processando')
        ->and(RequestStatus::Processed->label())->toBe('Processada')
        ->and(RequestStatus::Failed->label())->toBe('Falha');
});
