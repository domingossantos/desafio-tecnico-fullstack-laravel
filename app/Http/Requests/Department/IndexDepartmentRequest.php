<?php

namespace App\Http\Requests\Department;

use Illuminate\Foundation\Http\FormRequest;

/** Filtros da listagem de departamentos (GET /departments). */
class IndexDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // cadastro compartilhado: basta estar autenticado (rota já exige)
    }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|nullable|string|max:255',
            'created_at' => 'sometimes|nullable|array|size:2',
            'created_at.*' => 'date',
            'updated_at' => 'sometimes|nullable|array|size:2',
            'updated_at.*' => 'date',
            'perPage' => 'sometimes|nullable|integer|min:1|max:100',
        ];
    }
}
