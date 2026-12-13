<?php

namespace App\Http\Requests\GenUI;

use App\GenUI\Publishing\ExportService;
use App\GenUI\Vocabulary;
use Illuminate\Foundation\Http\FormRequest;

class StartExportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'format' => ['required', 'string', 'in:'.implode(',', ExportService::FORMATS)],
            'version' => ['nullable', 'integer', 'min:1'],
            'snapshot' => ['nullable', 'string', 'size:26', 'regex:/^[0-9a-z]+$/'],
            'orientation' => ['nullable', 'string', 'in:portrait,landscape'],
            'color_mode' => ['nullable', 'string', 'in:full,ink_saver'],
            'cover' => ['nullable', 'boolean'],
            'language' => ['nullable', 'string', 'in:'.implode(',', Vocabulary::LOCALES)],
            'include_data' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'format.in' => 'Choose one of the listed export formats.',
            'snapshot.*' => 'That saved copy of the figures was not found.',
            'language.in' => 'Choose English (en) or Arabic (ar).',
        ];
    }
}
