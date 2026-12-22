@props(['invoice'])

{{-- Invoice and receipt preview buttons for one invoice. Eager load documentTemplate,
     items.feeType, transactions.documentTemplate and transactions.approver first. --}}
@php
    $invoiceItems = $invoice->items->map(fn ($item) => [
        'name' => $item->feeType?->name ?? 'Item',
        'description' => $item->description,
        'amount' => \App\Support\Money::amount($item->amount),
    ]);
    $invoiceVariables = app(\App\Services\InvoiceService::class)->getInvoiceVariables($invoice);
    $receipts = $invoice->transactions->filter(fn ($receipt) => $receipt->documentTemplate);
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-wrap gap-2']) }}>
    @if($invoice->documentTemplate)
        <div x-data="{ invNo: @js($invoice->invoice_no), content: @js($invoice->documentTemplate->html_template ?? ''), vars: @js($invoiceVariables), items: @js($invoiceItems) }">
            <x-buttons.preview-doc type="invoice" color="indigo" titleExpr="'Invoice: ' + invNo"
                contentExpr="content" variablesExpr="vars" itemsExpr="items" buttonTextExpr="invNo" />
        </div>
    @endif

    @foreach($receipts as $receipt)
        @php
            $paymentDate = $receipt->payment_date ? \Carbon\Carbon::parse($receipt->payment_date) : $receipt->created_at;
            $receiptVariables = array_merge($invoiceVariables, [
                'receipt_no' => $receipt->receipt_no ?? '—',
                'amount_paid' => number_format(($receipt->amount_paid ?? 0) / 100, 2),
                'payment_date' => $paymentDate?->format('d/m/Y') ?? '—',
                'payment_method' => $receipt->payment_method ?? '—',
                'reference_no' => $receipt->transaction_ref ?? '—',
                'issued_by_name' => $receipt->approver?->name ?? 'N/A',
                'issued_by_email' => $receipt->approver?->email ?? 'N/A',
            ]);
            $extra = [
                'receiptNo' => $receipt->receipt_no ?? 'Receipt',
                'paymentDate' => $paymentDate?->format('d/m/Y') ?? '—',
                'receiptVariables' => $receiptVariables,
                'paidAmount' => number_format(($receipt->amount_paid ?? 0) / 100, 2, '.', ''),
                'invoiceNo' => $invoice->invoice_no,
                'invoiceTotal' => number_format(($invoice->total_amount ?? 0) / 100, 2, '.', ''),
            ];
        @endphp
        <div x-data="{ rNo: @js($receipt->receipt_no ?? 'Receipt'), rContent: @js($receipt->documentTemplate->html_template ?? ''), invVars: @js($invoiceVariables), invItems: @js($invoiceItems), extraData: @js($extra) }">
            <x-buttons.preview-doc type="receipt" color="emerald" titleExpr="'Receipt: ' + rNo"
                contentExpr="rContent" variablesExpr="invVars" itemsExpr="invItems" buttonTextExpr="rNo" extraExpr="extraData" />
        </div>
    @endforeach

    @if(!$invoice->documentTemplate && $receipts->isEmpty())
        <span class="text-sm text-gray-400">No documents available.</span>
    @endif
</div>
