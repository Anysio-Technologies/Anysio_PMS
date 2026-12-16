@props(['invoice'])

{{-- Tenant side: the payment proof for one invoice. Upload, waiting for review, rejected (upload again) or confirmed. --}}
@php
    $proof = $invoice->payments->sortByDesc('created_at')->first();
    $open = $invoice->getKey() && !$invoice->isVoid() && $invoice->amount_balance > 0;
    $state = match (true) {
        $invoice->isVoid() => 'none',
        (bool) $proof?->isPending() => 'pending',
        $open && $proof?->isRejected() => 'rejected',
        $open => 'upload',
        (bool) $proof?->isApproved() => 'confirmed',
        default => 'none',
    };
    $upload = [
        'action' => $open ? route('admin.payments.store', ['invoice' => $invoice]) : '',
        'invoiceNo' => $invoice->invoice_no,
        'balance' => number_format(($invoice->amount_balance ?? 0) / 100, 2),
    ];
    $badge = 'inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold border';
    $timezone = config('app.timezone');
@endphp

<div x-data {{ $attributes->merge(['class' => 'flex flex-col items-start gap-2']) }}>
    @if($state === 'upload')
        <x-form.primary-button type="button" class="min-h-[44px] w-full sm:w-auto" @click="$dispatch('open-proof-upload', {{ \Illuminate\Support\Js::from($upload) }})">
            <svg aria-hidden="true" class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3" /></svg>
            Upload payment proof
        </x-form.primary-button>
    @elseif($state === 'pending')
        <span class="{{ $badge }} bg-blue-50 text-blue-700 border-blue-200">
            <svg aria-hidden="true" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 7v5l3 2m6-2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
            Pending review
        </span>
        <p class="text-xs text-gray-600">Sent {{ $proof->created_at?->timezone($timezone)->format('d/m/Y, g:i A') }}. Your landlord is checking it.</p>
        <a href="{{ route('admin.payments.view-receipt', $proof) }}" target="_blank" rel="noopener"
            class="inline-flex min-h-[44px] items-center text-xs font-semibold text-indigo-600 underline hover:text-indigo-700 lg:min-h-0">View file</a>
    @elseif($state === 'rejected')
        <span class="{{ $badge }} bg-red-50 text-red-700 border-red-200">
            <svg aria-hidden="true" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 6l12 12M18 6L6 18" /></svg>
            Rejected
        </span>
        <p class="text-xs text-gray-600 whitespace-normal break-words">Reason: {{ $proof->rejection_reason ?: 'Not given. Please contact your landlord.' }}</p>
        <x-form.secondary-button class="min-h-[44px] w-full sm:w-auto" @click="$dispatch('open-proof-upload', {{ \Illuminate\Support\Js::from($upload) }})">
            Upload again
        </x-form.secondary-button>
    @elseif($state === 'confirmed')
        <span class="{{ $badge }} bg-emerald-50 text-emerald-700 border-emerald-200">
            <svg aria-hidden="true" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
            Confirmed
        </span>
        @if($proof->reviewed_at)
            <p class="text-xs text-gray-600">Confirmed {{ $proof->reviewed_at->timezone($timezone)->format('d/m/Y') }}.</p>
        @endif
    @else
        <span class="text-sm text-gray-500">—</span>
    @endif
</div>
