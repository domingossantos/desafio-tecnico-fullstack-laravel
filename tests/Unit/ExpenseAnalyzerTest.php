<?php

namespace Tests\Unit;

use App\Enums\ExpenseStatus;
use App\Enums\RejectionReason;
use App\Models\Expense;
use App\Services\Implementation\ExpenseAnalyzerService;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Regras do RF04 isoladas: sem banco, sem fila, sem HTTP.
 */
class ExpenseAnalyzerTest extends TestCase
{
    private ExpenseAnalyzerService $analyzer;
    private Carbon $processedAt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->analyzer = new ExpenseAnalyzerService();
        $this->processedAt = Carbon::parse('2026-12-19 10:30:00');
    }

    private function expense(int $id, string $amount, string $date, string $receipt): Expense
    {
        $expense = new Expense();
        $expense->id = $id;
        $expense->amount = $amount;
        $expense->expense_date = $date;
        $expense->receipt_number = $receipt;

        return $expense;
    }

    public function test_exemplo_do_readme_calcula_os_totais_esperados(): void
    {
        $result = $this->analyzer->analyze([
            $this->expense(1, '150.00', '2026-12-10', 'R1'),
            $this->expense(2, '250.00', '2026-12-10', 'R2'),
            $this->expense(3, '700.00', '2026-12-10', 'R3'),
            $this->expense(4, '250.00', '2026-12-10', 'R4'),
        ], $this->processedAt);

        $this->assertSame([
            'total_requested' => '1350.00',
            'total_approved' => '650.00',
            'total_rejected' => '700.00',
            'approved_count' => 3,
            'rejected_count' => 1,
        ], [
            'total_requested' => $result->total_requested,
            'total_approved' => $result->total_approved,
            'total_rejected' => $result->total_rejected,
            'approved_count' => $result->approved_count,
            'rejected_count' => $result->rejected_count,
        ]);

        $this->assertSame(ExpenseStatus::APPROVED, $result->results[1]['status']);
        $this->assertSame(ExpenseStatus::REJECTED, $result->results[3]['status']);
    }

    public function test_reprova_valor_superior_a_500_e_aprova_exatamente_500(): void
    {
        $result = $this->analyzer->analyze([
            $this->expense(1, '500.00', '2026-12-10', 'A'),
            $this->expense(2, '500.01', '2026-12-10', 'B'),
        ], $this->processedAt);

        $this->assertSame(ExpenseStatus::APPROVED, $result->results[1]['status']);
        $this->assertSame([], $result->results[1]['reasons']);
        $this->assertSame(ExpenseStatus::REJECTED, $result->results[2]['status']);
        $this->assertSame([RejectionReason::AMOUNT_EXCEEDED->value], $result->results[2]['reasons']);
    }

    public function test_reprova_data_posterior_a_do_processamento_e_aprova_a_do_mesmo_dia(): void
    {
        $result = $this->analyzer->analyze([
            $this->expense(1, '100.00', '2026-12-19', 'A'), // mesmo dia do processamento
            $this->expense(2, '100.00', '2026-12-20', 'B'), // dia seguinte
        ], $this->processedAt);

        $this->assertSame(ExpenseStatus::APPROVED, $result->results[1]['status']);
        $this->assertSame(ExpenseStatus::REJECTED, $result->results[2]['status']);
        $this->assertSame([RejectionReason::FUTURE_DATE->value], $result->results[2]['reasons']);
    }

    public function test_reprova_todas_as_ocorrencias_de_comprovante_repetido(): void
    {
        $result = $this->analyzer->analyze([
            $this->expense(1, '100.00', '2026-12-10', 'DUP'),
            $this->expense(2, '100.00', '2026-12-10', 'DUP'),
            $this->expense(3, '100.00', '2026-12-10', 'DUP'),
            $this->expense(4, '100.00', '2026-12-10', 'UNICO'),
        ], $this->processedAt);

        foreach ([1, 2, 3] as $id) {
            $this->assertSame(ExpenseStatus::REJECTED, $result->results[$id]['status']);
            $this->assertSame([RejectionReason::DUPLICATE_RECEIPT->value], $result->results[$id]['reasons']);
        }
        $this->assertSame(ExpenseStatus::APPROVED, $result->results[4]['status']);
        $this->assertSame(3, $result->rejected_count);
        $this->assertSame(1, $result->approved_count);
    }

    public function test_comprovantes_distintos_nao_sao_considerados_duplicados(): void
    {
        $result = $this->analyzer->analyze([
            $this->expense(1, '100.00', '2026-12-10', 'A1'),
            $this->expense(2, '100.00', '2026-12-10', 'A2'),
        ], $this->processedAt);

        $this->assertSame(2, $result->approved_count);
        $this->assertSame(0, $result->rejected_count);
    }

    public function test_registra_todos_os_motivos_quando_ha_mais_de_um(): void
    {
        $result = $this->analyzer->analyze([
            $this->expense(1, '900.00', '2027-01-10', 'X'),
            $this->expense(2, '900.00', '2027-01-10', 'X'),
        ], $this->processedAt);

        $this->assertEqualsCanonicalizing([
            RejectionReason::AMOUNT_EXCEEDED->value,
            RejectionReason::FUTURE_DATE->value,
            RejectionReason::DUPLICATE_RECEIPT->value,
        ], $result->results[1]['reasons']);
    }

    public function test_soma_em_centavos_sem_erro_de_ponto_flutuante(): void
    {
        $result = $this->analyzer->analyze([
            $this->expense(1, '0.10', '2026-12-10', 'A'),
            $this->expense(2, '0.20', '2026-12-10', 'B'),
        ], $this->processedAt);

        $this->assertSame('0.30', $result->total_requested);
        $this->assertSame('0.30', $result->total_approved);
    }
}
