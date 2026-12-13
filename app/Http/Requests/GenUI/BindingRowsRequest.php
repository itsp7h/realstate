<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

/** Server-side sorting, searching and paging of a table binding (no client-side filtering). */
class BindingRowsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'version' => ['nullable', 'integer', 'min:1'],
            'snapshot' => ['nullable', 'string', 'size:26'],
            'sort' => ['nullable', 'string', 'regex:/^[A-Za-z_][A-Za-z0-9_]{0,63}$/'],
            'dir' => ['nullable', 'string', 'in:asc,desc'],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
            'group_by' => ['nullable', 'string', 'regex:/^[A-Za-z_][A-Za-z0-9_]{0,63}$/'],
            'totals' => ['nullable', 'array', 'max:10'],
            'totals.*' => ['string', 'regex:/^[A-Za-z_][A-Za-z0-9_]{0,63}$/'],
            'params' => ['nullable', 'array', 'max:12'],
            'params.*' => ['nullable', 'max:200'],
        ];
    }
}
