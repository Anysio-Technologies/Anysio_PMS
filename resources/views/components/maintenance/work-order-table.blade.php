@props(['orders', 'account' => null])
@php
    // The system admin is checking another account ($account), so its jobs can only be viewed.
    // Create Invoice on the list: tick completed jobs of the same payer to bill them on one invoice.
    $canInvoice = !$account && Gate::any(['super-admin', 'maintenance.complete']) && Gate::any(['super-admin', 'leases.add manual invoice']);
    $invoiceable = $canInvoice ? collect($orders->items())->filter->canBeInvoiced() : collect();
    $billLabel = function ($order) {
        if ($order->paid_by === 'tenant') {
            $lease = $order->chargedLease;
            return 'Tenant: '.($lease?->tenant?->user?->name ?? 'Not recorded').' · '.($lease?->leasable?->display_name ?? $order->leasable_name)
                .' · Lease '.($lease?->start_date?->format('d/m/Y') ?? '').' to '.($lease?->end_date?->format('d/m/Y') ?? '');
        }
        return 'Owner: '.($order->payerOwner()?->name ?? 'No owner assigned').' · '.$order->leasable_name;
    };
@endphp
<div x-data="{
        picked: [],
        key: null,
        label: '',
        get total() { return this.picked.reduce((sum, job) => sum + job.cents, 0) },
        money(cents) { return 'RM ' + (cents / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) },
        isPicked(id) { return this.picked.some(job => job.id === id) },
        toggle(job) {
            this.picked = this.isPicked(job.id) ? this.picked.filter(item => item.id !== job.id) : [...this.picked, job];
            this.key = this.picked.length ? this.picked[0].key : null;
            this.label = this.picked.length ? this.picked[0].label : '';
        },
        clear() { this.picked = []; this.key = null; this.label = ''; },
    }">
@if($invoiceable->isNotEmpty())
    <div x-show="picked.length" x-cloak class="sticky top-0 z-30 mb-4 flex shadow-md flex-col gap-3 rounded-xl border border-indigo-200 bg-indigo-50 p-4 sm:flex-row sm:items-center sm:justify-between" role="status">
        <div class="text-sm text-indigo-900">
            <p class="font-semibold"><span x-text="picked.length"></span> <span x-text="picked.length === 1 ? 'job' : 'jobs'"></span> ticked · Total <span x-text="money(total)"></span></p>
            <p class="mt-1" x-text="label"></p>
        </div>
        <div class="flex gap-2">
            <x-form.secondary-button type="button" x-on:click="clear()">Clear</x-form.secondary-button>
            <x-form.primary-button type="button" x-on:click="$dispatch('open-modal', 'invoice-maintenance')">Create Invoice</x-form.primary-button>
        </div>
    </div>
    <x-modal name="invoice-maintenance" :centered="true" :shake-on-backdrop="true">
        <x-form.form method="POST" :action="route('admin.maintenance.work-orders.invoice')" class="space-y-4 p-6">
            <input type="hidden" name="request_key" value="{{ (string) Str::uuid() }}">
            <template x-for="job in picked" :key="job.id"><input type="hidden" name="maintenance_ids[]" :value="job.id"></template>
            <div class="flex items-center justify-between gap-4">
                <h2 class="text-xl font-semibold">Create Invoice</h2>
                <button type="button" aria-label="Close Create Invoice" :disabled="loading" x-on:click="$dispatch('close-modal', 'invoice-maintenance')" class="rounded-md p-1 text-gray-400 hover:text-gray-600 disabled:opacity-50">
                    <svg class="h-6 w-6" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <p class="text-sm text-gray-600">One invoice is created with one line for each job below.</p>
            <p class="text-sm font-medium text-slate-900" x-text="label"></p>
            <div class="overflow-hidden rounded-lg border border-gray-200">
                <table class="w-full divide-y divide-gray-200 text-left text-sm">
                    <thead class="bg-gray-50"><tr>
                        <th class="px-4 py-2 text-xs font-semibold uppercase tracking-wider text-gray-500">Job</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold uppercase tracking-wider text-gray-500">Amount</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="job in picked" :key="job.id">
                            <tr><td class="px-4 py-2"><span class="block text-xs text-gray-500" x-text="job.number"></span><span x-text="job.title"></span></td>
                                <td class="px-4 py-2 text-right" x-text="money(job.cents)"></td></tr>
                        </template>
                    </tbody>
                    <tfoot class="bg-gray-50"><tr>
                        <td class="px-4 py-2 font-semibold">Total</td><td class="px-4 py-2 text-right font-semibold" x-text="money(total)"></td>
                    </tr></tfoot>
                </table>
            </div>
            <x-maintenance.invoice-remarks />
            <div class="flex justify-end gap-2">
                <x-form.secondary-button type="button" ::disabled="loading" x-on:click="$dispatch('close-modal', 'invoice-maintenance')">Cancel</x-form.secondary-button>
                <x-form.primary-button loading="loading">Create invoice</x-form.primary-button>
            </div>
        </x-form.form>
    </x-modal>
