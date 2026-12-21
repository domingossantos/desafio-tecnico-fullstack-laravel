<?php

namespace App\Validators;

use App\Http\Requests\User\StoreUserRequest;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validação das telas de autenticação e perfil (Breeze/Livewire).
 *
 * As telas do Breeze são componentes Livewire, que não usam FormRequest; por isso
 * esta classe existe. O cadastro reaproveita as regras do StoreUserRequest (nome, e-mail, CPF, senha).
 * Cada método devolve só os dados validados ou lança ValidationException, que o
 * Livewire converte nos erros do formulário.
 */
class AuthValidator
{
    /** Cadastro: mesmas regras de POST /users (StoreUserRequest), mais a confirmação de senha. */
    public function register(array $data): array
    {
        // aceita CPF com ou sem máscara; grava só os dígitos
        if (isset($data['cpf']) && is_string($data['cpf'])) {
            $data['cpf'] = preg_replace('/\D/', '', $data['cpf']);
        }

        $rules = (new StoreUserRequest)->rules();
        $rules['password'][] = 'confirmed';

        return Validator::make($data, $rules)->validate();
    }

    /** Login. Os erros saem com o prefixo "form." porque os campos vivem no LoginForm. */
    public function login(array $form): array
    {
        return Validator::make(['form' => $form], [
            'form.email' => ['required', 'string', 'email'],
            'form.password' => ['required', 'string'],
            'form.remember' => ['boolean'],
        ])->validate()['form'];
    }

    public function forgotPassword(array $data): array
    {
        return Validator::make($data, [
            'email' => ['required', 'string', 'email'],
        ])->validate();
    }

    public function resetPassword(array $data): array
    {
        return Validator::make($data, [
            'token' => ['required'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ])->validate();
    }

    public function confirmPassword(array $data): array
    {
        return Validator::make($data, [
            'password' => ['required', 'string'],
        ])->validate();
    }

    /** Troca de senha logado: exige a senha atual. */
    public function updatePassword(array $data): array
    {
        return Validator::make($data, [
            'current_password' => ['required', 'string', 'current_password'],
            'password' => ['required', 'string', Password::defaults(), 'confirmed'],
        ])->validate();
    }

    /** Edição do próprio perfil: o e-mail é único, ignorando o próprio usuário. */
    public function updateProfile(array $data, int $userId): array
    {
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
        ])->validate();
    }

    /** Exclusão da própria conta: confirma com a senha atual. */
    public function deleteAccount(array $data): array
    {
        return Validator::make($data, [
            'password' => ['required', 'string', 'current_password'],
        ])->validate();
    }
}
