<x-app-layout>
    <div class="max-w-page mx-auto px-4 sm:px-6 lg:px-8 pb-12">
        <div class="mt-8 flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-3xl font-bold text-slate-900 tracking-tight">Chatbot Requests</h1>
                <p class="mt-2 max-w-3xl text-sm text-gray-500">What people asked the Anysio Assistant and it could not answer, grouped by what they wanted. Use it to decide what to build next.</p>
            </div>
            <nav class="inline-flex rounded-md border border-gray-200 bg-white p-0.5 text-sm" aria-label="Time range">
                @foreach ($ranges as $range)
                    <a href="{{ route('admin.chatbot-requests.index', ['days' => $range]) }}"
                       @if ($range === $days) aria-current="page" @endif
                       class="rounded px-3 py-1.5 {{ $range === $days ? 'bg-indigo-600 text-white' : 'text-gray-600 hover:bg-gray-50' }}">
                        Last {{ $range }} days
                    </a>
                @endforeach
            </nav>
        </div>

        @if ($waiting)
            <form method="POST" action="{{ route('admin.chatbot-requests.sort') }}" x-data="{ sending: false }" @submit="sending = true" @pageshow.window="sending = false"
                  class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-indigo-100 bg-indigo-50 px-5 py-4">
                @csrf
                <div>
                    <p class="font-semibold text-slate-900">{{ number_format($waiting) }} new {{ \Illuminate\Support\Str::plural('question', $waiting) }} not grouped yet</p>
                    <p class="mt-0.5 text-sm text-slate-600">The AI reads the questions and puts them in groups. It uses a few tokens each time.</p>
                </div>
                <button type="submit" :disabled="sending" class="h-[38px] rounded-md bg-indigo-600 px-4 text-xs font-semibold uppercase text-white hover:bg-indigo-700 disabled:opacity-60">
                    <span x-show="!sending">Group them</span><span x-show="sending" x-cloak>Grouping...</span>
                </button>
            </form>
        @endif

        @if ($suggested)
            <section class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                <div>
                    <p class="text-sm font-semibold text-indigo-700">Suggested next</p>
                    <h2 class="mt-1 text-xl font-semibold text-slate-900">{{ $suggested['request']->title }}</h2>
                    <p class="mt-1 text-sm text-gray-500">Asked {{ $suggested['times'] }} {{ \Illuminate\Support\Str::plural('time', $suggested['times']) }}@if ($suggested['companies']) by {{ $suggested['companies'] }} {{ \Illuminate\Support\Str::plural('company', $suggested['companies']) }}@endif, the most of what you have not decided.</p>
                </div>
                <form method="POST" action="{{ route('admin.chatbot-requests.update', $suggested['request']) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="decision" value="next">
                    <button type="submit" class="h-[38px] rounded-md bg-indigo-600 px-4 text-xs font-semibold uppercase text-white hover:bg-indigo-700">Build next</button>
                </form>
            </section>
        @endif

        <section class="mt-6 rounded-xl border border-gray-100 bg-white shadow-sm">
            @if ($rows->isEmpty())
                <p class="px-5 py-6 text-sm text-gray-500">{{ $waiting ? 'Nothing is grouped for this period yet.' : 'Nothing yet. A question comes here when the assistant could not answer it.' }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[760px] divide-y divide-gray-100 text-left text-sm">
                        <thead class="text-xs uppercase text-gray-500">
                            <tr><th class="px-5 py-3 font-semibold">What they want</th><th class="px-5 py-3 text-right font-semibold">Times</th><th class="px-5 py-3 text-right font-semibold">Companies</th><th class="px-5 py-3 font-semibold">What it takes</th><th class="px-5 py-3 font-semibold">Decision</th></tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($rows as $row)
                                <tr class="align-top">
                                    <td class="px-5 py-3">
                                        <details>
                                            <summary class="cursor-pointer font-semibold text-slate-900">{{ $row['request']->title }}</summary>
                                            <ul class="mt-2 space-y-1">
                                                @foreach ($row['questions'] as $question)
                                                    <li><a href="{{ route('admin.chatbot-stats.show', $question->id) }}" class="text-indigo-600 hover:underline">{{ \Illuminate\Support\Str::limit($question->question, 140) ?: 'Photo without a question' }}</a></li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold tabular-nums text-slate-900">{{ number_format($row['times']) }}</td>
                                    <td class="px-5 py-3 text-right tabular-nums text-slate-700">{{ number_format($row['companies']) }}</td>
                                    <td class="px-5 py-3 text-slate-700">{{ \App\Chatbot\ChatbotRequests::KINDS[$row['request']->kind] ?? $row['request']->kind }}</td>
                                    <td class="px-5 py-3">
                                        <form method="POST" action="{{ route('admin.chatbot-requests.update', $row['request']) }}" class="flex items-center gap-2"
                                              x-data="{ decision: @js($row['request']->decision), saving: false }" @submit="saving = true" @pageshow.window="saving = false">
                                            @csrf
                                            @method('PATCH')
                                            <select name="decision" x-model="decision" aria-label="Decision for {{ $row['request']->title }}" class="h-[38px] rounded-md border-gray-300 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                @foreach (\App\Chatbot\ChatbotRequests::DECISIONS as $value => $label)
                                                    <option value="{{ $value }}" @selected($value === $row['request']->decision)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" x-show="decision !== @js($row['request']->decision)" x-cloak :disabled="saving" class="h-[38px] rounded-md bg-indigo-600 px-4 text-xs font-semibold uppercase text-white hover:bg-indigo-700 disabled:opacity-60">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-app-layout>
