{{-- Invoice / Receipt buttons for one invoice outside the invoice table. They open the document in the shared preview modal (layouts/app). --}}
{{-- fill: stretch to the parent's width, so the buttons line up with other button stacks. --}}
@props(['invoice', 'stacked' => false, 'fill' => false])
@php
    $canInvoice = \Illuminate\Support\Facades\Gate::any(['super-admin', 'invoice.view invoice']);
    $canReceipt = \Illuminate\Support\Facades\Gate::any(['super-admin', 'invoice.view receipt']);
    $documents = collect();
    if ($canInvoice && $invoice->document_template_id) {
        $documents->push(['label' => 'Invoice', 'title' => 'Invoice: '.$invoice->invoice_no,
            'url' => route('admin.invoices.document-data', $invoice), 'class' => 'border-indigo-200/60 bg-indigo-50 text-indigo-700 hover:bg-indigo-100']);
    }
    if ($canReceipt) {
        $receipts = $invoice->transactions->whereNotNull('document_template_id')->values();
        foreach ($receipts as $index => $transaction) {
            $documents->push(['label' => $receipts->count() > 1 ? 'Receipt '.($index + 1) : 'Receipt', 'title' => 'Receipt: '.$transaction->receipt_no,
                'url' => route('admin.invoices.receipt-data', [$invoice, $transaction]), 'class' => 'border-emerald-200/60 bg-emerald-50 text-emerald-700 hover:bg-emerald-100']);
        }
    }
@endphp
@if($documents->isNotEmpty())
<div {{ $attributes->merge(['class' => 'grid gap-1.5 '.($fill ? 'w-full ' : 'w-max ').($stacked ? 'grid-cols-1' : 'grid-cols-2')]) }}>
    @foreach($documents as $document)
        <button type="button" x-data x-on:click.stop="window.openLeaseInvoiceDocument(@js($document['url']), @js($document['title']))"
            title="View {{ $document['title'] }}" aria-label="View {{ $document['title'] }}"
            class="inline-flex w-full items-center justify-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold shadow-sm transition-all {{ $document['class'] }}">
            <svg class="h-3.5 w-3.5" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
            <span>{{ $document['label'] }}</span>
        </button>
    @endforeach
</div>
@endif
