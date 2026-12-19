<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ScanSsmCertificateRequest extends FormRequest
{
    /** @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            // 5 MB: SSM's own PDFs are small, and photos are made smaller in the browser before they are sent.
            'certificate' => ['required', 'file', 'max:5120', 'mimes:jpeg,jpg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf'],
        ];
    }

    public function messages(): array
    {
        return ['certificate.mimes' => 'Upload a photo (JPG, PNG, WEBP) or PDF of the SSM certificate.',
            'certificate.mimetypes' => 'Upload a photo (JPG, PNG, WEBP) or PDF of the SSM certificate.'];
    }
}
