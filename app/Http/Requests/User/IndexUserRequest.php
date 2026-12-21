<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Filtros da listagem de usuários (GET /users). */
class IndexUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('viewAny', User::class);
    }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|nullable|string|max:255',
            'email' => 'sometimes|nullable|string|max:255',
            'cpf' => 'sometimes|nullable|string|digits:11',
            'created_at' => 'sometimes|nullable|array|size:2',
            'created_at.*' => 'date',
            'updated_at' => 'sometimes|nullable|array|size:2',
            'updated_at.*' => 'date',
            'perPage' => 'sometimes|nullable|integer|min:1|max:100',
        ];
    }

    /** Aceita o CPF filtrado com máscara. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->cpf)) {
            $this->merge(['cpf' => preg_replace('/\D/', '', $this->cpf)]);
        }
    }
}
