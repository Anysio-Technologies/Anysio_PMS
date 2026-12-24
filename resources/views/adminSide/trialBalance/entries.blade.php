{{-- The transactions behind one account, shown inside its row on the Trial Balance. --}}
<div class="px-4 py-3">
    @if($entries->isEmpty())
        <p class="py-2 text-sm text-gray-500">Nothing happened in this account on this day.</p>
    @else
        <div class="overflow-x-auto rounded-lg border border-indigo-100 bg-white">
            <table class="w-full min-w-[820px] text-left text-sm">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500">
                    <tr>
                        <th class="px-3 py-2">Document</th><th class="px-3 py-2">What Happened</th><th class="px-3 py-2">Property / Unit / Room</th>
                        <th class="px-3 py-2">Payer</th><th class="px-3 py-2">Recorded By</th>
                        <th class="px-3 py-2 text-right">Debit</th><th class="px-3 py-2 text-right">Credit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach($entries as $entry)
                        <tr>
                            <td class="whitespace-nowrap px-3 py-2"><x-trial-balance.document :entry="$entry" /></td>
                            <td class="px-3 py-2 text-gray-700">{{ $entry['detail'] }}</td>
                            <td class="px-3 py-2 text-gray-700">{{ $entry['place'] ?? '-' }}</td>
                            <td class="px-3 py-2 text-gray-700">{{ $entry['party'] ?? '-' }}</td>
                            <td class="px-3 py-2 text-gray-700">{{ $entry['by'] ?? '-' }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-slate-900">{{ $entry['debit'] ? \App\Support\Money::amount($entry['debit']) : '-' }}</td>
                            <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums text-slate-900">{{ $entry['credit'] ? \App\Support\Money::amount($entry['credit']) : '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($entries->hasPages())
            <div class="mt-3 flex flex-wrap items-center gap-3 text-sm text-gray-500">
                @if(!$entries->onFirstPage())<x-form.secondary-button size="sm" data-page="{{ $entries->currentPage() - 1 }}">Previous</x-form.secondary-button>@endif
                <span>{{ number_format($entries->firstItem()) }} to {{ number_format($entries->lastItem()) }} of {{ number_format($entries->total()) }}</span>
                @if($entries->hasMorePages())<x-form.secondary-button size="sm" data-page="{{ $entries->currentPage() + 1 }}">Next</x-form.secondary-button>@endif
            </div>
        @endif
    @endif
</div>
