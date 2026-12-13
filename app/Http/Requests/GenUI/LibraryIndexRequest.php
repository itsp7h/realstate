<?php

namespace App\Http\Requests\GenUI;

use App\Models\GenUI\Document;
use Illuminate\Foundation\Http\FormRequest;

/** Library filters arrive as query parameters and are applied in the query. */
class LibraryIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:120'],
            'kind' => ['nullable', 'string', 'in:report,deck'],
            'mode' => ['nullable', 'string', 'in:live,snapshot'],
            'favorite' => ['nullable', 'boolean'],
            'status' => ['nullable', 'string', 'in:deleted'],
            'sort' => ['nullable', 'string', 'in:'.implode(',', array_keys(Document::SORTS))],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'kind.in' => 'Choose reports or presentations.',
            'mode.in' => 'Choose live or snapshot.',
            'status.in' => 'Choose deleted, or leave it empty for current reports.',
            'sort.in' => 'That sort order is not available.',
        ];
    }
}
