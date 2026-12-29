<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class TerminateLeaseContractRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $start = $this->route('lease_contract')->lease_start_date?->toDateString();

        return [
            'terminated_on'      => array_filter(['required', 'date', $start ? "after_or_equal:{$start}" : null]),
            'termination_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'terminated_on.required'       => 'Enter the date the contract ends.',
            'terminated_on.after_or_equal' => 'The termination date cannot be before the lease started.',
            'termination_reason.max'       => 'Keep the reason under 500 characters.',
        ];
    }
}
