<?php

namespace Tests\Unit;

use App\Domain\ExpenseAnalyzer;
use App\Support\Cpf;
use App\Support\Money;
use PHPUnit\Framework\TestCase;

class DomainTest extends TestCase
{
    private function expense(int $cents, string $receipt, string $date = '2026-01-10'): array
    {
        return ['amount_cents' => $cents, 'date' => $date, 'receipt' => $receipt];
    }

    public function test_exemplo_do_enunciado(): void
    {
        $result = (new ExpenseAnalyzer)->analyze([
            $this->expense(15000, 'A'),
            $this->expense(25000, 'B'),
            $this->expense(70000, 'C'),
            $this->expense(25000, 'D'),
        ], '2026-02-01');

        $this->assertSame(135000, $result['requested']);
        $this->assertSame(65000, $result['approved']);
        $this->assertSame(70000, $result['rejected']);
        $this->assertSame(3, $result['approved_count']);
        $this->assertSame(1, $result['rejected_count']);
    }

    public function test_limites_de_valor_e_data(): void
    {
        $items = (new ExpenseAnalyzer)->analyze([
            $this->expense(50000, 'A', '2026-02-01'),
            $this->expense(50001, 'B'),
            $this->expense(100, 'C', '2026-02-02'),
        ], '2026-02-01')['items'];

        $this->assertSame([], $items[0]);
        $this->assertSame([ExpenseAnalyzer::REASON_AMOUNT], $items[1]);
        $this->assertSame([ExpenseAnalyzer::REASON_FUTURE], $items[2]);
    }

    public function test_reprova_todas_as_ocorrencias_duplicadas_e_acumula_motivos(): void
    {
        $items = (new ExpenseAnalyzer)->analyze([
            $this->expense(100, 'nf-1'),
            $this->expense(60000, ' NF-1 '),
        ], '2026-02-01')['items'];

        $this->assertSame([ExpenseAnalyzer::REASON_DUPLICATE], $items[0]);
        $this->assertSame([ExpenseAnalyzer::REASON_AMOUNT, ExpenseAnalyzer::REASON_DUPLICATE], $items[1]);
    }

    public function test_conversao_de_valores(): void
    {
        $this->assertSame(123456, Money::toCents('1.234,56'));
        $this->assertSame(123450, Money::toCents('1234.5'));
        $this->assertSame(1000, Money::toCents('10'));
        $this->assertNull(Money::toCents('10,999'));
        $this->assertNull(Money::toCents('-5'));
        $this->assertNull(Money::toCents('abc'));
        $this->assertSame('R$ 1.350,00', Money::format(135000));
    }

    public function test_cpf(): void
    {
        $this->assertTrue(Cpf::isValid('529.982.247-25'));
        $this->assertFalse(Cpf::isValid('529.982.247-24'));
        $this->assertFalse(Cpf::isValid('111.111.111-11'));
    }
}
