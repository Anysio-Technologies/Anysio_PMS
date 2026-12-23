@props(['type', 'place'])
{{-- Invoices of one property, unit or room: owner charges billed to it and its tenants' lease invoices. --}}
@canany(['super-admin', 'invoice.tab'])
<div {{ $attributes->merge(['class' => 'bg-white rounded-xl shadow-lg overflow-hidden border border-gray-100']) }}>
    <div class="p-6 border-b border-gray-100">
        <h2 class="text-lg font-semibold text-slate-900">Invoices</h2>
    </div>
    <x-table.invoice-table
        :endpoint="route('admin.invoices.place-rows', ['type' => $type, 'id' => $place->getKey()])"
        :show-tenant="true" :sortable="false" />
</div>
@endcanany
