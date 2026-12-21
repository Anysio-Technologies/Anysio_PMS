@use('App\Services\SmartScan\ReadingFormat')
@php
    $formatAccount = $tariffManager ?? get_effective_user();
    $format = ReadingFormat::normalize(old(ReadingFormat::KEY, ReadingFormat::for($formatAccount)));
    $wholeOptions = ['' => __('All digits')] + collect(range(1, ReadingFormat::MAX_WHOLE_DIGITS))
        ->mapWithKeys(fn ($n) => [(string) $n => trans_choice('Last :count digit|Last :count digits', $n)])->all();
    $decimalOptions = collect(range(0, ReadingFormat::MAX_DECIMALS))
        ->mapWithKeys(fn ($n) => [(string) $n => $n === 0 ? __('None') : trans_choice(':count decimal place|:count decimal places', $n)])->all();
@endphp
<div x-data="{
        editingReadingFormat: @js($errors->has(ReadingFormat::KEY.'*')),
        wholeDigits: @js([(string) ($format['whole_digits'] ?? '')]),
        decimals: @js([(string) $format['decimals']]),
        sample: '1234.902',
        {{-- Same rule as App\Services\SmartScan\ReadingFormat::value(): keep whole digits from the right, cut decimals. --}}
        get example() {
            const [black, red = ''] = String(this.sample).replace(/[^0-9.]/g, '').split('.');
            if (!black) return '';
            const keep = Number(this.wholeDigits[0] || 0); const places = Number(this.decimals[0] || 0);
            const whole = (keep ? black.slice(-keep) : black).replace(/^0+/, '') || '0';
            return places ? whole + '.' + red.slice(0, places).padEnd(places, '0') : whole;
        },
    }">
<x-form.form method="POST" action="{{ route('admin.settings.update') }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="tab" value="utility">
    <div class="p-4 sm:p-8 bg-white shadow sm:rounded-lg">
        <section>
            <header class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="text-lg font-medium text-gray-900">{{ __('Meter Reading Format') }}</h2>
                    <p class="mt-1 text-sm text-gray-600">{{ __('Which part of the number on a meter photo Smart Scan fills in as the reading. Use it when you record fewer digits than the meter shows.') }}</p>
                </div>
                @canany(['super-admin', 'settings.edit utility meter prices'])
                <x-form.section-edit-button state="editingReadingFormat" />
                @endcanany
            </header>
            <div class="mt-6 grid max-w-xl gap-6 sm:grid-cols-2">
                <div>
                    <x-form.input-label :value="__('Whole digits to keep')"
                        info="{{ __('Counted from the right, so the first digits of a large meter number are dropped. For example, keeping the last 3 digits of 1234 gives 234.') }}" />
                    <x-form.input-select :options="$wholeOptions" x-model="wholeDigits" disabledWhen="!editingReadingFormat" />
                    <input type="hidden" name="{{ ReadingFormat::KEY }}[whole_digits]" :value="wholeDigits[0] || ''">
                    <x-form.input-error :messages="$errors->get(ReadingFormat::KEY.'.whole_digits')" class="mt-2" />
                </div>
                <div>
                    <x-form.input-label :value="__('Decimal places')"
                        info="{{ __('The red wheels after the point (litres). Extra decimals are cut, not rounded, the way a meter is read.') }}" />
                    <x-form.input-select :options="$decimalOptions" x-model="decimals" disabledWhen="!editingReadingFormat" />
                    <input type="hidden" name="{{ ReadingFormat::KEY }}[decimals]" :value="decimals[0] ?? ''">
                    <x-form.input-error :messages="$errors->get(ReadingFormat::KEY.'.decimals')" class="mt-2" />
                </div>
            </div>
            <div class="mt-6 max-w-xl rounded-md border border-indigo-100 bg-indigo-50 p-4">
                <x-form.input-label for="reading_format_sample" :value="__('Try it: number on the meter')" />
                <div class="mt-1 flex flex-wrap items-center gap-3">
                    <x-form.text-input id="reading_format_sample" type="text" inputmode="decimal" class="max-w-40 font-mono" x-model="sample" />
                    <span class="text-sm text-gray-700">{{ __('Filled in as') }} <strong class="font-mono text-indigo-700" x-text="example || '-'"></strong></span>
                </div>
            </div>
            <p class="mt-4 max-w-xl text-xs text-gray-500">{{ __('Readings you type are kept as you type them. The photo and the full number read from it are always kept with the reading.') }}</p>
        </section>
        @canany(['super-admin', 'settings.edit utility meter prices'])
        <div class="mt-6 flex items-center gap-4" x-show="editingReadingFormat" x-cloak>
            <x-form.primary-button x-bind:disabled="!editingReadingFormat" loading="loading">{{ __('Save Reading Format') }}</x-form.primary-button>
        </div>
        @endcanany
    </div>
</x-form.form>
</div>
