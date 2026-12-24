<?php

namespace App\Http\Requests\Invoice;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** The invoices offered in the Print All Invoices window, by invoice date. */
class InvoicePrintListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('super-admin') || Gate::allows('invoice.tab');
    }

    public function rules(): array
    {
        return [
            'print_from' => ['required', 'date_format:Y-m-d'],
            'print_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:print_from'],
        ];
    }

    public function messages(): array
    {
        return [
            'print_from.*' => 'Choose a From date.',
            'print_to.after_or_equal' => 'The To date must be the same as or after the From date.',
            'print_to.*' => 'Choose a To date.',
        ];
    }
}
