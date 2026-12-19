<?php

use App\Domain\ExpenseAnalyzer;
use App\Domain\ExpenseVerdict;
use App\Enums\ExpenseResult;
use App\Enums\RejectionReason;
use App\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// Carrega a aplicação (casts de data do Eloquent), mas nenhum teste usa o banco.
uses(TestCase::class);

const PROCESSED_AT = '2026-03-10 14:30:00';

/**
 * Monta uma despesa em memória, sem salvar.
 */
function analyzerExpense(string $amount = '100,00', string $spentOn = '2026-03-01', ?string $receipt = null): Expense
{
    static $sequence = 0;

    return new Expense([
        'amount' => $amount,
        'spent_on' => $spentOn,
        'receipt_number' => $receipt ?? 'NF-'.++$sequence,
    ]);
}

/**
 * @param  list<Expense>  $expenses
 */
function analyzeExpenses(array $expenses, string $processedAt = PROCESSED_AT)
{
    return (new ExpenseAnalyzer)->analyze($expenses, CarbonImmutable::parse($processedAt));
}

test('amount above R$ 500,00 is rejected', function (string $amount, ExpenseResult $expected) {
    $verdict = analyzeExpenses([analyzerExpense(amount: $amount)])->verdicts[0];

    expect($verdict->result)->toBe($expected)
        ->and($verdict->reasons)->toBe(
            $expected === ExpenseResult::Rejected ? [RejectionReason::AmountAboveLimit] : []
        );
})->with([
    'um centavo' => ['0,01', ExpenseResult::Approved],
    'abaixo do limite' => ['499,99', ExpenseResult::Approved],
    'exatamente no limite' => ['500,00', ExpenseResult::Approved],
    'um centavo acima' => ['500,01', ExpenseResult::Rejected],
    'bem acima' => ['10.000,00', ExpenseResult::Rejected],
]);

test('date after the processing date is rejected', function (string $spentOn, ExpenseResult $expected) {
    $verdict = analyzeExpenses([analyzerExpense(spentOn: $spentOn)])->verdicts[0];

    expect($verdict->result)->toBe($expected)
        ->and($verdict->reasons)->toBe(
            $expected === ExpenseResult::Rejected ? [RejectionReason::DateAfterProcessing] : []
        );
})->with([
    'mês anterior' => ['2026-02-15', ExpenseResult::Approved],
    'dia anterior' => ['2026-03-09', ExpenseResult::Approved],
    'mesmo dia do processamento' => ['2026-03-10', ExpenseResult::Approved],
    'dia seguinte' => ['2026-03-11', ExpenseResult::Rejected],
    'ano seguinte' => ['2027-01-01', ExpenseResult::Rejected],
]);

test('processing late at night still compares by calendar day', function () {
    $analysis = analyzeExpenses([
        analyzerExpense(spentOn: '2026-03-10'),
        analyzerExpense(spentOn: '2026-03-11'),
    ], processedAt: '2026-03-10 23:59:59');

    expect($analysis->verdicts[0]->result)->toBe(ExpenseResult::Approved)
        ->and($analysis->verdicts[1]->result)->toBe(ExpenseResult::Rejected);
});

test('every occurrence of a repeated receipt is rejected', function (array $receipts, array $duplicated) {
    $analysis = analyzeExpenses(array_map(fn (string $receipt) => analyzerExpense(receipt: $receipt), $receipts));

    $rejected = array_map(
        fn (ExpenseVerdict $verdict) => $verdict->result === ExpenseResult::Rejected,
        $analysis->verdicts,
    );

    expect($rejected)->toBe($duplicated);

    foreach ($analysis->verdicts as $verdict) {
        expect($verdict->reasons)->toBe($verdict->result === ExpenseResult::Rejected ? [RejectionReason::DuplicateReceipt] : []);
    }
})->with([
    'sem repetição' => [['NF-1', 'NF-2', 'NF-3'], [false, false, false]],
    'um par' => [['NF-1', 'NF-1', 'NF-2'], [true, true, false]],
    'três ocorrências' => [['NF-1', 'NF-2', 'NF-1', 'NF-1'], [true, false, true, true]],
    'dois pares' => [['NF-1', 'NF-2', 'NF-2', 'NF-1'], [true, true, true, true]],
    'maiúsculas e minúsculas' => [['nf-1', 'NF-1', 'NF-2'], [true, true, false]],
    'espaços' => [[' NF-1 ', 'NF-1', 'NF 2', 'NF2'], [true, true, true, true]],
    'parecidos mas diferentes' => [['NF-1', 'NF-10', 'NF-01'], [false, false, false]],
]);

