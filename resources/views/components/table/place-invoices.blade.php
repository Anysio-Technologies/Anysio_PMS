@props(['type', 'place'])
{{-- Invoices of one property, unit or room: owner charges billed to it and its tenants' lease invoices. --}}
@canany(['super-admin', 'invoice.tab'])
<div {{ $attributes->merge(['class' => 'bg-white rounded-xl shadow-lg overflow-hidden border border-gray-100']) }}>
    <div class="flex flex-wrap items-center justify-between gap-3 p-6 border-b border-gray-100">
        <h2 class="text-lg font-semibold text-slate-900">Invoices</h2>
        @if(app(\App\Services\PlaceStatementService::class)->availableFor($place, get_effective_user(), Gate::allows('super-admin')))
            <x-form.secondary-button :href="route('admin.invoices.place-statement', ['type' => $type, 'id' => $place->getKey()])">View Statement</x-form.secondary-button>
        @endif
    </div>
    <x-table.invoice-table
        :endpoint="route('admin.invoices.place-rows', ['type' => $type, 'id' => $place->getKey()])"
        :show-tenant="true" :sortable="false" />
</div>
@endcanany
