<?php

namespace App\Http\Requests\GenUI;

use App\GenUI\Publishing\ExportService;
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
            'orientation' => ['nullable', 'string', 'in:portrait,landscape'],
            'color_mode' => ['nullable', 'string', 'in:full,ink_saver'],
            'cover' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return ['format.in' => 'Choose PDF or data (CSV).'];
    }
}
