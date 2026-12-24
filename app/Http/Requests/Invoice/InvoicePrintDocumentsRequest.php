<?php

namespace App\Http\Requests\Invoice;

use App\Services\InvoicePrintService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** One batch of invoices to download as documents. */
class InvoicePrintDocumentsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('super-admin') || Gate::allows('invoice.tab');
    }

    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'max:'.InvoicePrintService::BATCH_SIZE],
            'ids.*' => ['required', 'string', 'max:40', 'distinct'],
        ];
    }
}