test('an expense can have several reasons and is counted once', function () {
    $analysis = analyzeExpenses([
        analyzerExpense(amount: '700,00', spentOn: '2026-03-20', receipt: 'NF-9'),
        analyzerExpense(amount: '50,00', receipt: 'NF-9'),
    ]);

    expect($analysis->verdicts[0]->reasons)->toBe([
        RejectionReason::AmountAboveLimit,
        RejectionReason::DateAfterProcessing,
        RejectionReason::DuplicateReceipt,
    ])
        ->and($analysis->verdicts[1]->reasons)->toBe([RejectionReason::DuplicateReceipt])
        ->and($analysis->totalRequestedCents)->toBe(75_000)
        ->and($analysis->totalApprovedCents)->toBe(0)
        ->and($analysis->totalRejectedCents)->toBe(75_000)
        ->and($analysis->approvedCount)->toBe(0)
        ->and($analysis->rejectedCount)->toBe(2);
});

test('example from the README (RF04)', function () {
    // Alimentação 150,00 | Transporte 250,00 | Hospedagem 700,00 | Material de escritório 250,00
    $analysis = analyzeExpenses([
        analyzerExpense(amount: '150,00'),
        analyzerExpense(amount: '250,00'),
        analyzerExpense(amount: '700,00'),
        analyzerExpense(amount: '250,00'),
    ]);

    expect(array_map(fn (ExpenseVerdict $verdict) => $verdict->result, $analysis->verdicts))->toBe([
        ExpenseResult::Approved,
        ExpenseResult::Approved,
        ExpenseResult::Rejected,
        ExpenseResult::Approved,
    ])
        ->and($analysis->verdicts[2]->reasons)->toBe([RejectionReason::AmountAboveLimit])
        ->and($analysis->totalRequestedCents)->toBe(135_000)
        ->and($analysis->totalApprovedCents)->toBe(65_000)
        ->and($analysis->totalRejectedCents)->toBe(70_000)
        ->and($analysis->approvedCount)->toBe(3)
        ->and($analysis->rejectedCount)->toBe(1);
});

test('verdicts keep the order and reference of the expenses', function () {
    $expenses = [analyzerExpense(), analyzerExpense(amount: '900,00'), analyzerExpense()];

    $analysis = analyzeExpenses($expenses);

    foreach ($expenses as $index => $expense) {
        expect($analysis->verdicts[$index]->expense)->toBe($expense);
    }
});

test('accepts an eloquent collection', function () {
    $analysis = (new ExpenseAnalyzer)->analyze(
        Expense::hydrate([])->push(analyzerExpense())->push(analyzerExpense(amount: '600,00')),
        CarbonImmutable::parse(PROCESSED_AT),
    );

    expect($analysis->approvedCount)->toBe(1)
        ->and($analysis->rejectedCount)->toBe(1);
});

test('no expenses means zero totals', function () {
    $analysis = analyzeExpenses([]);

    expect($analysis->verdicts)->toBe([])
        ->and($analysis->totalRequestedCents)->toBe(0)
        ->and($analysis->totalApprovedCents)->toBe(0)
        ->and($analysis->totalRejectedCents)->toBe(0)
        ->and($analysis->approvedCount)->toBe(0)
        ->and($analysis->rejectedCount)->toBe(0);
});

test('does not touch the database nor change the expenses', function () {
    $expense = analyzerExpense(amount: '900,00');
    $before = $expense->getAttributes();

    DB::enableQueryLog();
    analyzeExpenses([$expense]);

    expect(DB::getQueryLog())->toBe([])
        ->and($expense->getAttributes())->toBe($before)
        ->and($expense->result)->toBeNull()
        ->and($expense->exists)->toBeFalse();
});
