@props(['entry'])

{{-- A document number that opens the Invoices page with that invoice, for people who can see invoices. --}}
@if($entry['invoice_no'] && Gate::any(['super-admin', 'invoice.tab']))
    <a href="{{ route('admin.invoices.index', ['search' => $entry['invoice_no']]) }}" target="_blank" rel="noopener"
        class="font-medium text-indigo-600 transition-colors hover:text-indigo-900">{{ $entry['document'] }}</a>
@else
    <span class="font-medium text-slate-900">{{ $entry['document'] }}</span>
@endif
