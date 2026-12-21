<?php

namespace App\Http\Requests\Reimbursement;

use App\Models\ReimbursementRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Criação do rascunho. O dono (user_id) e a situação são definidos pelo sistema, não pelo usuário. */
class StoreReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', ReimbursementRequest::class);
    }

    public function rules(): array
    {
        return [
            'department_id' => 'sometimes|nullable|integer|exists:departments,id',
            'justification' => 'sometimes|nullable|string',
        ];
    }
}
