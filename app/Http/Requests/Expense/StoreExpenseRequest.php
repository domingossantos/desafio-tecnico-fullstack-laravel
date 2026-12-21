<?php

namespace App\Http\Requests\Expense;

use App\Enums\CategoryExpenses;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreExpenseRequest extends FormRequest
{
    /**
     * ExpensePolicy: só cria despesa em solicitação própria (404 caso contrário).
     * Solicitação inexistente cai na regra "exists" (422).
     */
    public function authorize(): Response
    {
        $id = $this->input('reimbursement_request_id');
        $parent = is_numeric($id) ? ReimbursementRequest::find($id) : null;

        return $parent === null
            ? Response::allow()
            : Gate::inspect('create', [Expense::class, $parent]);
    }

    public function rules(): array
    {
        return [
            'reimbursement_request_id' => 'required|integer|exists:reimbursement_requests,id',
            'category' => ['required', Rule::enum(CategoryExpenses::class)],
            'description' => 'required|string|max:255',
            'expense_date' => 'required|date',
            'amount' => 'required|numeric|gt:0|decimal:0,2|max:9999999999.99',
            'receipt_number' => 'required|string|max:100',
            'notes' => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'reimbursement_request_id.required' => 'reimbursement_request_id é obrigatório.',
            'category.required' => 'Informe a categoria.',
            'category.enum' => 'Selecione uma categoria válida.',
            'description.required' => 'Informe a descrição.',
            'description.max' => 'A descrição deve ter no máximo 255 caracteres.',
            'expense_date.required' => 'Informe a data da despesa.',
            'expense_date.date' => 'Informe uma data válida.',
            'amount.required' => 'Informe o valor.',
            'amount.numeric' => 'O valor deve ser numérico.',
            'amount.gt' => 'O valor deve ser maior que zero.',
            'amount.decimal' => 'O valor deve ter no máximo 2 casas decimais.',
            'amount.max' => 'O valor informado é alto demais.',
            'receipt_number.required' => 'Informe o número do comprovante.',
            'receipt_number.max' => 'O número do comprovante deve ter no máximo 100 caracteres.',
            'notes.max' => 'As observações devem ter no máximo 1000 caracteres.',
        ];
    }
}
