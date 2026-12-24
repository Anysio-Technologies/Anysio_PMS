{{-- Change the format of the invoice shown in the document preview; choosing one saves it. Shows only when the server sends formats. Behaviour: resources/js/invoice-format.js. --}}
@canany(['super-admin', 'document template.set active document'])
<div x-data="invoiceFormat()" x-show="formats.length" x-cloak :aria-busy="saving"
    @open-preview-modal.window="opening()"
    @open-lease-preview-loading.window="opening($event.detail.url)"
    @open-lease-preview.window="if (!$event.detail.requestId) opening()"
    @lease-document-preview-closed.window="opening()"
    @invoice-format-loaded.window="loaded($event.detail)"
    class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-gray-100 bg-white px-8 py-3">
    <x-form.input-label class="shrink-0" value="Invoice Format"
        info="Only the format changes. The amounts, items and dates of the invoice stay the same." />
    <div class="w-full sm:w-96">
        <x-form.input-select x-model="chosen" x-effect="options = formats" disabledWhen="saving"
            @change="choose($event.detail?.value)" :ignore-checkout-or-renew="true" placeholder="Choose a format" />
    </div>
    <span class="shrink-0 text-xs font-medium" :class="saving ? 'text-gray-500' : 'text-emerald-700'" role="status" x-text="saving ? 'Saving...' : (saved ? 'Saved' : '')"></span>
</div>
@endcanany
