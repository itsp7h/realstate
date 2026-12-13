<?php

namespace App\Http\Requests\GenUI;

use App\Support\RoleCatalog;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGenUISettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        // Unticked checkboxes are absent from the request; they mean "off".
        foreach (['enabled', 'mcp_enabled', 'presentations_enabled', 'narration_enabled', 'audit_enabled'] as $flag) {
            $this->merge([$flag => $this->boolean($flag)]);
        }
    }

    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'mcp_enabled' => ['required', 'boolean'],
            'presentations_enabled' => ['required', 'boolean'],
            'narration_enabled' => ['required', 'boolean'],
            'audit_enabled' => ['required', 'boolean'],
            'allowed_roles' => ['required', 'array', 'min:1'],
            'allowed_roles.*' => ['string', 'in:'.implode(',', self::roles())],
            'export_retention_days' => ['required', 'integer', 'min:1', 'max:365'],
            'max_components' => ['required', 'integer', 'min:5', 'max:200'],
            'max_slides' => ['required', 'integer', 'min:1', 'max:200'],
            'concurrent_jobs_per_user' => ['required', 'integer', 'min:1', 'max:10'],
        ];
    }

    public function messages(): array
    {
        return [
            'allowed_roles.required' => 'Choose at least one role that may use AI reports.',
            'allowed_roles.min' => 'Choose at least one role that may use AI reports.',
        ];
    }

    /** @return list<string> */
    public static function roles(): array
    {
        return array_column(RoleCatalog::roles(), 'key');
    }
}
