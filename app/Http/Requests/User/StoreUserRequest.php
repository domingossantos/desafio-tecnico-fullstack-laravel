<?php

namespace App\Http\Requests\User;

use App\Rules\CpfRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')],
            'cpf' => ['required', 'string', new CpfRule, Rule::unique('users', 'cpf')],
            'password' => ['required', 'string', Password::defaults()],
        ];
    }

    /** Remove a máscara do CPF (000.000.000-00 -> 00000000000) antes de validar. */
    protected function prepareForValidation(): void
    {
        if (is_string($this->cpf)) {
            $this->merge(['cpf' => preg_replace('/\D/', '', $this->cpf)]);
        }
    }
}
