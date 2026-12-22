@php
    $stages = config('payment-reminders.stages');
    $languages = config('payment-reminders.languages');
    $stageBadge = [
        'early' => 'bg-amber-100 text-amber-800 border-amber-200',
        'late' => 'bg-rose-100 text-rose-800 border-rose-200',
        'long' => 'bg-rose-100 text-rose-800 border-rose-200',
    ];
    $money = fn (int $cents) => 'RM '.number_format($cents / 100, 2);
    $currentStage = $filters['stage'] ?? null;
    $search = trim($filters['search'] ?? '');
    // After a refused save, open the window again on the message with the problem, with the typed text kept.
    $templateError = collect($errors->keys())->first(fn ($key) => str_starts_with($key, 'templates.'));
    [, $openStage, $openLanguage] = $templateError ? explode('.', $templateError) : [null, array_key_first($stages), array_key_first($languages)];
    $templates = $settings['templates'];
    foreach (old('templates', []) as $key => $texts) {
        foreach ($texts as $code => $text) $templates[$key][$code] = (string) $text;
    }
    $cards = ['' => ['All overdue', $summary['all']]] + collect($stages)->map(fn ($stage, $key) => [$stage['label'], $summary[$key]])->all();
@endphp
<x-app-layout>
    <div class="py-12 bg-gray-50 min-h-screen font-sans text-slate-900"
        x-data="paymentReminders(@js([
            'preselected' => $canSend ? $rows->where('preselected', true)->pluck('lease_id')->values() : [],
            'sendable' => $canSend ? $rows->where('can_remind', true)->pluck('lease_id')->values() : [],
            'stage' => $openStage,
            'language' => $openLanguage,
            'templates' => $templates,
            'standardTemplates' => config('payment-reminders.templates'),
            'urls' => ['drafts' => route('admin.payment-reminders.drafts'), 'send' => route('admin.payment-reminders.send'),
                'whatsapp' => route('admin.payment-reminders.whatsapp')],
            'csrf' => csrf_token(),
        ]))">
        <div class="max-w-page mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
                <div>
                    <h1 class="text-3xl font-bold text-slate-900 tracking-tight">Payment Reminders</h1>
                    <p class="mt-2 text-sm text-gray-500">Tenants with invoices past their due date, longest overdue first. You review every reminder before it is sent.</p>
                </div>
                @if ($canEditTemplates)
                    <x-form.secondary-button @click="$dispatch('open-modal', 'reminder-templates')">Edit Templates</x-form.secondary-button>
                @endif
            </div>

            <nav class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4" aria-label="Filter by days overdue">
                @foreach ($cards as $key => [$label, $total])
                    <a href="{{ route('admin.payment-reminders.index', array_filter(['stage' => $key, 'search' => $search])) }}"
                        @if ((string) $currentStage === (string) $key) aria-current="true" @endif
                        @class(['block rounded-xl border bg-white p-4 shadow-sm transition hover:border-indigo-300 focus:outline-none focus:ring-2 focus:ring-indigo-500',
                            'border-indigo-600 ring-1 ring-indigo-600' => (string) $currentStage === (string) $key,
                            'border-gray-100' => (string) $currentStage !== (string) $key])>
                        <span class="block text-xs font-semibold uppercase tracking-wider text-gray-500">{{ $label }}</span>
                        <span class="mt-1 block text-xl font-bold text-slate-900">{{ $money($total['balance']) }}</span>
                        <span class="block text-sm text-gray-500">{{ $total['tenants'] }} {{ Str::plural('lease', $total['tenants']) }}</span>
                    </a>
                @endforeach
            </nav>

            <div class="bg-white rounded-xl shadow-lg border border-gray-100">
                <div class="flex flex-wrap items-center justify-between gap-4 p-5 border-b border-gray-100">
                    @if ($canSend)
                        <x-form.primary-button type="button" loading="loadingDrafts" disabled-when="selected.length === 0" @click="review()">
                            Review Reminders (<span x-text="selected.length">0</span>)
                        </x-form.primary-button>
                    @endif
                    <x-form.form method="GET" action="{{ route('admin.payment-reminders.index') }}" :autofocus="false" class="ms-auto">
                        @if ($currentStage)<input type="hidden" name="stage" value="{{ $currentStage }}">@endif
                        <x-table.search placeholder="Search tenant, place or invoice..." />
                    </x-form.form>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                        <thead class="bg-gray-50">
                            <tr>
                                @if ($canSend)
                                    <th class="w-12 py-4 ps-6">
                                        <x-form.checkbox aria-label="Select all tenants on this page" x-bind:checked="allSelected"
                                            x-bind:disabled="sendable.length === 0" @change="toggleAll()" />
                                    </th>
                                @endif
                                @foreach (['Tenant', 'Overdue Invoices', 'Days Overdue', 'Amount Owed', 'Last Reminder'] as $heading)
                                    <x-table.th :name="$heading" />
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @forelse ($rows as $row)
                                <tr class="align-top hover:!bg-indigo-50">
                                    @if ($canSend)
                                        <td class="py-4 ps-6">
                                            <x-form.checkbox value="{{ $row->lease_id }}" x-model="selected" :disabled="!$row->can_remind"
                                                aria-label="Remind {{ $row->tenant }}, {{ $row->place }}" />
                                        </td>
                                    @endif
                                    <td class="px-6 py-4">
                                        <div class="font-semibold text-slate-900">{{ $row->tenant }}</div>
                                        @canany(['super-admin', 'leases.show'])
                                            <a href="{{ route('admin.leases.show', $row->lease) }}" class="text-indigo-600 hover:text-indigo-900">{{ $row->place }}</a>
                                        @else
                                            <span class="text-gray-500">{{ $row->place }}</span>
                                        @endcanany
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            @if ($row->payment_pending)
                                                <span class="rounded-full border border-blue-200 bg-blue-100 px-2 py-0.5 text-xs font-semibold uppercase text-blue-800">Payment proof to check</span>
                                            @endif
                                            @if ($row->refund_open)
                                                <span class="rounded-full border border-gray-200 bg-gray-100 px-2 py-0.5 text-xs font-semibold uppercase text-gray-800">Checked out, refund open</span>
                                            @endif
                                            @unless ($row->app)
                                                <span class="rounded-full border border-gray-200 bg-gray-100 px-2 py-0.5 text-xs font-semibold uppercase text-gray-800">{{ $row->whatsapp ? 'WhatsApp only' : 'Can\'t be reached' }}</span>
                                            @endunless
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <ul class="space-y-1">
                                            @foreach ($row->invoices as $invoice)
                                                <li class="whitespace-nowrap text-gray-700">
                                                    <span class="font-medium">{{ $invoice->invoice_no ?: $invoice->id }}</span>
                                                    <span class="text-gray-500">due {{ $invoice->due_date->format('d/m/Y') }}, {{ $money($invoice->amount_balance) }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold uppercase {{ $stageBadge[$row->stage] }}">{{ $row->days }} {{ Str::plural('day', $row->days) }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 font-semibold text-slate-900">{{ $money($row->balance) }}</td>
                                    <td class="whitespace-nowrap px-6 py-4">
                                        @if ($row->last_reminder)
                                            <button type="button" class="font-medium text-indigo-600 hover:text-indigo-900 focus:outline-none focus:ring-2 focus:ring-indigo-500"
                                                @click="openHistory(@js(route('admin.payment-reminders.history', $row->lease)), @js($row->tenant))">{{ $row->last_reminder->created_at->format('d/m/Y') }}</button>
                                            <div class="text-xs text-gray-500">by {{ $row->last_reminder->sender?->name ?? 'Deleted user' }}</div>
                                            <div class="text-xs text-gray-500">{{ $row->last_reminder->channel_label }}</div>
                                        @else
                                            <span class="text-gray-400">Never</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <x-ui.empty-row :colspan="$canSend ? 6 : 5" :message="$search !== '' || $currentStage ? 'No overdue tenants match.' : 'No tenant has an overdue invoice.'" />
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($rows->hasPages())
                    <div class="px-6 py-4 border-t border-gray-100">{{ $rows->links() }}</div>
                @endif
            </div>
            @if ($canSend && $rows->isNotEmpty())
                <p class="mt-3 text-xs text-gray-500">Tenants start unticked when they were reminded in the last {{ config('payment-reminders.recent_days') }} days, uploaded a payment proof you have not checked, or have checked out with a refund still open.</p>
            @endif
        </div>

        @if ($canSend)
            {{-- Review and send --}}
            <x-modal name="review-reminders" max-width="2xl" :shake-on-backdrop="true" centered>
                <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-6 py-4">
                    <div>
                        <h2 class="text-lg font-black text-slate-800">Review Reminders</h2>
                        <p class="mt-1 text-sm text-gray-500"><b>Send Reminders</b> goes to the tenants' Anysio app. <b>Open WhatsApp</b> opens a chat with the message filled in, and you press send there. You can edit any message.</p>
                    </div>
                    <button type="button" class="text-2xl leading-none text-gray-400 hover:text-gray-600" aria-label="Close" :disabled="sending" @click="closeReview()">&times;</button>
                </div>
                <div class="max-h-[60vh] space-y-6 overflow-y-auto px-6 py-4">
                    <template x-for="draft in drafts" :key="draft.lease_id">
                        <section>
                            <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm text-gray-700">
                                    <span class="font-semibold text-slate-900" x-text="draft.tenant"></span>,
                                    <span x-text="draft.place"></span>:
                                    <span class="font-semibold" x-text="draft.amount"></span>,
                                    <span x-text="draft.days"></span> day(s) overdue
                                </p>
                                <button type="button" class="text-sm font-medium text-red-600 hover:text-red-800" :aria-label="`Remove ${draft.tenant}`" @click="remove(draft)">Remove</button>
                            </div>
                            <div class="mb-2 flex gap-1" role="group" aria-label="Message language">
                                @foreach ($languages as $code => $label)
                                    <button type="button" @click="setLanguage(draft, @js($code))" :aria-pressed="draft.language === @js($code)"
                                        :class="draft.language === @js($code) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                        class="rounded-md border px-3 py-1 text-xs font-semibold">{{ $label }}</button>
                                @endforeach
                            </div>
                            <x-form.textarea rows="9" maxlength="2000" x-model="draft.message" x-bind:aria-label="`Message to ${draft.tenant}`" />
                            <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-xs text-gray-500" aria-live="polite" x-text="draft.opened ? 'Opened in WhatsApp. Press send there. It will not be sent in the app too.'
                                    : (!draft.app ? 'This tenant can\'t get it in the app. Use WhatsApp.' : (!draft.whatsapp ? 'No phone number on the tenant\'s record, so WhatsApp is not available.' : ''))"></p>
                                <button type="button" x-show="draft.whatsapp" :disabled="draft.opening || sending || draft.message.trim() === ''" @click="openWhatsApp(draft)"
                                    class="inline-flex items-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-indigo-500 disabled:cursor-not-allowed disabled:opacity-50"
                                    x-text="draft.opened ? 'Open WhatsApp again' : 'Open WhatsApp'"></button>
                            </div>
                        </section>
                    </template>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-100 bg-gray-50 px-6 py-4">
                    <x-form.secondary-button x-bind:disabled="sending" @click="closeReview()"><span x-text="openedAny ? 'Done' : 'Cancel'">Cancel</span></x-form.secondary-button>
                    <x-form.primary-button type="button" loading="sending" disabled-when="!canSubmit" @click="send()">
                        Send <span class="mx-1" x-text="appDrafts.length"></span> <span x-text="appDrafts.length === 1 ? 'Reminder' : 'Reminders'"></span>
                    </x-form.primary-button>
                </div>
            </x-modal>
        @endif

        @if ($canEditTemplates)
            {{-- The account's own wording --}}
            <x-modal name="reminder-templates" :show="$templateError !== null" max-width="2xl" :shake-on-backdrop="true" centered>
                <x-form.form method="PUT" action="{{ route('admin.payment-reminders.templates') }}" :autofocus="false" :preserve-textarea-enter="true">
                    <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-6 py-4">
                        <div>
                            <h2 class="text-lg font-black text-slate-800">Reminder Templates</h2>
                            <p class="mt-1 text-sm text-gray-500">The wording each review starts from. The system fills in <b>:tenant</b>, <b>:place</b>, <b>:amount</b>, <b>:days</b>, <b>:invoices</b> and <b>:sender</b>. Keep <b>:place</b> and <b>:amount</b> in every message.</p>
                        </div>
                        <button type="button" class="text-2xl leading-none text-gray-400 hover:text-gray-600" aria-label="Close" @click="$dispatch('close')">&times;</button>
                    </div>
                    <div class="space-y-4 px-6 py-4">
                        <div class="flex flex-wrap gap-4">
                            <div class="flex gap-1" role="group" aria-label="Days overdue">
                                @foreach ($stages as $key => $stage)
                                    <button type="button" @click="stage = @js($key)" :aria-pressed="stage === @js($key)"
                                        :class="stage === @js($key) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                        class="rounded-md border px-3 py-1 text-xs font-semibold">{{ $stage['label'] }}</button>
                                @endforeach
                            </div>
                            <div class="flex gap-1" role="group" aria-label="Template language">
                                @foreach ($languages as $code => $label)
                                    <button type="button" @click="language = @js($code)" :aria-pressed="language === @js($code)"
                                        :class="language === @js($code) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                        class="rounded-md border px-3 py-1 text-xs font-semibold">{{ $label }}</button>
                                @endforeach
                            </div>
                        </div>
                        @foreach ($stages as $key => $stage)
                            @foreach ($languages as $code => $label)
                                <div x-show="stage === @js($key) && language === @js($code)" x-cloak>
                                    <x-form.textarea rows="11" maxlength="1500" name="templates[{{ $key }}][{{ $code }}]"
                                        x-model="templates.{{ $key }}.{{ $code }}" aria-label="{{ $stage['label'] }}, {{ $label }}" />
                                    <x-form.input-error :messages="$errors->get('templates.'.$key.'.'.$code)" class="mt-1" />
                                </div>
                            @endforeach
                        @endforeach
                        <div class="flex flex-wrap items-end justify-between gap-4">
                            <div>
                                <x-form.input-label for="default-language" value="Language for new tenants" class="mb-1.5" />
                                <select id="default-language" name="default_language" class="h-[38px] rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500">
                                    @foreach ($languages as $code => $label)
                                        <option value="{{ $code }}" @selected(old('default_language', $settings['default_language']) === $code)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="button" class="text-sm font-medium text-indigo-600 hover:text-indigo-900" @click="resetTemplate()">Use standard wording</button>
                        </div>
                    </div>
                    <div class="flex justify-end gap-3 border-t border-gray-100 bg-gray-50 px-6 py-4">
                        <x-form.secondary-button @click="$dispatch('close')">Cancel</x-form.secondary-button>
                        <x-form.primary-button loading="loading">Save Templates</x-form.primary-button>
                    </div>
                </x-form.form>
            </x-modal>
        @endif

        <x-modal name="reminder-history" max-width="2xl" :shake-on-backdrop="true" centered>
            <div class="flex items-start justify-between gap-4 border-b border-gray-100 px-6 py-4">
                <h2 class="text-lg font-black text-slate-800">Reminders to <span x-text="historyFor"></span></h2>
                <button type="button" class="text-2xl leading-none text-gray-400 hover:text-gray-600" aria-label="Close" @click="$dispatch('close')">&times;</button>
            </div>
            <div class="max-h-[60vh] space-y-4 overflow-y-auto px-6 py-4" aria-live="polite">
                <p x-show="loadingHistory" class="text-sm text-gray-500">Loading...</p>
                <template x-for="item in history" :key="item.id">
                    <article class="rounded-lg border border-gray-200 p-4 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="text-gray-500"><span class="font-semibold text-slate-900" x-text="item.sent_at"></span> by <span x-text="item.sent_by"></span></p>
                            <span class="rounded-full border px-2.5 py-0.5 text-xs font-semibold uppercase"
                                :class="item.owing ? 'bg-amber-100 text-amber-800 border-amber-200' : 'bg-emerald-100 text-emerald-800 border-emerald-200'"
                                x-text="item.owing ? `${item.owing} still owed` : 'Settled'"></span>
                        </div>
                        <p class="mt-1 text-gray-500"><span x-text="item.amount"></span>, <span x-text="item.days"></span> day(s) overdue at the time. <span x-text="item.channel"></span></p>
                        <p class="mt-3 whitespace-pre-wrap break-words text-gray-700" x-text="item.message"></p>
                    </article>
                </template>
            </div>
        </x-modal>
    </div>
</x-app-layout>
