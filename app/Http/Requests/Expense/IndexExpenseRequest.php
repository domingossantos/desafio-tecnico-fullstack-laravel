<?php

namespace App\Http\Requests\Expense;

use App\Enums\CategoryExpenses;
use App\Models\Expense;
use App\Models\ReimbursementRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Filtros da listagem de despesas de uma solicitação (GET /expenses). */
class IndexExpenseRequest extends FormRequest
{
    /**
     * ExpensePolicy: só lista despesas de solicitação própria (404 caso contrário).
     * Se a solicitação não existir (ou o id vier inválido), a regra "exists" responde 422.
     */
    public function authorize(): Response
    {
        $id = $this->query('reimbursement_request_id');
        $parent = is_numeric($id) ? ReimbursementRequest::find($id) : null;

        return $parent === null
            ? Response::allow()
            : Gate::inspect('viewAny', [Expense::class, $parent]);
    }

    public function rules(): array
    {
        return [
            'reimbursement_request_id' => 'required|integer|exists:reimbursement_requests,id',
            'category' => ['sometimes', 'nullable', Rule::enum(CategoryExpenses::class)],
            'description' => 'sometimes|nullable|string|max:255',
            'receipt_number' => 'sometimes|nullable|string|max:100',
            'expense_date' => 'sometimes|nullable|array|size:2',
            'expense_date.*' => 'date',
            'amount' => 'sometimes|nullable|array|size:2',
            'amount.*' => 'numeric|min:0',
            'created_at' => 'sometimes|nullable|array|size:2',
            'created_at.*' => 'date',
            'updated_at' => 'sometimes|nullable|array|size:2',
            'updated_at.*' => 'date',
            'perPage' => 'sometimes|nullable|integer|min:1|max:100',
        ];
    }

    public function messages(): array
    {
        return [
            'reimbursement_request_id.required' => 'reimbursement_request_id é obrigatório.',
            'category.enum' => 'Selecione uma categoria válida.',
        ];
    }
}
