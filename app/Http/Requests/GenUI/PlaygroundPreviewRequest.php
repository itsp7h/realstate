<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A definition pasted into the playground. Only its envelope is checked here
 * (present, JSON, size); the definition itself goes through the same
 * validator an assistant's definitions do, and its errors come back by path.
 */
class PlaygroundPreviewRequest extends FormRequest
{
    public const MAX_BYTES = 262144;

    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        return [
            'definition' => ['required', 'string', 'max:'.self::MAX_BYTES, 'json'],
        ];
    }

    public function messages(): array
    {
        return [
            'definition.required' => 'Paste a report or presentation definition, or load a sample.',
            'definition.max' => 'The definition is larger than 256 KB.',
            'definition.json' => 'This is not valid JSON. Check for a missing comma, quote or bracket.',
        ];
    }

    public function definition(): mixed
    {
        return json_decode($this->validated('definition'), true);
    }
}
