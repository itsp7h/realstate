<?php

namespace App\Http\Requests\GenUI;

use App\Models\GenUI\Document;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A report's own page (/ai-reports/{document}/view): which version, which
 * saved figures and which view to open it with. "opened" is the one-time
 * token the tab that opened it waits on to hear the report is on screen.
 */
class ReportPageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $doc = $this->route('document');
        $max = $doc instanceof Document ? max(1, (int) $doc->current_version) : null;

        return [
            'version' => array_filter(['nullable', 'integer', 'min:1', $max ? "max:{$max}" : null]),
            'snapshot' => ['nullable', 'string', 'size:26', 'regex:/^[0-9a-z]+$/'],
            'view' => ['nullable', 'string', 'in:live,a4,slides,player'],
            'opened' => ['nullable', 'string', 'max:20', 'regex:/^[0-9a-z]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'version.integer' => 'The version must be a whole number.',
            'version.max' => 'That version of the report does not exist yet.',
            'snapshot.size' => 'That saved copy of the figures does not exist.',
            'snapshot.regex' => 'That saved copy of the figures does not exist.',
            'view.in' => 'The view must be live, a4, slides or player.',
            'opened.regex' => 'The link that opened this report is not valid.',
        ];
    }
}
