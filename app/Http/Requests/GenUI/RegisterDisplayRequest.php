<?php

namespace App\Http\Requests\GenUI;

use Illuminate\Foundation\Http\FormRequest;

class RegisterDisplayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:60'],
            'device' => ['nullable', 'string', 'in:desktop,tablet,mobile,tv'],
            'client' => ['nullable', 'string', 'max:300'],
            'viewport_w' => ['nullable', 'integer', 'min:200', 'max:10000'],
            'viewport_h' => ['nullable', 'integer', 'min:200', 'max:10000'],
            'capabilities' => ['nullable', 'array', 'max:20'],
            'capabilities.*' => ['string', 'max:40'],
        ];
    }
}
