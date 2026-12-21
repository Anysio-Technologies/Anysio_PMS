{{--
    One per page: the Undo Check Out confirmation. Open it with $dispatch('open-undo-checkout', { actionUrl }).
    It first asks the server (GET {actionUrl}) whether the check-out can be undone and which charges stay invoiced.
--}}
<x-modals.confirmation-modal id="undo-checkout-modal" title="Undo Check Out">
    <div x-data="{
            targetAction: '',
            reason: '',
            loadingDetails: false,
            returnsTo: '',
            charges: [],
            async load(actionUrl) {
                this.targetAction = actionUrl;
                this.reason = '';
                this.returnsTo = '';
                this.charges = [];
                this.loadingDetails = true;
                this.$dispatch('open-undo-checkout-modal');
                let message = '';
                try {
                    const response = await fetch(actionUrl, {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const data = await response.json().catch(() => ({}));
                    if (actionUrl !== this.targetAction) return;
                    if (response.ok) {
                        this.returnsTo = data.returns_to;
                        this.charges = data.charges || [];
                    } else {
                        message = data.message || 'The check-out details could not be loaded. Please try again.';
                    }
                } catch (error) {
                    message = 'The check-out details could not be loaded. Check your connection and try again.';
                }
                this.loadingDetails = false;
                if (message) {
                    this.$dispatch('close-undo-checkout-modal');
                    window.showErrorModal(message, 'Unable to undo the check-out');
                }
            }
        }"
        @open-undo-checkout.window="load($event.detail.actionUrl)">
        <x-form.form x-bind:action="targetAction" method="POST" class="p-6" id="undo-checkout-form" :preserve-textarea-enter="true">
            @csrf
            @method('PATCH')

            <p x-show="loadingDetails" class="mb-4 text-sm text-gray-500">Checking this lease...</p>

            <div x-show="returnsTo" class="mb-4 rounded-xl border border-amber-100 bg-amber-50 p-4 text-sm text-gray-700">
                The lease goes back to <span class="font-bold" x-text="returnsTo"></span> with the same dates and charges.
                Its draft refund, if any, is cancelled. No money moves.
            </div>

            <div x-show="charges.length" class="mb-4 rounded-xl border border-gray-200 p-4">
                <p class="text-sm font-semibold text-gray-800">These check-out charges stay invoiced to the tenant:</p>
                <ul class="mt-2 max-h-40 space-y-2 overflow-y-auto text-sm text-gray-700">
                    <template x-for="charge in charges" :key="charge.invoice_no">
                        <li class="flex justify-between gap-3">
                            <span><span class="font-semibold" x-text="charge.invoice_no"></span> <span x-text="charge.description"></span> <span class="text-gray-500" x-text="'(' + charge.status + ')'"></span></span>
                            <span class="shrink-0" x-text="'RM ' + charge.total"></span>
                        </li>
                    </template>
                </ul>
                <p class="mt-2 text-xs text-gray-600">Void any that are wrong from the lease's invoices.</p>
            </div>

            <div class="mb-4">
                <x-form.input-label for="undo-checkout-reason" value="Reason" :required="true" />
                <x-form.textarea id="undo-checkout-reason" name="reason" required x-model="reason" rows="3" maxlength="1000" class="mt-1"></x-form.textarea>
            </div>

            <div class="flex justify-end gap-2">
                <x-form.secondary-button type="button" @click="$dispatch('close-undo-checkout-modal')">Cancel</x-form.secondary-button>
                <x-form.primary-button type="submit" loading="loading" x-bind:disabled="!returnsTo || !reason.trim()">Undo Check Out</x-form.primary-button>
            </div>
        </x-form.form>
    </div>
</x-modals.confirmation-modal>
