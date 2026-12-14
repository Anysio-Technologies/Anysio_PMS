{{--
    One per page: the Cancel Lease confirmation. Open it with $dispatch('open-lease-confirm-modal', { actionUrl }).
    On Confirm it asks the server for the lease's unpaid invoices (GET {actionUrl}/unpaid-invoices).
    If there are any, a second window lists them; confirming there voids them all and cancels the lease.
--}}
<x-modals.confirmation-modal id="lease-confirm-modal" title="Cancel Lease">
    <div x-data="{
            targetAction: '',
            reason: '',
            voidUnpaid: false,
            setLoading(form, value) {
                form.dispatchEvent(new CustomEvent('form-loading', { detail: value, bubbles: true }));
            },
            async submit(form) {
                this.setLoading(form, true);
                if (this.voidUnpaid) { form.submit(); return; }
                try {
                    const response = await fetch(this.targetAction + '/unpaid-invoices', {
                        credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    });
                    const data = await response.json().catch(() => ({}));
                    if (!response.ok) {
                        this.setLoading(form, false);
                        window.showErrorModal(data.message || 'The unpaid invoices could not be checked. Please try again.', 'Unable to cancel the lease');
                        return;
                    }
                    if ((data.invoices || []).length) {
                        this.setLoading(form, false);
                        window.dispatchEvent(new CustomEvent('lease-cancel-unpaid-invoices', { detail: data }));
                        return;
                    }
                    form.submit();
                } catch (error) {
                    this.setLoading(form, false);
                    window.showErrorModal('The unpaid invoices could not be checked. Check your connection and try again.', 'Unable to cancel the lease');
                }
            }
        }"
        @open-lease-confirm-modal.window="targetAction = $event.detail.actionUrl; reason = ''; voidUnpaid = false"
        @lease-cancel-void-confirmed.window="voidUnpaid = true; $nextTick(() => submit(document.getElementById('lease-cancel-form')))">
        <x-form.form x-bind:action="targetAction" method="POST" class="p-6" :async="true" id="lease-cancel-form" @submit.prevent="submit($el)">
            @csrf
            @method('PATCH')
            <input type="hidden" name="void_unpaid_invoices" :value="voidUnpaid ? 1 : 0">

            <div class="flex items-center gap-3 text-amber-600 bg-amber-50 p-4 rounded-xl border border-amber-100 mb-4">
                <p class="text-sm font-semibold text-gray-700">Are you sure you want to cancel this lease? This action cannot be undone.</p>
            </div>

            <div class="mb-4">
                <x-form.input-label for="cancellation-reason" value="Cancellation Reason" :required="true" />
                <x-form.textarea id="cancellation-reason" name="cancellation_reason" required x-model="reason" rows="3" maxlength="1000" class="mt-1"
                    @keydown.enter.stop="if ($event.ctrlKey && !$event.isComposing && $event.keyCode !== 229) { $event.preventDefault(); $el.form.requestSubmit(); }"></x-form.textarea>
            </div>

            <div class="flex justify-end gap-2">
                <x-form.secondary-button type="button" @click="$dispatch('close-lease-confirm-modal')">Cancel</x-form.secondary-button>
                <x-form.primary-button type="submit" variant="danger" loading="loading" x-bind:disabled="!reason.trim()">Confirm</x-form.primary-button>
            </div>
        </x-form.form>
    </div>
</x-modals.confirmation-modal>

{{-- Second step: the lease still has unpaid invoices. --}}
<x-modals.confirmation-modal id="lease-cancel-invoices-modal" title="Void Unpaid Invoices?" maxWidth="sm:max-w-2xl" zIndex="z-[130]">
    <div x-data="{ invoices: [], totalBalance: '0.00', totalPaid: '0.00', canVoid: false, hasPaid: false }"
         @lease-cancel-unpaid-invoices.window="
            invoices = $event.detail.invoices || [];
            totalBalance = $event.detail.total_balance || '0.00';
            totalPaid = $event.detail.total_paid || '0.00';
            canVoid = !!$event.detail.can_void;
            hasPaid = invoices.some(invoice => Number(invoice.paid_cents || 0) > 0);
            $dispatch('open-lease-cancel-invoices-modal')"
         class="p-6 space-y-4">
        <p class="text-sm text-gray-700">
            This lease still has <span class="font-semibold" x-text="invoices.length"></span>
            <span x-text="invoices.length === 1 ? 'unpaid invoice' : 'unpaid invoices'"></span>.
            <span x-show="canVoid">Confirm to void them all and cancel the lease.</span>
        </p>

        <div class="max-h-80 overflow-y-auto rounded-xl border border-gray-200">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-4 py-2 text-left">Invoice</th>
                        <th class="px-4 py-2 text-left">Items</th>
                        <th class="px-4 py-2 text-right">Total (RM)</th>
                        <th class="px-4 py-2 text-right">Unpaid (RM)</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-for="invoice in invoices" :key="invoice.invoice_no">
                        <tr class="align-top">
                            <td class="px-4 py-2">
                                <p class="font-semibold text-gray-900" x-text="invoice.invoice_no"></p>
                                <p class="text-xs text-gray-500"><span x-text="invoice.status"></span><span x-show="invoice.due_date" x-text="', due ' + invoice.due_date"></span></p>
                            </td>
                            <td class="px-4 py-2 text-gray-700">
                                <template x-for="(item, index) in invoice.items" :key="index">
                                    <p class="flex justify-between gap-3"><span x-text="item.description"></span><span class="text-gray-500" x-text="item.amount"></span></p>
                                </template>
                            </td>
                            <td class="px-4 py-2 text-right text-gray-700" x-text="invoice.total"></td>
                            <td class="px-4 py-2 text-right font-semibold text-rose-600" x-text="invoice.balance"></td>
                        </tr>
                    </template>
                </tbody>
                <tfoot class="bg-gray-50">
                    <tr>
                        <td colspan="3" class="px-4 py-2 text-right font-semibold text-gray-800">Total unpaid</td>
                        <td class="px-4 py-2 text-right font-bold text-rose-600" x-text="'RM ' + totalBalance"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <p x-show="hasPaid" class="text-xs text-gray-600">
            RM <span x-text="totalPaid"></span> already paid on these invoices goes back to the tenant's wallet when they are voided.
        </p>
        <p x-show="!canVoid" class="rounded-lg bg-rose-50 p-3 text-sm text-rose-700">
            You don't have permission to void invoices. Ask someone who can void invoices, or settle them first.
        </p>

        <div class="flex justify-end gap-2">
            <x-form.secondary-button type="button" @click="$dispatch('close-lease-cancel-invoices-modal')">Back</x-form.secondary-button>
            <x-form.primary-button type="button" variant="danger" x-show="canVoid"
                @click="$dispatch('close-lease-cancel-invoices-modal'); window.dispatchEvent(new CustomEvent('lease-cancel-void-confirmed'))">
                Void All and Cancel Lease
            </x-form.primary-button>
        </div>
    </div>
</x-modals.confirmation-modal>
