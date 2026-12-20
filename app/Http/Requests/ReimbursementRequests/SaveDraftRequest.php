<?php

namespace App\Http\Requests\ReimbursementRequests;

use App\Enums\ExpenseCategory;
use App\Rules\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDraftRequest extends FormRequest
{
    /**
     * A autorização por Policy é aplicada pela Action/controller na issue seguinte.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Na revisão (etapa 3) o wizard exige ao menos uma despesa válida;
        // etapas 1/2 e rascunho manual (sem step) seguem aceitando vazio.
        $requiresExpense = in_array($this->input('step'), [3, '3'], true);

        return [
            'step' => ['sometimes', 'nullable', 'integer', 'between:1,3'],

            'requester_name' => ['bail', 'required', 'string', 'max:255'],
            'cpf' => ['bail', 'required', 'string', 'regex:/^\d{3}\.\d{3}\.\d{3}-\d{2}$/D', 'cpf'],
            'email' => ['bail', 'required', 'string', 'email', 'max:255'],
            'department' => ['bail', 'required', 'string', 'max:255'],
            'justification' => ['bail', 'required', 'string', 'max:2000'],

            'expenses' => $requiresExpense
                ? ['bail', 'required', 'array', 'min:1']
                : ['sometimes', 'nullable', 'array'],
            'expenses.*' => ['array'],
            'expenses.*.category' => ['bail', 'required', 'string', Rule::enum(ExpenseCategory::class)],
            'expenses.*.description' => ['bail', 'required', 'string', 'max:255'],
            'expenses.*.spent_on' => ['bail', 'required', 'date_format:Y-m-d'],
            'expenses.*.amount' => ['bail', 'required', 'string', new Money, 'regex:/^(?:R\$\s*)?\d{1,3}(?:\.\d{3})*,\d{2}$/D'],
            'expenses.*.receipt_number' => ['bail', 'required', 'string', 'max:255'],
            'expenses.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'step' => 'etapa',
            'expenses.*.category' => 'categoria',
            'expenses.*.description' => 'descrição',
            'expenses.*.spent_on' => 'data da despesa',
            'expenses.*.amount' => 'valor',
            'expenses.*.receipt_number' => 'número do comprovante',
            'expenses.*.notes' => 'observações',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'expenses.*.amount.regex' => 'O campo valor deve estar no formato 1.234,56.',
        ];
    }
}
