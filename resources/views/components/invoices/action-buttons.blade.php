{{-- Record Payment / Void for one invoice outside the invoice table. Needs <x-invoices.action-modals /> once on the page. --}}
@props(['invoice', 'stacked' => false, 'fill' => false])
@php
    $status = strtolower((string) $invoice->status);
    $canPay = in_array($status, ['unpaid', 'partial', 'overdue'], true) && $invoice->amount_balance > 0;
    $canVoid = in_array($status, ['unpaid', 'partial', 'paid', 'overdue'], true);
    $owner = $invoice->isOwnerInvoice() ? $invoice->user : $invoice->lease?->tenant?->user;
    $payment = [
        'id' => $invoice->id, 'invoiceNo' => $invoice->invoice_no, 'dueDate' => $invoice->due_date?->toDateString(),
        'totalAmount' => number_format($invoice->amount_balance / 100, 2), 'invoiceTotal' => \App\Support\Money::amount($invoice->total_amount),
        'previouslyPaid' => \App\Support\Money::amount($invoice->amount_paid),
        'invoiceItems' => $invoice->items->map(fn ($item) => ['id' => $item->id, 'name' => $item->feeType?->name ?? 'Item',
            'description' => $item->description, 'amount' => \App\Support\Money::amount($item->amount)])->values()->all(),
        'walletBalance' => number_format((int) ($owner?->wallet?->balance ?? 0) / 100, 2),
        'actionUrl' => route('admin.invoices.payment', $invoice->id),
    ];
    $showPay = $canPay && \Illuminate\Support\Facades\Gate::any(['super-admin', 'invoice.record payment']);
    $showVoid = $canVoid && \Illuminate\Support\Facades\Gate::any(['super-admin', 'invoice.void']);
    $void = ['actionUrl' => route('admin.invoices.void', $invoice->id), 'invoiceNumber' => $invoice->invoice_no, 'leaseId' => $invoice->lease_id];
@endphp
@if($showPay || $showVoid)
{{-- A grid as wide as its widest button, so both buttons are always the same size. --}}
<div {{ $attributes->merge(['class' => 'grid gap-1.5 '.($fill ? 'w-full ' : 'w-max ').($stacked || !($showPay && $showVoid) ? 'grid-cols-1' : 'grid-cols-2')]) }}>
    @if($showPay)
        <button type="button" x-data x-on:click.stop="$dispatch('open-payment', @js($payment))"
            class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-emerald-200/60 bg-emerald-50 px-3 py-1.5 text-xs font-semibold text-emerald-700 shadow-sm transition-all hover:bg-emerald-100">
            <svg class="h-3.5 w-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" /></svg>
            <span>Record Payment</span>
        </button>
    @endif
    @if($showVoid)
        <button type="button" x-data x-on:click.stop="$dispatch('open-void-modal', @js($void))"
            class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg border border-rose-200/60 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 shadow-sm transition-all hover:bg-rose-100">
            <svg class="h-3.5 w-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
            <span>Void</span>
        </button>
    @endif
</div>
@endif
