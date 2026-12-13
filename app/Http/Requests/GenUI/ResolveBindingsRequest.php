<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

class ResolveBindingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'version' => ['nullable', 'integer', 'min:1'],
            'bindings' => ['nullable', 'array', 'max:24'],
            'bindings.*' => ['string', 'regex:/^[A-Za-z][A-Za-z0-9_\-]{0,63}$/'],
            // binding id => {param => scalar}; dataset param schemas validate values.
            'overrides' => ['nullable', 'array', 'max:24'],
            'overrides.*' => ['array', 'max:12'],
            'overrides.*.*' => ['nullable', 'max:200'],
        ];
    }
}
