<?php

namespace App\Http\Requests\Expense;

use App\Enums\CategoryExpenses;
use App\Models\Expense;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateExpenseRequest extends FormRequest
{
    /** ExpensePolicy: só altera despesa de solicitação própria (404 caso contrário). */
    public function authorize(): Response
    {
        return Gate::inspect('update', Expense::findOrFail($this->route('id')));
    }

    public function rules(): array
    {
        return [
            // a despesa não troca de solicitação
            'reimbursement_request_id' => 'prohibited',
            'category' => ['sometimes', Rule::enum(CategoryExpenses::class)],
            'description' => 'sometimes|string|max:255',
            'expense_date' => 'sometimes|date',
            'amount' => 'sometimes|numeric|gt:0|decimal:0,2|max:9999999999.99',
            'receipt_number' => 'sometimes|string|max:100',
            'notes' => 'sometimes|nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'reimbursement_request_id.prohibited' => 'A despesa não pode ser movida para outra solicitação.',
            'category.enum' => 'Selecione uma categoria válida.',
            'description.max' => 'A descrição deve ter no máximo 255 caracteres.',
            'expense_date.date' => 'Informe uma data válida.',
            'amount.numeric' => 'O valor deve ser numérico.',
            'amount.gt' => 'O valor deve ser maior que zero.',
            'amount.decimal' => 'O valor deve ter no máximo 2 casas decimais.',
            'amount.max' => 'O valor informado é alto demais.',
            'receipt_number.max' => 'O número do comprovante deve ter no máximo 100 caracteres.',
            'notes.max' => 'As observações devem ter no máximo 1000 caracteres.',
        ];
    }
}
