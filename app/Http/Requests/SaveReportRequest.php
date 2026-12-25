<?php

namespace App\Http\Requests;

use App\Services\Reports\Topics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The outside of a report. What is inside "definition" is checked against the approved list by ReportDefinition. */
class SaveReportRequest extends FormRequest
{
    /** The controller checks the permission for the action itself. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => is_string($this->name) ? trim($this->name) : $this->name]);
    }

    public function rules(Topics $topics): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'topic' => [$this->route('report') ? 'exclude' : 'required', 'string', Rule::in(array_keys($topics->allowed()))],
            'is_shared' => ['required', 'boolean'],
            'definition' => ['required', 'array'],
            'definition.columns' => ['required', 'array', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Enter a report name.',
            'topic.in' => 'Choose the data to show.',
            'definition.columns.required' => 'Tick at least one column.',
            'definition.columns.min' => 'Tick at least one column.',
        ];
    }
}