@endif
<x-data-table :collection="$orders" :columns="['Work order / item', 'Property / Unit / Room', 'Location', 'Source', 'Assigned Staff', 'Status', 'Created']" :overflowVisible="true">
    <x-slot name="header">
        <div class="flex justify-end">
            <x-form.form method="GET" :action="route('admin.maintenance.work-orders.index')" class="flex flex-wrap items-center gap-4">
                @if($account)<input type="hidden" name="management_user_id" value="{{ $account->id }}">@endif
                <x-table.search placeholder="Search by item, reference, property or customer..." :isAdvanceSearch="false" :showStatusField="true"
                    :statusOptions="['' => 'All statuses', 'pending' => 'Pending', 'maintaining' => 'Maintaining', 'completed' => 'Completed', 'uninvoiced' => 'Completed, not invoiced', 'unpaid' => 'Completed, not paid']" />
            </x-form.form>
        </div>
    </x-slot>
    @foreach($orders as $order)
        @php
            $lease = $order->lease;
            $leasableRoute = match ($order->leasable_type) {
                \App\Models\Property::class => 'admin.properties.show',
                \App\Models\Unit::class => 'admin.units.show',
                \App\Models\Room::class => 'admin.rooms.show',
                default => null,
            };
        @endphp
        <tr class="cursor-pointer transition-colors hover:!bg-indigo-50" onclick="if (!event.target.closest('a, button, input')) window.location.href = @js(route('admin.maintenance.work-orders.show', $order))">
            <td class="px-6 py-4 text-sm"><span class="block break-all text-xs text-gray-500">{{ $order->maintenance_number }}</span><a href="{{ route('admin.maintenance.work-orders.show', $order) }}" class="font-medium text-slate-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-500">{{ $order->title }}</a><span class="block text-gray-500">Qty: {{ $order->qty ?? 1 }}</span></td>
            <td class="px-6 py-4 text-sm">
                @if($order->leasable && $leasableRoute)
                    <a href="{{ route($leasableRoute, $order->leasable_id) }}" class="font-semibold text-indigo-600 hover:text-indigo-900 hover:underline">{{ $order->leasable_name }}</a>
                    <div class="text-sm text-gray-400 italic">{{ $order->leasable_type_label }}</div>
                @elseif($order->isOutsider())
                    <span class="font-semibold text-slate-900">{{ $order->leasable_name }}</span>
                    <span class="ml-1 inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-medium text-amber-700 ring-1 ring-inset ring-amber-200">Outsider</span>
                    <div class="text-xs text-gray-500">{{ $order->customer_phone }}</div>
                    <div class="max-w-xs truncate text-xs text-gray-500" title="{{ $order->location_snapshot }}">{{ $order->location_snapshot }}</div>
                @else
                    <span class="text-gray-700">{{ $order->location_snapshot ?: 'Not recorded' }}</span>
                @endif
            </td>
            <td class="px-6 py-4 text-sm text-gray-500">{{ $order->location_detail ?: 'Not recorded' }}</td>
            <td class="px-6 py-4 text-sm text-gray-500">
                <x-maintenance.source :order="$order" :read-only="(bool) $account" />
            </td>
            <td class="px-6 py-4 text-sm text-gray-700">{{ $order->contractor_name ?: 'Unassigned' }}</td>
            <td class="px-6 py-4"><x-maintenance.status :status="$order->status" />@if($order->invoice && !$order->invoice->isVoid())<x-maintenance.payment-badge :invoice="$order->invoice" class="mt-1" />@elseif($order->canBeInvoiced())<span class="mt-1 inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-xs font-semibold uppercase text-amber-700 ring-1 ring-inset ring-amber-200">Not invoiced</span>@elseif($order->invoice)<x-maintenance.payment-badge :invoice="$order->invoice" class="mt-1" />@endif</td>
            <td class="px-6 py-4 text-sm text-gray-500">{{ $order->created_at?->timezone('Asia/Kuala_Lumpur')->format('d/m/Y') }}</td>
            <td class="px-6 py-4 text-center text-sm" onclick="event.stopPropagation()">
                <div class="flex items-center justify-center gap-2">
                @if($canInvoice && $order->canBeInvoiced())
                    @php
                        $job = ['id' => $order->id, 'key' => $order->billKey(), 'label' => $billLabel($order), 'number' => $order->maintenance_number, 'title' => $order->title, 'cents' => (int) $order->charge_cents];
                    @endphp
                    <label class="inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-lg bg-indigo-50 hover:bg-indigo-100" :class="key !== null && key !== @js($job['key']) ? 'cursor-not-allowed opacity-40' : ''">
                    <input type="checkbox" class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-40"
                        aria-label="Tick {{ $order->maintenance_number }} to invoice" data-invoice-job="{{ $order->id }}"
                        :checked="isPicked(@js($order->id))" :disabled="key !== null && key !== @js($job['key'])"
                        :title="key !== null && key !== @js($job['key']) ? 'Paid by someone else. One invoice bills one payer.' : 'Tick to add to one invoice'"
                        x-on:change="toggle(@js($job))">
                    </label>
                @endif
                    <x-maintenance.row-actions :order="$order" :read-only="(bool) $account" />
                </div>
            </td>
        </tr>
    @endforeach
</x-data-table>
</div>
