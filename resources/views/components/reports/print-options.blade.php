{{-- "Include charts" for the report shown in the document preview. Behaviour: resources/js/reports/view.js. --}}
<div x-data="reportPrintOptions()" x-show="shown" x-cloak
    x-on:open-preview-modal.window="opening()"
    x-on:open-lease-preview-loading.window="opening($event.detail.requestId)"
    x-on:open-lease-preview.window="opening($event.detail.requestId)"
    x-on:lease-document-preview-closed.window="opening()"
    x-on:report-charts-loaded.window="loaded($event.detail)"
    class="border-b border-gray-100 bg-white px-8 py-3">
    <label class="inline-flex min-h-[38px] cursor-pointer items-center gap-2 text-sm text-gray-700">
        <x-form.checkbox x-bind:checked="charts" x-on:change="change($event.target.checked)" /> Include charts
    </label>
</div>
