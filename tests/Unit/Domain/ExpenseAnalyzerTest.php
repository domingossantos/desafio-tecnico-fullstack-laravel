<?php

use App\Domain\ExpenseAnalysis;
use App\Domain\ExpenseAnalyzer;
use App\Domain\ExpenseVerdict;
use App\Enums\ExpenseCategory;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

function analysisExpense(int $amountCents, string $spentOn, string $receiptNumber, string $description = 'Despesa'): Expense
{
    $expense = (new Expense)->forceFill([
        'category' => ExpenseCategory::Food,
        'description' => $description,
        'spent_on' => $spentOn,
        'amount_cents' => $amountCents,
        'receipt_number' => $receiptNumber,
        'result' => null,
        'rejection_reasons' => null,
    ]);

    $expense->syncOriginal();

    return $expense;
}

test('reproduz o exemplo do README calculando totais e contagens', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $expenses = [
        analysisExpense(15000, '2026-06-10', 'REC-001', 'Alimentação'),
        analysisExpense(25000, '2026-06-10', 'REC-002', 'Transporte'),
        analysisExpense(70000, '2026-06-10', 'REC-003', 'Hospedagem'),
        analysisExpense(25000, '2026-06-10', 'REC-004', 'Material de escritório'),
    ];

    $analysis = (new ExpenseAnalyzer)->analyze($expenses, $processedAt);

    expect($analysis)->toBeInstanceOf(ExpenseAnalysis::class)
        ->and($analysis->totalRequestedCents)->toBe(135000)
        ->and($analysis->totalApprovedCents)->toBe(65000)
        ->and($analysis->totalRejectedCents)->toBe(70000)
        ->and($analysis->approvedCount)->toBe(3)
        ->and($analysis->rejectedCount)->toBe(1)
        ->and($analysis->verdicts)->toHaveCount(4)
        ->and($analysis->verdicts[0]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->verdicts[0]->reasons)->toBe([])
        ->and($analysis->verdicts[1]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->verdicts[2]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[2]->reasons)->toBe([RejectionReason::AmountAboveLimit])
        ->and($analysis->verdicts[3]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->totalRequestedCents)->toBe($analysis->totalApprovedCents + $analysis->totalRejectedCents);
});

test('fronteira de valor: R$ 500,00 é aprovado e um centavo acima é reprovado', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $analysis = (new ExpenseAnalyzer)->analyze([
        analysisExpense(50000, '2026-06-10', 'REC-001', 'Exatamente 500'),
        analysisExpense(50001, '2026-06-10', 'REC-002', 'Um centavo acima'),
    ], $processedAt);

    expect($analysis->verdicts[0]->isApproved())->toBeTrue()
        ->and($analysis->verdicts[0]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->verdicts[0]->reasons)->toBe([])
        ->and($analysis->verdicts[1]->isApproved())->toBeFalse()
        ->and($analysis->verdicts[1]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[1]->reasons)->toBe([RejectionReason::AmountAboveLimit])
        ->and($analysis->totalRequestedCents)->toBe(100001)
        ->and($analysis->totalApprovedCents)->toBe(50000)
        ->and($analysis->totalRejectedCents)->toBe(50001)
        ->and($analysis->approvedCount)->toBe(1)
        ->and($analysis->rejectedCount)->toBe(1);
});

test('compara datas por dia de calendário: mesmo dia e dia anterior aprovados, dia seguinte reprovado', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $analysis = (new ExpenseAnalyzer)->analyze([
        analysisExpense(10000, '2026-06-14', 'REC-001', 'Dia anterior'),
        analysisExpense(10000, '2026-06-15', 'REC-002', 'Mesmo dia'),
        analysisExpense(10000, '2026-06-16', 'REC-003', 'Dia seguinte'),
    ], $processedAt);

    expect($analysis->verdicts[0]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->verdicts[1]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->verdicts[2]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[2]->reasons)->toBe([RejectionReason::DateAfterProcessing]);
});

