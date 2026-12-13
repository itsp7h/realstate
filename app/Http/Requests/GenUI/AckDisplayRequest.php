<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

class AckDisplayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'seq' => ['required', 'integer', 'min:1'],
            'state' => ['required', 'string', 'in:received,rendered,failed'],
            'diagnostics' => ['nullable', 'array', 'max:30'],
            'diagnostics.*.component' => ['nullable', 'string', 'max:64'],
            'diagnostics.*.level' => ['nullable', 'string', 'in:info,warning,error'],
            'diagnostics.*.message' => ['required', 'string', 'max:300'],
            'diagnostics.*.ms' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
