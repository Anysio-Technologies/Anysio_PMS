{{-- Choose the template of the statement or report shown in the document preview. Shows only for those two. Behaviour: resources/js/invoice-statement.js. --}}
<div x-data="statementTemplatePicker()" x-show="templates.length" x-cloak
    x-on:open-preview-modal.window="opening()"
    x-on:open-lease-preview-loading.window="opening($event.detail.requestId)"
    x-on:open-lease-preview.window="opening($event.detail.requestId)"
    x-on:lease-document-preview-closed.window="opening()"
    x-on:statement-templates-loaded.window="loaded($event.detail)"
    class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b border-gray-100 bg-white px-8 py-3">
    <x-form.input-label class="shrink-0" value="Template" />
    <div class="w-full sm:w-96">
        <x-form.input-select x-model="chosen" x-effect="options = templates"
            @change="choose($event.detail?.value)" :ignore-checkout-or-renew="true" placeholder="Choose a template" />
    </div>
</div>
