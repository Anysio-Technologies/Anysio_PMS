<x-app-layout>
    @php
        $maxDay = max(1, max($perDay ?: [0]));
        $maxChapter = max(1, max($chapters ?: [0]));
        $maxTool = max(1, (int) $tools->max('times'));
    @endphp

    <div class="max-w-page mx-auto px-4 sm:px-6 lg:px-8 pb-12">
        <div class="mt-8 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold text-slate-900 tracking-tight">Chatbot Stats</h1>
                <p class="mt-2 text-sm text-gray-500">What people ask the Anysio Assistant, and what it could not answer. Questions are kept for 90 days.</p>
            </div>
            <nav class="inline-flex rounded-md border border-gray-200 bg-white p-0.5 text-sm" aria-label="Time range">
                @foreach ($ranges as $range)
                    <a href="{{ route('admin.chatbot-stats.index', ['days' => $range]) }}"
                       @if ($range === $days) aria-current="page" @endif
                       class="rounded px-3 py-1.5 {{ $range === $days ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50' }}">
                        Last {{ $range }} days
                    </a>
                @endforeach
            </nav>
        </div>

        {{-- Headline numbers --}}
        <div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4 xl:grid-cols-7">
            @foreach ([
                ['Questions', number_format($total), 'asked in this period'],
                ['People', number_format($askers), 'who asked at least once'],
                ['Not answered', number_format($unanswered), $unansweredRate.'% found no handbook chapter and used no lookup'],
                ['Needs data', number_format($needsData), 'needed record data no lookup could give'],
                ['Not helpful', number_format($notHelpful), 'answers marked not helpful ('.number_format($helpful).' marked helpful)'],
                ['Record lookups', number_format($lookupCount), 'leases and invoices checked by the chatbot'],
                ['Tokens', number_format($tokens), 'used by the AI, about '.number_format($tokensPerQuestion).' per question'],
            ] as [$label, $value, $note])
                <div class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                    <p class="text-xs font-semibold uppercase text-gray-500">{{ $label }}</p>
                    <p class="mt-2 text-3xl font-bold text-slate-900">{{ $value }}</p>
                    <p class="mt-1 text-xs text-gray-500">{{ $note }}</p>
                </div>
            @endforeach
        </div>

        {{-- Questions per day --}}
        <section class="mt-6 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
            <h2 class="text-sm font-semibold uppercase text-gray-500">Questions per day</h2>
            @if ($total === 0)
                <p class="mt-4 text-sm text-gray-500">No questions in this period.</p>
            @else
                <div class="mt-4 flex h-40 items-end gap-0.5 border-b border-gray-200" role="img"
                     aria-label="Questions per day, highest {{ $maxDay }}">
                    @foreach ($perDay as $date => $count)
                        <div class="group relative flex h-full flex-1 items-end justify-center">
                            <div class="w-full max-w-[18px] rounded-t bg-indigo-500 group-hover:bg-indigo-700"
                                 style="height: {{ $count ? max(4, round($count / $maxDay * 100)) : 0 }}%"></div>
                            <div class="pointer-events-none absolute bottom-full mb-1 hidden whitespace-nowrap rounded bg-slate-800 px-2 py-1 text-xs text-white group-hover:block">
                                {{ \Carbon\Carbon::parse($date)->format('d M') }}: {{ $count }} {{ \Illuminate\Support\Str::plural('question', $count) }}
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-1 flex justify-between text-xs text-gray-400">
                    <span>{{ \Carbon\Carbon::parse(array_key_first($perDay))->format('d M') }}</span>
                    <span>{{ \Carbon\Carbon::parse(array_key_last($perDay))->format('d M') }}</span>
                </div>
            @endif
        </section>

        {{-- Not answered: the most useful list --}}
        <section class="mt-6 rounded-xl border border-gray-100 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-5 py-4">
                <h2 class="text-sm font-semibold uppercase text-gray-500">Questions it could not answer</h2>
                <p class="mt-1 text-xs text-gray-500">No handbook chapter matched and no lookup ran. Add a chapter for these, or a new lookup if they are about a specific record.</p>
            </div>
            @if ($unansweredQuestions->isEmpty())
                <p class="px-5 py-4 text-sm text-gray-500">Every question in this period found something to answer from.</p>
            @else
                <table class="w-full divide-y divide-gray-100 text-left text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500">
                        <tr><th class="px-5 py-2">Question</th><th class="px-5 py-2 text-right">Times</th><th class="px-5 py-2 text-right">People</th><th class="px-5 py-2 text-right">Last asked</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($unansweredQuestions as $row)
                            <tr>
                                <td class="px-5 py-2"><a href="{{ route('admin.chatbot-stats.show', $row['latest_id']) }}" class="text-slate-800 hover:text-indigo-700 hover:underline">{{ $row['question'] }}</a></td>
                                <td class="px-5 py-2 text-right tabular-nums">{{ $row['times'] }}</td>
                                <td class="px-5 py-2 text-right tabular-nums">{{ $row['askers'] }}</td>
                                <td class="px-5 py-2 text-right text-gray-500">{{ $row['last_asked']->format('d M Y, H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        {{-- Needs data: which lookup to build next --}}
        <section class="mt-6 rounded-xl border border-gray-100 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-5 py-4">
                <h2 class="text-sm font-semibold uppercase text-gray-500">Questions that needed record data</h2>
                <p class="mt-1 text-xs text-gray-500">The chatbot found how-to help but no lookup gave the facts about this person's record (an amount, a date, a status). These tell you which lookup to build next.</p>
            </div>
            @if ($needsDataQuestions->isEmpty())
                <p class="px-5 py-4 text-sm text-gray-500">None in this period.</p>
            @else
                <table class="w-full divide-y divide-gray-100 text-left text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500">
                        <tr><th class="px-5 py-2">Question</th><th class="px-5 py-2 text-right">Times</th><th class="px-5 py-2 text-right">People</th><th class="px-5 py-2 text-right">Last asked</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($needsDataQuestions as $row)
                            <tr>
                                <td class="px-5 py-2"><a href="{{ route('admin.chatbot-stats.show', $row['latest_id']) }}" class="text-slate-800 hover:text-indigo-700 hover:underline">{{ $row['question'] }}</a></td>
                                <td class="px-5 py-2 text-right tabular-nums">{{ $row['times'] }}</td>
                                <td class="px-5 py-2 text-right tabular-nums">{{ $row['askers'] }}</td>
                                <td class="px-5 py-2 text-right text-gray-500">{{ $row['last_asked']->format('d M Y, H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <section class="mt-6 rounded-xl border border-gray-100 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-5 py-4">
                <h2 class="text-sm font-semibold uppercase text-gray-500">Answers marked not helpful</h2>
                <p class="mt-1 text-xs text-gray-500">The person who asked clicked the thumbs down. Read the answer, then fix or add the handbook chapter it should have used.</p>
            </div>
            @if ($notHelpfulQuestions->isEmpty())
                <p class="px-5 py-4 text-sm text-gray-500">None in this period.</p>
            @else
                <table class="w-full divide-y divide-gray-100 text-left text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500">
                        <tr><th class="px-5 py-2">Question</th><th class="px-5 py-2 text-right">Times</th><th class="px-5 py-2 text-right">People</th><th class="px-5 py-2 text-right">Last asked</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($notHelpfulQuestions as $row)
                            <tr>
                                <td class="px-5 py-2"><a href="{{ route('admin.chatbot-stats.show', $row['latest_id']) }}" class="text-slate-800 hover:text-indigo-700 hover:underline">{{ $row['question'] }}</a></td>
                                <td class="px-5 py-2 text-right tabular-nums">{{ $row['times'] }}</td>
                                <td class="px-5 py-2 text-right tabular-nums">{{ $row['askers'] }}</td>
                                <td class="px-5 py-2 text-right text-gray-500">{{ $row['last_asked']->format('d M Y, H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            {{-- Handbook chapters --}}
            <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase text-gray-500">Handbook chapters used most</h2>
                @forelse ($chapters as $title => $times)
                    <div class="group mt-3" title="{{ $title }}: used in {{ $times }} {{ \Illuminate\Support\Str::plural('answer', $times) }}">
                        <div class="flex justify-between gap-3 text-sm">
                            <span class="truncate text-slate-800">{{ $title }}</span>
                            <span class="tabular-nums text-gray-500">{{ $times }}</span>
                        </div>
                        <div class="mt-1 h-1.5 rounded bg-gray-100">
                            <div class="h-1.5 rounded bg-indigo-500 group-hover:bg-indigo-700" style="width: {{ max(2, round($times / $maxChapter * 100)) }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="mt-4 text-sm text-gray-500">No chapters used in this period.</p>
                @endforelse
            </section>

            {{-- Lookups --}}
            <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                <h2 class="text-sm font-semibold uppercase text-gray-500">Record lookups</h2>
                @forelse ($tools as $tool)
                    <div class="group mt-3" title="{{ $tool['label'] }}: {{ $tool['times'] }} times{{ $tool['failed'] ? ', '.$tool['failed'].' failed' : '' }}">
                        <div class="flex justify-between gap-3 text-sm">
                            <span class="text-slate-800">{{ $tool['label'] }}</span>
                            <span class="tabular-nums text-gray-500">
                                {{ $tool['times'] }}
                                @if ($tool['failed'])<span class="text-red-600">({{ $tool['failed'] }} failed)</span>@endif
                            </span>
                        </div>
                        <div class="mt-1 h-1.5 rounded bg-gray-100">
                            <div class="h-1.5 rounded bg-indigo-500 group-hover:bg-indigo-700" style="width: {{ max(2, round($tool['times'] / $maxTool * 100)) }}%"></div>
                        </div>
                    </div>
                @empty
                    <p class="mt-4 text-sm text-gray-500">No lookups in this period.</p>
                @endforelse
            </section>
        </div>

        {{-- Most asked --}}
        <section class="mt-6 rounded-xl border border-gray-100 bg-white shadow-sm">
            <h2 class="border-b border-gray-100 px-5 py-4 text-sm font-semibold uppercase text-gray-500">Most asked questions</h2>
            @if ($topQuestions->isEmpty())
                <p class="px-5 py-4 text-sm text-gray-500">No questions in this period.</p>
            @else
                <table class="w-full divide-y divide-gray-100 text-left text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500">
                        <tr><th class="px-5 py-2">Question</th><th class="px-5 py-2 text-right">Times</th><th class="px-5 py-2 text-right">People</th><th class="px-5 py-2 text-right">Last asked</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($topQuestions as $row)
                            <tr>
                                <td class="px-5 py-2"><a href="{{ route('admin.chatbot-stats.show', $row['latest_id']) }}" class="text-slate-800 hover:text-indigo-700 hover:underline">{{ $row['question'] }}</a></td>
                                <td class="px-5 py-2 text-right tabular-nums">{{ $row['times'] }}</td>
                                <td class="px-5 py-2 text-right tabular-nums">{{ $row['askers'] }}</td>
                                <td class="px-5 py-2 text-right text-gray-500">{{ $row['last_asked']->format('d M Y, H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        {{-- Recent questions, each opens its answer --}}
        <section class="mt-6 rounded-xl border border-gray-100 bg-white shadow-sm">
            <div class="border-b border-gray-100 px-5 py-4">
                <h2 class="text-sm font-semibold uppercase text-gray-500">Recent questions</h2>
                <p class="mt-1 text-xs text-gray-500">The latest 30. Open one to see how the chatbot answered.</p>
            </div>
            @if ($recent->isEmpty())
                <p class="px-5 py-4 text-sm text-gray-500">No questions in this period.</p>
            @else
                <table class="w-full divide-y divide-gray-100 text-left text-sm">
                    <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500">
                        <tr><th class="px-5 py-2">Question</th><th class="px-5 py-2">Asked by</th><th class="px-5 py-2">Result</th><th class="px-5 py-2 text-right">Tokens</th><th class="px-5 py-2 text-right">Asked</th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($recent as $c)
                            <tr>
                                <td class="px-5 py-2"><a href="{{ route('admin.chatbot-stats.show', $c->id) }}" class="text-slate-800 hover:text-indigo-700 hover:underline">{{ \Illuminate\Support\Str::limit($c->question, 90) }}</a></td>
                                <td class="px-5 py-2 text-gray-600">{{ $names[$c->user_id] ?? '—' }}</td>
                                <td class="px-5 py-2">
                                    @if ($c->found_nothing)
                                        <span class="rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-700">Not answered</span>
                                    @elseif ($c->needs_data)
                                        <span class="rounded bg-amber-50 px-2 py-0.5 text-xs text-amber-800">Needs data</span>
                                    @elseif (! empty($c->tools))
                                        <span class="rounded bg-indigo-50 px-2 py-0.5 text-xs text-indigo-700">Looked up records</span>
                                    @else
                                        <span class="rounded bg-gray-50 px-2 py-0.5 text-xs text-gray-600">Handbook</span>
                                    @endif
                                </td>
                                <td class="px-5 py-2 text-right tabular-nums text-gray-500">{{ $c->input_tokens === null ? '—' : number_format($c->input_tokens + $c->output_tokens) }}</td>
                                <td class="px-5 py-2 text-right text-gray-500">{{ $c->created_at->format('d M Y, H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    </div>
</x-app-layout>
