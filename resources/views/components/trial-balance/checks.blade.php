@props(['checks'])

@php
    $icons = ['ok' => ['bg-emerald-100 text-emerald-800', '✓'], 'info' => ['bg-blue-100 text-blue-800', 'i'],
        'warn' => ['bg-amber-100 text-amber-800', '!'], 'bad' => ['bg-rose-100 text-rose-800', '!']];
@endphp

<ul class="divide-y divide-gray-100">
    @foreach($checks as $item)
        <li x-data="{ open: false }" class="py-3">
            <div class="flex items-center gap-3">
                <span aria-hidden="true" class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-xs font-bold {{ $icons[$item['level']][0] }}">{{ $icons[$item['level']][1] }}</span>
                <span class="min-w-0 flex-1 text-sm text-gray-700">{{ $item['title'] }}</span>
                @if($item['count'])
                    <span class="text-sm font-semibold tabular-nums text-slate-900">{{ number_format($item['count']) }}</span>
                    <button type="button" @click="open = !open" :aria-expanded="open" class="whitespace-nowrap text-sm font-medium text-indigo-600 transition-colors hover:text-indigo-900 print:hidden">
                        <span x-text="open ? 'Hide' : 'Show'">Show</span>
                    </button>
                @else
                    <span class="text-sm text-gray-500">None</span>
                @endif
            </div>
            @if($item['count'])
                <ul x-show="open" x-cloak class="mt-2 divide-y divide-gray-100 rounded-lg border border-gray-100 bg-gray-50 px-3">
                    @foreach($item['rows'] as $row)
                        <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 py-2 text-sm">
                            <div class="min-w-0">
                                <x-trial-balance.document :entry="$row" />
                                <span class="text-gray-500">{{ collect([$row['place'], $row['party']])->filter()->implode(', ') }}</span>
                                <p class="break-words text-gray-700">{{ $row['detail'] }}</p>
                            </div>
                            @if($row['amount'])<span class="whitespace-nowrap tabular-nums text-slate-900">{{ $row['amount'] }}</span>@endif
                        </li>
                    @endforeach
                    @if($item['count'] > $item['rows']->count())
                        <li class="py-2 text-xs text-gray-500">Showing the first {{ $item['rows']->count() }} records.</li>
                    @endif
                </ul>
            @endif
        </li>
    @endforeach
</ul>
