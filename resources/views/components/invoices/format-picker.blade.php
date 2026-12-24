{{-- Change the format of the invoice shown in the document preview. Shows only when the server sends formats. Behaviour: resources/js/invoice-format.js. --}}
@canany(['super-admin', 'document template.set active document'])
<div x-data="invoiceFormat()" x-show="formats.length" x-cloak
    @open-preview-modal.window="opening()"
    @open-lease-preview-loading.window="opening($event.detail.url)"
    @open-lease-preview.window="if (!$event.detail.requestId) opening()"
    @invoice-format-loaded.window="loaded($event.detail)"
    class="border-b border-gray-100 bg-white px-8 py-4">
    <div class="flex flex-wrap items-end gap-3">
        <div class="w-full sm:w-96">
            <x-form.input-label value="Invoice Format" class="mb-1" />
            <x-form.input-select x-model="chosen" x-effect="options = formats"
                @change="choose($event.detail?.value)" :ignore-checkout-or-renew="true" placeholder="Choose a format" />
        </div>
        <x-form.primary-button type="button" loading="saving" disabledWhen="!changed" @click="save()">Save Format</x-form.primary-button>
    </div>
    <p class="mt-2 text-xs text-gray-500" x-show="formats.length > 1 && !message">Only the format changes. The amounts, items and dates of the invoice stay the same.</p>
    <p class="mt-2 text-xs text-gray-500" x-show="formats.length === 1">This is your only invoice format. Create another one in Templates to change it.</p>
    <p class="mt-2 text-sm font-medium text-emerald-700" role="status" x-text="message"></p>
</div>
@endcanany
