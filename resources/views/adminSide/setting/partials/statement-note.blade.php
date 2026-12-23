{{-- Note printed under the statement of account of a property, unit or room (PlaceStatementService). --}}
<div x-data="{ editingStatementNote: false }">
<x-form.form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-6" :preserve-textarea-enter="true">
    @csrf
    @method('PATCH')
    <input type="hidden" name="tab" value="invoice">

    <div class="bg-white border border-gray-200 rounded-lg p-4 sm:p-6 shadow-sm space-y-6">
        <header class="flex items-center justify-between">
            <div>
                <h3 class="text-md font-medium text-gray-950">{{ __('Statement of Account') }}</h3>
            </div>
            @canany(['super-admin', 'settings.edit recurring invoice'])
            <x-form.section-edit-button state="editingStatementNote" />
            @endcanany
        </header>

        <div class="p-4 border border-gray-100 bg-gray-50 rounded-lg space-y-2">
            <x-form.input-label for="statement_note" :value="__('Statement Note')" info="{{ __('Printed at the bottom of the statement of account of every property, unit and room. For example, how to pay, or what happens when payment is late. Leave it empty to print no note.') }}" />
            <x-form.textarea id="statement_note" name="statement_config[note]" rows="4" maxlength="1000"
                x-bind:disabled="!editingStatementNote">{{ old('statement_config.note', data_get($settings, 'statement_config.value.note')) }}</x-form.textarea>
            <x-form.input-error :messages="$errors->get('statement_config.note')" />
        </div>

        @canany(['super-admin', 'settings.edit recurring invoice'])
        <div class="flex items-center gap-4 pt-2" x-show="editingStatementNote" x-cloak>
            <x-form.primary-button x-bind:disabled="!editingStatementNote" loading="loading">
                {{ __('Save Statement Note') }}
            </x-form.primary-button>
        </div>
        @endcanany
    </div>
</x-form.form>
</div>
