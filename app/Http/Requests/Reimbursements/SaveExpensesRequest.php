<?php

namespace App\Http\Requests\Reimbursements;

use App\Enums\ExpenseCategory;
use App\Rules\Money;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Etapa 2 do formulário: a lista completa de despesas do rascunho.
 * As regras de reprovação (RF04) NÃO entram aqui: são aplicadas na análise assíncrona.
 */
class SaveExpensesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('reimbursementRequest'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'expenses' => ['required', 'array', 'min:1', 'max:50'],
            'expenses.*.id' => ['nullable', 'integer'],
            'expenses.*.category' => ['required', Rule::enum(ExpenseCategory::class)],
            'expenses.*.description' => ['required', 'string', 'max:255'],
            'expenses.*.spent_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01'],
            'expenses.*.amount' => ['required', 'string', 'max:20', new Money],
            'expenses.*.receipt_number' => ['required', 'string', 'max:100'],
            'expenses.*.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'expenses.required' => 'Adicione pelo menos uma despesa.',
            'expenses.min' => 'Adicione pelo menos uma despesa.',
            'expenses.max' => 'Uma solicitação pode ter no máximo :max despesas.',
            'expenses.*.spent_on.after_or_equal' => 'Informe uma data válida.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'expenses.*.category' => 'categoria',
            'expenses.*.description' => 'descrição',
            'expenses.*.spent_on' => 'data',
            'expenses.*.amount' => 'valor',
            'expenses.*.receipt_number' => 'comprovante',
            'expenses.*.notes' => 'observações',
        ];
    }
}
