<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

/** Which version to render, and optionally the saved figures it was first shown with. */
class RenderDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'version' => ['nullable', 'integer', 'min:1'],
            'snapshot' => ['nullable', 'string', 'size:26', 'regex:/^[0-9a-z]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'version.integer' => 'The version must be a whole number.',
            'snapshot.size' => 'That saved copy of the figures does not exist.',
            'snapshot.regex' => 'That saved copy of the figures does not exist.',
        ];
    }
}
