@props(['statement', 'account' => null])
{{-- One page of the statement: oldest first, with a running balance. $account is who it is for, once a place or lease is chosen. --}}
@php
    $money = fn (int $cents) => \App\Support\Money::amount($cents);
    $page = $statement['page'];
    $columns = $account ? 6 : 7;
    $period = ($statement['from']?->format('d/m/Y') ?? 'Beginning').' to '.$statement['to']->format('d/m/Y');
@endphp

<section id="invoice-statement" class="bg-white">
    <dl class="mb-4 grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
        @if($account)
            <div><dt class="text-slate-500">Property / Unit / Room</dt><dd class="font-medium text-slate-900">{{ $account['place'] ?: '-' }}</dd></div>
            <div><dt class="text-slate-500">Name</dt><dd class="font-medium text-slate-900">{{ $account['name'] ?: '-' }}</dd></div>
        @endif
        <div><dt class="text-slate-500">Period</dt><dd class="font-medium text-slate-900">{{ $period }}</dd></div>
        <div>
            <dt class="text-slate-500">Balance on {{ $statement['to']->format('d/m/Y') }}</dt>
            <dd class="text-lg font-semibold tabular-nums text-slate-900">RM {{ $money($statement['closing']) }}</dd>
            @if($account && $account['wallet'])<dd class="text-xs text-slate-500">Wallet balance RM {{ $money($account['wallet']) }}, not deducted here</dd>@endif
        </div>
    </dl>

    <div class="overflow-x-auto">
        <table class="min-w-full text-left text-sm">
            <caption class="sr-only">Charges and payments, oldest first</caption>
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                <tr>
                    <th scope="col" class="px-4 py-3">Date</th>
                    @unless($account)<th scope="col" class="px-4 py-3">Unit / Billed To</th>@endunless
                    <th scope="col" class="px-4 py-3">Doc No.</th>
                    <th scope="col" class="px-4 py-3">Description</th>
                    <th scope="col" class="px-4 py-3 text-right">Debit (RM)</th>
                    <th scope="col" class="px-4 py-3 text-right">Credit (RM)</th>
                    <th scope="col" class="px-4 py-3 text-right">Balance (RM)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 text-slate-900">
                <tr class="text-slate-600">
                    <td class="whitespace-nowrap px-4 py-3">{{ $page->currentPage() === 1 ? $statement['from']?->format('d/m/Y') : '' }}</td>
                    <td colspan="{{ $columns - 2 }}" class="px-4 py-3">{{ $page->currentPage() === 1 ? 'Balance B/F' : 'Balance from the page before' }}</td>
                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $money($statement['opening']) }}</td>
                </tr>
                @forelse($statement['rows'] as $row)
                    <tr class="align-top">
                        <td class="whitespace-nowrap px-4 py-3">{{ $row['date']->format('d/m/Y') }}</td>
                        @unless($account)<td class="px-4 py-3">{{ $row['place'] ?? '-' }}<div class="text-xs text-slate-500">{{ $row['party'] }}</div></td>@endunless
                        <td class="whitespace-nowrap px-4 py-3">{{ $row['doc_no'] }}</td>
                        <td class="min-w-[14rem] px-4 py-3">{{ $row['description'] }}@if($row['detail'])<div class="text-xs text-slate-500">{{ $row['detail'] }}</div>@endif</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $money($row['debit']) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $money($row['credit']) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $money($row['balance']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $columns }}" class="px-6 py-10 text-center text-slate-500">No invoices or payments in this period.</td></tr>
                @endforelse
            </tbody>
            @if($page->currentPage() >= $page->lastPage())
                <tfoot class="border-t border-gray-300 font-semibold text-slate-900">
                    <tr>
                        <td colspan="{{ $columns - 3 }}" class="px-4 py-3">Total</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $money($statement['debits']) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $money($statement['credits']) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">{{ $money($statement['closing']) }}</td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
    @if($page->hasPages())<div data-statement-pagination class="border-t border-gray-100 p-4">{{ $page->links() }}</div>@endif
</section>
