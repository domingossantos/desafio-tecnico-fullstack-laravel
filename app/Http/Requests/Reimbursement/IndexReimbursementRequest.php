<?php

namespace App\Http\Requests\Reimbursement;

use App\Models\ReimbursementRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Filtros da listagem (GET /reimbursements). O dono (user_id) é sempre o usuário logado: o controller injeta. */
class IndexReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', ReimbursementRequest::class);
    }

    public function rules(): array
    {
        return [
            'department_id' => 'sometimes|nullable|integer|exists:departments,id',
            'status' => 'sometimes|nullable|string|in:draft,pending,processing,processed,failed',
            'processed_at' => 'sometimes|nullable|array|size:2',
            'processed_at.*' => 'date',
            'created_at' => 'sometimes|nullable|array|size:2',
            'created_at.*' => 'date',
            'updated_at' => 'sometimes|nullable|array|size:2',
            'updated_at.*' => 'date',
            'perPage' => 'sometimes|nullable|integer|min:1|max:100',
        ];
    }
}
