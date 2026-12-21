<?php

namespace App\Http\Requests\Reimbursement;

use App\Models\ReimbursementRequest;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class UpdateReimbursementRequest extends FormRequest
{
    /** ReimbursementRequestPolicy: só o dono altera (404 caso contrário). */
    public function authorize(): Response
    {
        return Gate::inspect('update', ReimbursementRequest::findOrFail($this->route('id')));
    }

    public function rules(): array
    {
        return [
            'department_id' => 'sometimes|nullable|integer|exists:departments,id',
            'justification' => 'sometimes|nullable|string',
            // Dono, situação e resultado da análise são definidos só pelo sistema (envio e Job).
            'user_id' => 'prohibited',
            'status' => 'prohibited',
            'total_requested' => 'prohibited',
            'total_approved' => 'prohibited',
            'total_rejected' => 'prohibited',
            'approved_count' => 'prohibited',
            'rejected_count' => 'prohibited',
            'processed_at' => 'prohibited',
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.prohibited' => 'A solicitação não pode ser transferida para outro usuário.',
            '*.prohibited' => 'Situação e resultado da análise não podem ser alterados manualmente.',
        ];
    }
}
