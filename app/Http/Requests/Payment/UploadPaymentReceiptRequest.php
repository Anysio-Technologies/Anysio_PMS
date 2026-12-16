<?php

namespace App\Http\Requests\Payment;

use Illuminate\Foundation\Http\FormRequest;

class UploadPaymentReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'attachment' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120', // 5 MB: phone photos of a receipt are often 2 to 4 MB.
            ],

            'transaction_ref' => [
                'nullable',
                'string',
                'max:100',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'attachment.required' => 'Choose a photo or PDF of your receipt.',
            'attachment.uploaded' => 'The receipt could not be uploaded. Use a file of 5 MB or less.',
            'attachment.max' => 'The receipt must be 5 MB or less.',
            'attachment.mimes' => 'The receipt must be a JPG, PNG or PDF file.',
        ];
    }
}
