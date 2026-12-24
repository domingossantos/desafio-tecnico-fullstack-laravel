<?php

namespace App\Domain;

/** Regras do RF04. Sem banco e sem framework, para serem testáveis isoladamente. */
final class ExpenseAnalyzer
{
    public const LIMIT_CENTS = 50000;

    public const REASON_AMOUNT = 'Valor superior a R$ 500,00.';

    public const REASON_FUTURE = 'Data da despesa posterior à data do processamento.';

    public const REASON_DUPLICATE = 'Número de comprovante repetido na solicitação.';

    /**
     * @param  array<int|string, array{amount_cents:int, date:string, receipt:string}>  $expenses  datas em Y-m-d
     * @return array{items: array<int|string, list<string>>, requested:int, approved:int, rejected:int, approved_count:int, rejected_count:int}
     */
    public function analyze(array $expenses, string $processingDate): array
    {
        $receipts = array_count_values(array_map(
            fn (array $e) => $this->normalize($e['receipt']),
            $expenses,
        ));

        $result = [
            'items' => [],
            'requested' => 0,
            'approved' => 0,
            'rejected' => 0,
            'approved_count' => 0,
            'rejected_count' => 0,
        ];

        foreach ($expenses as $key => $expense) {
            $reasons = [];

            if ($expense['amount_cents'] > self::LIMIT_CENTS) {
                $reasons[] = self::REASON_AMOUNT;
            }

            // Y-m-d compara corretamente como texto.
            if ($expense['date'] > $processingDate) {
                $reasons[] = self::REASON_FUTURE;
            }

            if ($receipts[$this->normalize($expense['receipt'])] > 1) {
                $reasons[] = self::REASON_DUPLICATE;
            }

            $bucket = $reasons === [] ? 'approved' : 'rejected';

            $result['items'][$key] = $reasons;
            $result['requested'] += $expense['amount_cents'];
            $result[$bucket] += $expense['amount_cents'];
            $result[$bucket.'_count']++;
        }

        return $result;
    }

    private function normalize(string $receipt): string
    {
        return mb_strtoupper(trim($receipt));
    }
}
