<?php

namespace App\Http\Requests\Reimbursements;

use App\Models\ReimbursementRequest;
use App\Rules\Cpf;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Etapa 1 do formulário: dados do solicitante. Cria o rascunho ou atualiza um existente.
 */
class SaveRequesterRequest extends FormRequest
{
    public function authorize(): bool
    {
        $draft = $this->route('reimbursementRequest');

        return ! $draft instanceof ReimbursementRequest || $this->user()->can('update', $draft);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'requester_name' => ['required', 'string', 'max:255'],
            'cpf' => ['required', 'string', new Cpf],
            'email' => ['required', 'email', 'max:255'],
            'department' => ['required', 'string', 'max:100'],
            'justification' => ['required', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'requester_name' => 'nome',
            'cpf' => 'CPF',
            'email' => 'e-mail',
            'department' => 'departamento',
            'justification' => 'justificativa',
        ];
    }
}
