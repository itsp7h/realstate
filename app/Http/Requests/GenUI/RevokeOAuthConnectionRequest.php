<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Disconnecting an app connected by sign-in. Without user_id it is the
 * signed-in person's own app; with one, an admin is cutting off someone else's
 * (the controller refuses anyone else with a 404).
 */
class RevokeOAuthConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['nullable', 'integer', 'min:1', 'exists:users,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.integer' => 'That person could not be identified. Reload the page and try again.',
            'user_id.exists' => 'That person no longer has an account. Reload the page to see current connections.',
        ];
    }
}
