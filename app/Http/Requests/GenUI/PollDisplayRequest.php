<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

class PollDisplayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'after' => ['required', 'integer', 'min:0'],
            'viewport_w' => ['nullable', 'integer', 'min:200', 'max:10000'],
            'viewport_h' => ['nullable', 'integer', 'min:200', 'max:10000'],
            'context' => ['nullable', 'array'],
            'context.presentations' => ['nullable', 'array', 'max:8'],
            'context.presentations.*.document_id' => ['required', 'string', 'size:26'],
            'context.presentations.*.version' => ['nullable', 'integer', 'min:1'],
            'context.presentations.*.view' => ['nullable', 'string', 'in:live,a4,slides,studio,player'],
            'context.presentations.*.focused' => ['nullable', 'string', 'max:64'],
            'context.presentations.*.slide' => ['nullable', 'string', 'max:64'],
            'context.presentations.*.slide_index' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'context.presentations.*.playing' => ['nullable', 'boolean'],
            'context.presentations.*.filters' => ['nullable', 'array', 'max:10'],
            'context.presentations.*.minimized' => ['nullable', 'boolean'],
            'context.interactions' => ['nullable', 'array', 'max:20'],
            'context.interactions.*.type' => ['required', 'string', 'max:30'],
            'context.interactions.*.target' => ['nullable', 'string', 'max:64'],
            'context.interactions.*.value' => ['nullable', 'string', 'max:200'],
            'context.interactions.*.at' => ['nullable', 'date'],
            'context.page' => ['nullable', 'string', 'max:200'],
        ];
    }
}