test('horário tardio e virada do dia usam o calendário no fuso do app sem comparar horas', function () {
    $lateSameDay = CarbonImmutable::parse('2026-06-15 23:59:59', 'America/Sao_Paulo');

    $sameDayAnalysis = (new ExpenseAnalyzer)->analyze([
        analysisExpense(10000, '2026-06-15', 'REC-001'),
        analysisExpense(10000, '2026-06-16', 'REC-002'),
    ], $lateSameDay);

    expect($sameDayAnalysis->verdicts[0]->result)->toBe(ExpenseResult::Approved)
        ->and($sameDayAnalysis->verdicts[1]->result)->toBe(ExpenseResult::Rejected)
        ->and($sameDayAnalysis->verdicts[1]->reasons)->toBe([RejectionReason::DateAfterProcessing]);

    // 2026-06-16 02:30 UTC ainda é 2026-06-15 23:30 em America/Sao_Paulo.
    $utcLate = CarbonImmutable::parse('2026-06-16 02:30:00', 'UTC');

    $timezoneAnalysis = (new ExpenseAnalyzer)->analyze([
        analysisExpense(10000, '2026-06-15', 'REC-001'),
        analysisExpense(10000, '2026-06-16', 'REC-002'),
    ], $utcLate);

    expect($timezoneAnalysis->verdicts[0]->result)->toBe(ExpenseResult::Approved)
        ->and($timezoneAnalysis->verdicts[1]->result)->toBe(ExpenseResult::Rejected)
        ->and($timezoneAnalysis->verdicts[1]->reasons)->toBe([RejectionReason::DateAfterProcessing]);
});

test('comprovantes distintos continuam aprovados no mesmo lote', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $analysis = (new ExpenseAnalyzer)->analyze([
        analysisExpense(10000, '2026-06-10', 'REC-001'),
        analysisExpense(10000, '2026-06-10', 'REC-002'),
        analysisExpense(10000, '2026-06-10', 'REC-003'),
    ], $processedAt);

    expect($analysis->approvedCount)->toBe(3)
        ->and($analysis->rejectedCount)->toBe(0)
        ->and(collect($analysis->verdicts)->every(fn (ExpenseVerdict $verdict) => $verdict->isApproved() && $verdict->reasons === []))->toBeTrue();
});

test('comprovante repetido reprova todas as ocorrências, inclusive a primeira', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $analysis = (new ExpenseAnalyzer)->analyze([
        analysisExpense(10000, '2026-06-10', 'REC-001', 'Primeira ocorrência'),
        analysisExpense(10000, '2026-06-10', 'REC-002', 'Comprovante distinto'),
        analysisExpense(10000, '2026-06-10', 'REC-001', 'Segunda ocorrência'),
    ], $processedAt);

    expect($analysis->verdicts[0]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[0]->reasons)->toBe([RejectionReason::DuplicateReceipt])
        ->and($analysis->verdicts[1]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->verdicts[1]->reasons)->toBe([])
        ->and($analysis->verdicts[2]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[2]->reasons)->toBe([RejectionReason::DuplicateReceipt])
        ->and($analysis->approvedCount)->toBe(1)
        ->and($analysis->rejectedCount)->toBe(2);
});

test('normaliza comprovantes removendo todos os espaços e ignorando maiúsculas/minúsculas', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $analysis = (new ExpenseAnalyzer)->analyze([
        analysisExpense(10000, '2026-06-10', 'rec-001'),
        analysisExpense(10000, '2026-06-10', 'REC-002'),
        analysisExpense(10000, '2026-06-10', ' REC - 001 '),
        analysisExpense(10000, '2026-06-10', "Rec-\t001"),
    ], $processedAt);

    expect($analysis->verdicts[0]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[0]->reasons)->toBe([RejectionReason::DuplicateReceipt])
        ->and($analysis->verdicts[1]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->verdicts[2]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[2]->reasons)->toBe([RejectionReason::DuplicateReceipt])
        ->and($analysis->verdicts[3]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[3]->reasons)->toBe([RejectionReason::DuplicateReceipt]);
});

test('acumula múltiplos motivos na mesma despesa e conta uma única vez', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $analysis = (new ExpenseAnalyzer)->analyze([
        analysisExpense(70000, '2026-06-16', 'REC-001', 'Três motivos'),
        analysisExpense(25000, '2026-06-10', 'REC-001', 'Duplicado'),
    ], $processedAt);

    expect($analysis->verdicts[0]->result)->toBe(ExpenseResult::Rejected)
        ->and($analysis->verdicts[0]->isApproved())->toBeFalse()
        ->and($analysis->verdicts[0]->reasons)->toBe([
            RejectionReason::AmountAboveLimit,
            RejectionReason::DateAfterProcessing,
            RejectionReason::DuplicateReceipt,
        ])
        ->and($analysis->verdicts[1]->reasons)->toBe([RejectionReason::DuplicateReceipt])
        ->and($analysis->approvedCount)->toBe(0)
        ->and($analysis->rejectedCount)->toBe(2)
        ->and($analysis->totalRequestedCents)->toBe(95000)
        ->and($analysis->totalApprovedCents)->toBe(0)
        ->and($analysis->totalRejectedCents)->toBe(95000);
});

