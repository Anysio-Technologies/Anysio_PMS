<x-app-layout>
    <div class="max-w-page mx-auto px-4 sm:px-6 lg:px-8 pb-12">
        <div class="mt-8">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('admin.chatbot-stats.index') }}" class="text-sm text-indigo-600 hover:underline">&larr; Back to Chatbot Stats</a>
            <h1 class="mt-3 text-2xl font-bold text-slate-900 tracking-tight">Chatbot conversation #{{ $conversation->id }}</h1>
            <p class="mt-1 text-sm text-gray-500">
                Asked by {{ $asker?->name ?? 'unknown (not signed in)' }} on {{ $conversation->created_at->format('d M Y, H:i') }}.
                Kept until {{ $deletedOn->format('d M Y') }}, then deleted automatically.
            </p>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                    <h2 class="text-xs font-semibold uppercase text-gray-500">Question</h2>
                    <p class="mt-2 whitespace-pre-line text-slate-900">{{ $conversation->question }}</p>
                    @if ($conversation->image_text)
                        <p class="mt-3 text-xs font-semibold uppercase text-gray-500">What the photo showed</p>
                        <p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ $conversation->image_text }}</p>
                    @endif
                </section>
                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                    <h2 class="text-xs font-semibold uppercase text-gray-500">Answer the chatbot gave</h2>
                    {{-- Markdown with raw HTML escaped and unsafe links dropped: the answer is model output. --}}
                    <div class="mt-2 space-y-2 text-sm leading-6 text-slate-800 [&_ul]:list-disc [&_ul]:pl-5 [&_ol]:list-decimal [&_ol]:pl-5 [&_strong]:font-semibold [&_h1]:font-semibold [&_h2]:font-semibold [&_h3]:font-semibold [&_code]:rounded [&_code]:bg-gray-100 [&_code]:px-1 [&_table]:w-full [&_table]:text-left [&_th]:border-b [&_th]:border-gray-200 [&_th]:py-1 [&_th]:pr-3 [&_td]:border-b [&_td]:border-gray-100 [&_td]:py-1 [&_td]:pr-3">
                        {!! \Illuminate\Support\Str::markdown($conversation->answer, ['html_input' => 'escape', 'allow_unsafe_links' => false], [new \League\CommonMark\Extension\Table\TableExtension]) !!}
                    </div>
                </section>
            </div>

            <aside class="space-y-6">
                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                    <h2 class="text-xs font-semibold uppercase text-gray-500">Result</h2>
                    <p class="mt-2 text-sm">
                        @if ($conversation->found_nothing)
                            <span class="rounded bg-gray-100 px-2 py-0.5 text-gray-700">Not answered</span>
                            <span class="mt-2 block text-gray-500">No handbook chapter matched and no lookup ran.</span>
                        @elseif ($conversation->needs_data)
                            <span class="rounded bg-amber-50 px-2 py-0.5 text-amber-800">Needs data</span>
                            <span class="mt-2 block text-gray-500">The chatbot needed facts about a record that no lookup could give.</span>
                        @else
                            <span class="rounded bg-indigo-50 px-2 py-0.5 text-indigo-700">Answered</span>
                        @endif
                    </p>
                </section>
                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                    <h2 class="text-xs font-semibold uppercase text-gray-500">Tokens used</h2>
                    @if ($conversation->input_tokens === null)
                        <p class="mt-2 text-sm text-gray-500">Not recorded.</p>
                    @else
                        <p class="mt-2 text-sm font-semibold tabular-nums text-slate-800">{{ number_format($conversation->input_tokens + $conversation->output_tokens) }}</p>
                        <p class="mt-1 text-sm tabular-nums text-gray-500">{{ number_format($conversation->input_tokens) }} in, {{ number_format($conversation->output_tokens) }} out</p>
                    @endif
                </section>
                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                    <h2 class="text-xs font-semibold uppercase text-gray-500">Record lookups</h2>
                    @forelse ($conversation->tools ?? [] as $tool)
                        <p class="mt-2 text-sm text-slate-800">{{ $toolLabels[$tool] ?? $tool }}</p>
                    @empty
                        <p class="mt-2 text-sm text-gray-500">{{ $conversation->tools === null ? 'Not recorded (asked before lookups were stored).' : 'None.' }}</p>
                    @endforelse
                </section>
                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm">
                    <h2 class="text-xs font-semibold uppercase text-gray-500">Handbook chapters used</h2>
                    @forelse ($conversation->sources ?? [] as $source)
                        <div class="mt-2 flex justify-between gap-3 text-sm">
                            <span class="text-slate-800">{{ $source['title'] }}</span>
                            <span class="tabular-nums text-gray-400" title="How closely it matched the question (0 to 1)">{{ number_format($source['score'], 2) }}</span>
                        </div>
                    @empty
                        <p class="mt-2 text-sm text-gray-500">None.</p>
                    @endforelse
                </section>
            </aside>
        </div>
    </div>
</x-app-layout>
