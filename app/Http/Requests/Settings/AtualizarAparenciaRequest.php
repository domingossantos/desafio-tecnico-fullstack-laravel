<?php

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AtualizarAparenciaRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'aparencia' => ['required', 'string', Rule::in(['light', 'dark', 'system'])],
        ];
    }
}
