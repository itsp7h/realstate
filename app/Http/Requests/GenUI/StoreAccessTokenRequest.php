<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

class StoreAccessTokenRequest extends FormRequest
{
    public const LIFETIMES = [30, 90, 365, 0];   // days; 0 = does not expire

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:60'],
            'expires_in_days' => ['required', 'integer', 'in:'.implode(',', self::LIFETIMES)],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Name the assistant this connection is for, for example "Claude on my laptop".',
            'name.max' => 'Keep the name to 60 characters or fewer.',
            'expires_in_days.in' => 'Choose 30 days, 90 days, a year, or no expiry.',
        ];
    }
}
