<?php

namespace App\Http\Requests\GenUI;

use App\GenUI\Components\ComponentRegistry;
use App\GenUI\Playground\Samples;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Catalog filters arrive as query parameters and are applied on the server. */
class PlaygroundIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() === true;
    }

    public function rules(): array
    {
        $registry = app(ComponentRegistry::class);

        return [
            'search' => ['nullable', 'string', 'max:80'],
            'category' => ['nullable', 'string', Rule::in($registry->categories())],
            'context' => ['nullable', 'string', 'in:report,slide'],
            'component' => ['nullable', 'string', Rule::in($registry->types())],
            'sample' => ['nullable', 'string', Rule::in(array_keys(app(Samples::class)->all()))],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'category.in' => 'Choose one of the listed categories.',
            'context.in' => 'Choose reports or slides.',
            'component.in' => 'There is no component with that name.',
            'sample.in' => 'There is no sample with that name.',
        ];
    }
}
