<?php

namespace App\Validators;

use App\Models\ReimbursementRequest;
use Illuminate\Support\Facades\Validator;

class ReimbursementSubmitValidator
{
    private array $rules;
    private array $messages;

    public function __construct(){
        $this->rules = [
            'department_id' => 'required|integer|exists:departments,id',
            'justification' => 'required|string',
            'expenses' => 'required|array|min:1',
            'expenses.*.category' => 'required|string|max:100',
            'expenses.*.description' => 'required|string|max:255',
            'expenses.*.expense_date' => 'required|date',
            'expenses.*.amount' => 'required|numeric|gt:0|decimal:0,2',
            'expenses.*.receipt_number' => 'required|string|max:100',
            'expenses.*.notes' => 'nullable|string|max:1000',
        ];

        $this->messages = [
            'expenses.required' => 'A solicitação deve conter pelo menos uma despesa.',
            'expenses.min' => 'A solicitação deve conter pelo menos uma despesa.',
            'department_id.required' => 'Selecione o departamento.',
            'department_id.integer' => 'Departamento inválido.',
            'department_id.exists' => 'O departamento selecionado não existe.',
            'justification.required' => 'Informe a justificativa.',
            'justification.string' => 'A justificativa deve ser um texto.',
            'expenses.array' => 'As despesas devem ser uma lista.',
            'expenses.*.category.required' => 'Informe a categoria de todas as despesas.',
            'expenses.*.description.required' => 'Informe a descrição de todas as despesas.',
            'expenses.*.expense_date.required' => 'Informe a data de todas as despesas.',
            'expenses.*.expense_date.date' => 'Há uma despesa com data inválida.',
            'expenses.*.amount.required' => 'Informe o valor de todas as despesas.',
            'expenses.*.amount.numeric' => 'Há uma despesa com valor inválido.',
            'expenses.*.amount.gt' => 'O valor de cada despesa deve ser maior que zero.',
            'expenses.*.amount.decimal' => 'O valor de cada despesa deve ter no máximo 2 casas decimais.',
            'expenses.*.receipt_number.required' => 'Informe o número do comprovante de todas as despesas.',
        ];
    }

    /**
     * Valida a solicitação inteira (envio) ou apenas a etapa do wizard informada:
     * 1 = identificação, 2 = despesas, 3 ou null = tudo (revisão e envio).
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function validate(ReimbursementRequest $reimbursement, ?int $step = null): array{
        $data = [
            'department_id' => $reimbursement->department_id,
            'justification' => $reimbursement->justification,
            'expenses' => $reimbursement->expenses->map(fn ($expense) => [
                'category' => $expense->category,
                'description' => $expense->description,
                'expense_date' => $expense->expense_date?->format('Y-m-d'),
                'amount' => $expense->amount,
                'receipt_number' => $expense->receipt_number,
                'notes' => $expense->notes,
            ])->all(),
        ];

        return Validator::make($data, $this->rulesForStep($step), $this->messages)->validate();
    }

    /** Só as regras da etapa pedida; a etapa 3 (ou nenhuma) valida tudo. */
    private function rulesForStep(?int $step): array{
        $prefixes = match ($step) {
            1 => ['department_id', 'justification'],
            2 => ['expenses'],
            default => null,
        };

        if ($prefixes === null) {
            return $this->rules;
        }

        return array_filter(
            $this->rules,
            fn (string $key) => in_array(explode('.', $key)[0], $prefixes, true),
            ARRAY_FILTER_USE_KEY
        );
    }
}
