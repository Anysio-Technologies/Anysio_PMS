@props(['manager', 'day', 'report', 'check' => null, 'changed' => false, 'fingerprint', 'canCheck' => false])

@php
    use App\Support\Money;
    $recorded = ['cash_counted' => ['Cash counted (RM)', 'Cash', $report['summary']['cash_in']],
        'bank_counted' => ['Received in the bank (RM)', 'Bank', $report['summary']['bank_in']]];
@endphp

@if($check)
    <div class="mb-4 rounded-lg border p-3 text-sm {{ $changed ? 'border-amber-200 bg-amber-50 text-amber-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800' }}">
        <p class="font-semibold">Checked by {{ $check->checker?->name ?? 'a removed user' }} on {{ $check->checked_at->format('d/m/Y H:i') }}</p>
        @if($changed)<p class="mt-1">The figures of this day changed after it was checked. Look at the accounts again, then mark the day as checked once more.</p>@endif
        @foreach(['Cash' => [$check->cash_counted, $check->cash_recorded], 'Bank' => [$check->bank_counted, $check->bank_recorded]] as $label => [$counted, $system])
            <p class="mt-1">{{ $label }}: {{ Money::rm($counted) }} counted, {{ Money::rm($system) }} in the system{{ $counted === $system ? '' : ', '.Money::rm(abs($counted - $system)).($counted > $system ? ' more' : ' less').' than the system' }}.</p>
        @endforeach
        @if($check->remarks)<p class="mt-1 break-words">Remarks: {{ $check->remarks }}</p>@endif
    </div>
@endif

@if($canCheck)
    <x-form.form method="POST" action="{{ route('admin.trial-balance.check') }}" :autofocus="false" class="space-y-4 print:hidden">
        <input type="hidden" name="date" value="{{ $day->toDateString() }}">
        <input type="hidden" name="seen" value="{{ $fingerprint }}">
        @can('super-admin')<input type="hidden" name="management_user_id" value="{{ $manager->id }}">@endcan
        @foreach($recorded as $field => [$label, $name, $cents])
            @php($value = old($field, $check ? number_format($check->$field / 100, 2, '.', '') : ''))
            <div x-data="{ typed: @js((string) $value), recorded: {{ $cents }}, get gap() { return Math.round(Number(this.typed) * 100) - this.recorded } }">
                <x-form.input-label :for="$field" :value="$label" class="mb-1" />
                <x-form.text-input :id="$field" :name="$field" type="number" inputmode="decimal" min="0" step="0.01" required autocomplete="off" x-model="typed" placeholder="0.00" />
                <p class="mt-1 text-sm text-gray-500">System: {{ Money::rm($cents) }}
                    <span x-show="typed !== '' && gap === 0" x-cloak class="font-semibold text-emerald-800">Matches</span>
                    <span x-show="typed !== '' && gap !== 0" x-cloak class="font-semibold text-rose-800"
                        x-text="'RM ' + (Math.abs(gap) / 100).toLocaleString('en-MY', { minimumFractionDigits: 2 }) + (gap > 0 ? ' more than the system' : ' less than the system')"></span>
                </p>
                <x-form.input-error :messages="$errors->get($field)" class="mt-1" />
            </div>
        @endforeach
        <div>
            <x-form.input-label for="trial-balance-remarks" value="Remarks" class="mb-1" />
            <x-form.text-input id="trial-balance-remarks" name="remarks" maxlength="255" value="{{ old('remarks', $check?->remarks) }}" placeholder="For example, why the cash is different" />
            <x-form.input-error :messages="$errors->get('remarks')" class="mt-1" />
        </div>
        <x-form.input-error :messages="$errors->get('seen')" />
        <x-form.primary-button loading="loading">{{ $check ? 'Check Day Again' : 'Mark Day as Checked' }}</x-form.primary-button>
    </x-form.form>
@elseif(!$check)
    <p class="text-sm text-gray-500">This day has not been checked yet.</p>
@endif
