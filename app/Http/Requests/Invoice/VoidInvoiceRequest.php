<?php
namespace App\Http\Requests\Invoice;

use Illuminate\Foundation\Http\FormRequest;

class VoidInvoiceRequest extends FormRequest
{
    public function rememberModal(\App\Models\Invoice $invoice): void
    {
        session()->flash('failed_modal', [
            'id' => 'invoice-void',
            'invoice_id' => $invoice->id,
            'invoice_number' => $invoice->invoice_no,
            'lease_id' => $invoice->lease_id,
        ]);
    }

    /** What was really received, in cents, when Wrong payment received is ticked; otherwise null. */
    public function receivedCents(): ?int
    {
        return $this->boolean('wrong_payment') ? (int) round((float) $this->input('received_amount') * 100) : null;
    }

    /** Shared with voiding from the Check Out window. */
    public static function wrongPaymentRules(): array
    {
        return [
            'wrong_payment' => ['nullable', 'boolean'],
            'received_amount' => ['nullable', 'required_if_accepted:wrong_payment', 'numeric', 'min:0', 'max:99999999', 'decimal:0,2'],
        ];
    }

    public static function wrongPaymentMessages(): array
    {
        return [
            'received_amount.required_if_accepted' => 'Enter the actual amount received. Enter 0 if nothing was received.',
            'received_amount.*' => 'Enter the actual amount received as a number with up to 2 decimals, e.g. 17.00.',
        ];
    }

    public function messages(): array
    {
        return self::wrongPaymentMessages();
    }

    protected function failedValidation(\Illuminate\Contracts\Validation\Validator $validator)
    {
        $invoice = $this->route('invoice');
        if ($invoice instanceof \App\Models\Invoice) $this->rememberModal($invoice);
        session()->flash('error', $validator->errors()->first());
        parent::failedValidation($validator);
    }

    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']] + self::wrongPaymentRules();
    }
}
