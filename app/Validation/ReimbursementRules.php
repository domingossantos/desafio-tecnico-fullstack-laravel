<?php

namespace App\Validation;

use App\Models\Expense;
use App\Rules\MoneyAmount;
use App\Rules\ValidCpf;
use Illuminate\Validation\Rule;

/** Fonte única das regras, usada pelo wizard e pelo envio. */
final class ReimbursementRules
{
    public static function identification(bool $complete = true): array
    {
        $presence = $complete ? 'required' : 'nullable';

        return [
            'form.requester_name' => [$presence, 'string', 'max:150'],
            'form.cpf' => $complete ? ['required', new ValidCpf] : ['nullable', 'string', 'max:14'],
            'form.email' => $complete ? ['required', 'email', 'max:150'] : ['nullable', 'string', 'max:150'],
            'form.department' => [$presence, 'string', 'max:100'],
            'form.justification' => [$presence, 'string', 'max:2000'],
        ];
    }

    public static function expenses(bool $complete = true): array
    {
        $presence = $complete ? 'required' : 'nullable';

        return [
            'expenses' => $complete ? ['required', 'array', 'min:1', 'max:50'] : ['array', 'max:50'],
            'expenses.*.category' => [$presence, Rule::in(Expense::CATEGORIES)],
            'expenses.*.description' => [$presence, 'string', 'max:255'],
            'expenses.*.expense_date' => [$presence, 'date_format:Y-m-d'],
            'expenses.*.amount' => [$presence, new MoneyAmount],
            'expenses.*.receipt_number' => [$presence, 'string', 'max:60'],
            'expenses.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public static function attributes(): array
    {
        return [
            'form.requester_name' => 'nome do solicitante',
            'form.cpf' => 'CPF',
            'form.email' => 'e-mail',
            'form.department' => 'departamento',
            'form.justification' => 'justificativa',
            'expenses' => 'despesas',
            'expenses.*.category' => 'categoria',
            'expenses.*.description' => 'descrição',
            'expenses.*.expense_date' => 'data da despesa',
            'expenses.*.amount' => 'valor',
            'expenses.*.receipt_number' => 'número do comprovante',
            'expenses.*.notes' => 'observações',
        ];
    }

    public static function messages(): array
    {
        return [
            'required' => 'O campo :attribute é obrigatório.',
            'email' => 'Informe um e-mail válido.',
            'max.string' => 'O campo :attribute aceita no máximo :max caracteres.',
            'max.array' => 'São permitidas no máximo :max despesas.',
            'expenses.required' => 'Adicione pelo menos uma despesa.',
            'expenses.min' => 'Adicione pelo menos uma despesa.',
            'date_format' => 'Informe uma data válida.',
            'in' => 'Selecione uma opção válida em :attribute.',
        ];
    }
}
