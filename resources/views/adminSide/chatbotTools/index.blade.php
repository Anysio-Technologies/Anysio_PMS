<x-app-layout>
    <div class="max-w-page mx-auto px-4 sm:px-6 lg:px-8 pb-12">
        <div class="mt-8">
            <h1 class="text-3xl font-bold text-slate-900 tracking-tight">Chatbot Tools</h1>
            <p class="mt-2 max-w-3xl text-sm text-gray-500">
                A tool is one thing the Anysio Assistant can do besides answering from the handbook. The AI reads the question and picks the tool.
                {{ count($tools) }} tools, {{ collect($tools)->where('on', true)->count() }} on. A tool that is off cannot be used by anyone.
            </p>
        </div>

        <section class="mt-6 rounded-xl border border-gray-100 bg-white shadow-sm" x-data="{ company: @js((string) old('company', '')), number: @js((string) old('company_monthly', '')) }">
            <div class="border-b border-gray-100 px-5 py-4">
                <h2 class="text-sm font-semibold uppercase text-gray-500">Companies and plans</h2>
                <ul class="mt-2 max-w-3xl space-y-1 text-xs text-gray-500">
                    <li><span class="font-semibold text-slate-700">Basic</span> answers from the handbook only. A company has it until you choose another plan. These questions are not counted.</li>
                    <li><span class="font-semibold text-slate-700">Agent</span> also looks up records, fills in forms and reads photos. A question that uses one of these counts as one of the monthly number, shared by the company's staff, owners and tenants. When it is used up, the assistant still answers from the handbook. Starts again on {{ now()->startOfMonth()->addMonth()->format('j M Y') }}.</li>
                    <li><span class="font-semibold text-slate-700">Off</span>: its staff, owners and tenants do not see the assistant. Platform admins always have Agent, without a limit.</li>
                </ul>
            </div>
            <div class="grid gap-6 px-5 py-4 lg:grid-cols-2">
                <form method="POST" action="{{ route('admin.chatbot-tools.allowance') }}" x-data="{ loading: false }" @submit="loading = true" @pageshow.window="loading = false">
                    @csrf
                    @method('PUT')
                    <x-form.input-label for="monthly" value="Every Agent company, per month" />
                    <div class="mt-1 flex items-start gap-3">
                        <div class="w-32">
                            <x-form.text-input id="monthly" name="monthly" type="number" min="0" max="{{ \App\Chatbot\ChatbotAllowance::MAX }}" step="1" required value="{{ old('monthly', $monthly) }}" />
                        </div>
                        <button type="submit" :disabled="loading" class="h-[38px] rounded-md bg-indigo-600 px-4 text-xs font-semibold uppercase text-white hover:bg-indigo-700 disabled:opacity-60">Save</button>
                    </div>
                    <x-form.input-error :messages="$errors->get('monthly')" class="mt-2" />
                </form>
                <form method="POST" action="{{ route('admin.chatbot-tools.allowance') }}" x-data="{ loading: false }" @submit="loading = true" @pageshow.window="loading = false">
                    @csrf
                    @method('PUT')
                    <x-form.input-label for="company" value="One company, its own number" />
                    <div class="mt-1 flex flex-wrap items-start gap-3">
                        <select id="company" name="company" x-ref="company" x-model="company" required class="h-[38px] w-full min-w-0 rounded-md border-gray-300 sm:w-auto sm:flex-1 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                            <option value="">Choose a company</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->id }}">{{ $account->name }} ({{ $account->email }})</option>
                            @endforeach
                        </select>
                        <div class="w-32">
                            <x-form.text-input name="company_monthly" type="number" min="0" max="{{ \App\Chatbot\ChatbotAllowance::MAX }}" step="1" x-model="number" placeholder="{{ $monthly }}" aria-label="Lookups, photos and form fills a month for this company" />
                        </div>
                        <button type="submit" :disabled="loading" class="h-[38px] rounded-md bg-indigo-600 px-4 text-xs font-semibold uppercase text-white hover:bg-indigo-700 disabled:opacity-60">Save</button>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Leave the number empty to use the number for every company.</p>
                    <x-form.input-error :messages="array_merge($errors->get('company'), $errors->get('company_monthly'))" class="mt-2" />
                </form>
            </div>
            <div class="overflow-x-auto border-t border-gray-100">
                <table class="w-full text-left text-sm">
                    <thead class="text-xs uppercase text-gray-500">
                        <tr><th class="px-5 py-3 font-semibold">Company</th><th class="px-5 py-3 font-semibold">Plan</th><th class="px-5 py-3 text-right font-semibold">Used in {{ now()->format('F') }}</th><th class="px-5 py-3 text-right font-semibold">Per month</th><th class="px-5 py-3"></th></tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($companies as $company)
                            <tr>
                                <td class="px-5 py-3 text-slate-900">{{ $company['name'] }}</td>
                                <td class="px-5 py-3">
                                    @if ($accounts->contains('id', $company['id']))
                                        <form method="POST" action="{{ route('admin.chatbot-tools.plan') }}" class="flex items-center gap-2"
                                              x-data="{ plan: @js($company['plan']), saving: false }" @submit="saving = true" @pageshow.window="saving = false">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="company" value="{{ $company['id'] }}">
                                            <select name="plan" x-model="plan" aria-label="Plan of {{ $company['name'] }}" class="h-[38px] rounded-md border-gray-300 py-1.5 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                                @foreach (\App\Chatbot\ChatbotAllowance::PLANS as $value => $label)
                                                    <option value="{{ $value }}" @selected($value === $company['plan'])>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                            <button type="submit" x-show="plan !== @js($company['plan'])" x-cloak :disabled="saving" class="h-[38px] rounded-md bg-indigo-600 px-4 text-xs font-semibold uppercase text-white hover:bg-indigo-700 disabled:opacity-60">Save</button>
                                        </form>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-right tabular-nums {{ $company['plan'] === 'agent' && $company['used'] >= $company['limit'] ? 'font-semibold text-red-600' : 'text-slate-700' }}">
                                    {{ number_format($company['used']) }}{{ $company['plan'] === 'agent' && $company['used'] >= $company['limit'] ? ' (used up)' : '' }}
                                </td>
                                <td class="px-5 py-3 text-right tabular-nums text-slate-700">{{ $company['plan'] === 'agent' ? number_format($company['limit']).($company['own'] ? ' (own number)' : '') : '—' }}</td>
                                <td class="px-5 py-3 text-right">
                                    @if ($accounts->contains('id', $company['id']))
                                        <button type="button" class="text-indigo-600 hover:underline" aria-label="Change {{ $company['name'] }}"
                                                @click="company = @js($company['id']); number = @js($company['own'] ? (string) $company['limit'] : ''); $refs.company.focus()">Change</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-4 text-gray-500">No company yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @foreach ([
            ['Fill in a form', 'The assistant opens the page and fills in what the user said, after the user presses Start. It never saves: the user checks and saves.', collect($tools)->where('group', 'form')],
            ['Look up records', 'The assistant reads records the user may already see and explains them. It cannot change anything.', collect($tools)->where('group', 'lookup')],
            ['Read photos', 'The assistant looks at the photo first, then answers. Each photo question counts as one of the monthly allowance.', collect($tools)->where('group', 'photo')],
            ['When the chat is opened', 'Shown before anything is asked. It is read from the records, without the AI, so it costs nothing.', collect($tools)->where('group', 'today')],
        ] as [$heading, $note, $group])
            <section class="mt-6 rounded-xl border border-gray-100 bg-white shadow-sm">
                <div class="border-b border-gray-100 px-5 py-4">
                    <h2 class="text-sm font-semibold uppercase text-gray-500">{{ $heading }} ({{ $group->count() }})</h2>
                    <p class="mt-1 text-xs text-gray-500">{{ $note }}</p>
                </div>
                <ul class="divide-y divide-gray-100">
                    @foreach ($group as $tool)
                        <li class="flex items-start justify-between gap-6 px-5 py-4">
                            <div class="min-w-0">
                                <h3 class="font-semibold text-slate-900">{{ $tool['label'] }}</h3>
                                <p class="mt-1 text-sm text-slate-700">{{ $tool['does'] }}</p>
                                <dl class="mt-3 grid gap-x-4 gap-y-1 text-sm sm:grid-cols-[7rem_1fr]">
                                    @if ($tool['example'])
                                        <dt class="text-gray-500">Try asking</dt>
                                        <dd class="text-slate-700">&ldquo;{{ $tool['example'] }}&rdquo;</dd>
                                    @endif
                                    @if ($tool['fills'])
                                        <dt class="text-gray-500">Fills in</dt>
                                        <dd class="text-slate-700">{{ implode(', ', $tool['fills']) }}</dd>
                                    @endif
                                    <dt class="text-gray-500">Who can use it</dt>
                                    <dd class="text-slate-700">{{ $tool['who'] }}</dd>
                                    @if ($tool['group'] !== 'today')
                                        <dt class="text-gray-500">Last 30 days</dt>
                                        <dd class="text-slate-700">Used {{ $used[$tool['name']] ?? 0 }} {{ \Illuminate\Support\Str::plural('time', $used[$tool['name']] ?? 0) }}</dd>
                                    @endif
                                </dl>
                            </div>
                            <form method="POST" action="{{ route('admin.chatbot-tools.update', $tool['name']) }}" class="flex shrink-0 items-center gap-2"
                                  x-data="{ saving: false }" @submit="saving = true" @pageshow.window="saving = false">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="on" value="{{ $tool['on'] ? 0 : 1 }}">
                                <span class="text-sm {{ $tool['on'] ? 'text-slate-700' : 'text-gray-500' }}">{{ $tool['on'] ? 'On' : 'Off' }}</span>
                                <button type="submit" role="switch" aria-checked="{{ $tool['on'] ? 'true' : 'false' }}" aria-label="{{ $tool['label'] }}" :disabled="saving"
                                        class="relative inline-flex h-6 w-11 shrink-0 rounded-full border-2 border-transparent transition-colors focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 {{ $tool['on'] ? 'bg-indigo-600' : 'bg-gray-200' }}">
                                    <span class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow transition-transform {{ $tool['on'] ? 'translate-x-5' : 'translate-x-0' }}"></span>
                                </button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach

        <p class="mt-6 max-w-3xl text-sm text-gray-500">
            Need a new tool? A developer adds it, because each one needs its own permission checks and tests. It then appears here by itself.
            Questions that need one are listed in <a href="{{ route('admin.chatbot-stats.index') }}" class="text-indigo-600 hover:underline">Chatbot Stats</a> under &ldquo;Questions that needed record data&rdquo;.
        </p>
    </div>
</x-app-layout>