test('preserva a ordem dos vereditos para array, Collection e LazyCollection', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $buildExpenses = fn (): array => [
        analysisExpense(10000, '2026-06-10', 'REC-001', 'Primeira'),
        analysisExpense(60000, '2026-06-10', 'REC-002', 'Segunda'),
        analysisExpense(20000, '2026-06-10', 'REC-003', 'Terceira'),
    ];

    $assertAnalysis = function (iterable $expenses, array $references) use ($processedAt) {
        $analysis = (new ExpenseAnalyzer)->analyze($expenses, $processedAt);

        expect($analysis->verdicts)->toHaveCount(3)
            ->and(array_map(fn (ExpenseVerdict $verdict) => $verdict->expense->description, $analysis->verdicts))
            ->toBe(['Primeira', 'Segunda', 'Terceira'])
            ->and(array_map(fn (ExpenseVerdict $verdict) => $verdict->expense, $analysis->verdicts))
            ->toBe($references)
            ->and(array_map(fn (ExpenseVerdict $verdict) => $verdict->result, $analysis->verdicts))
            ->toBe([ExpenseResult::Approved, ExpenseResult::Rejected, ExpenseResult::Approved]);
    };

    $arrayExpenses = $buildExpenses();
    $assertAnalysis($arrayExpenses, $arrayExpenses);

    $collectionExpenses = $buildExpenses();
    $assertAnalysis(collect($collectionExpenses), $collectionExpenses);

    $lazyExpenses = $buildExpenses();
    $assertAnalysis(
        LazyCollection::make(function () use ($lazyExpenses) {
            foreach ($lazyExpenses as $expense) {
                yield $expense;
            }
        }),
        $lazyExpenses,
    );
});

test('lista vazia retorna vereditos vazios e totais/contagens zero', function (iterable $expenses) {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $analysis = (new ExpenseAnalyzer)->analyze($expenses, $processedAt);

    expect($analysis->verdicts)->toBe([])
        ->and($analysis->totalRequestedCents)->toBe(0)
        ->and($analysis->totalApprovedCents)->toBe(0)
        ->and($analysis->totalRejectedCents)->toBe(0)
        ->and($analysis->approvedCount)->toBe(0)
        ->and($analysis->rejectedCount)->toBe(0);
})->with([
    'array' => [[]],
    'Collection' => [collect()],
    'LazyCollection' => [LazyCollection::make(fn () => [])],
]);

test('análise é pura: não executa queries e não altera os models recebidos', function () {
    $processedAt = CarbonImmutable::parse('2026-06-15 10:00:00', 'America/Sao_Paulo');

    $expenses = [
        analysisExpense(15000, '2026-06-10', 'REC-001', 'Aprovada'),
        analysisExpense(70000, '2026-06-16', 'REC-002', 'Reprovada'),
    ];

    $before = array_map(function (Expense $expense) {
        expect($expense->exists)->toBeFalse()
            ->and($expense->isDirty())->toBeFalse();

        return $expense->getAttributes();
    }, $expenses);

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $analysis = (new ExpenseAnalyzer)->analyze($expenses, $processedAt);
    } finally {
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
    }

    expect($queries)->toBe([])
        ->and($analysis)->toBeInstanceOf(ExpenseAnalysis::class)
        ->and($analysis->totalRequestedCents)->toBe(85000)
        ->and($analysis->totalRejectedCents)->toBe(70000);

    foreach ($expenses as $index => $expense) {
        expect($expense->exists)->toBeFalse()
            ->and($expense->isDirty())->toBeFalse()
            ->and($expense->getAttributes())->toBe($before[$index])
            ->and($expense->result)->toBeNull()
            ->and($expense->rejection_reasons)->toBeNull();
    }
});
