<?php

namespace App\Http\Requests\User;

use App\Models\User;
use App\Rules\CpfRule;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateUserRequest extends FormRequest
{
    /** UserPolicy: cada usuário só altera o próprio cadastro (403). */
    public function authorize(): Response
    {
        return Gate::inspect('update', User::findOrFail($this->route('id')));
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'name' => 'sometimes|string|max:255',
            'email' => ['sometimes', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'cpf' => ['sometimes', 'string', new CpfRule, Rule::unique('users', 'cpf')->ignore($id)],
            'password' => ['sometimes', 'string', Password::defaults()],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->cpf)) {
            $this->merge(['cpf' => preg_replace('/\D/', '', $this->cpf)]);
        }
    }
}
