{{-- Void confirmation shared by every invoice list; open it with $dispatch('open-void-modal', { actionUrl, invoiceNumber, leaseId }). --}}
@php
    $failedVoidModal = session('failed_modal');
    $reopenVoidModal = ($failedVoidModal['id'] ?? null) === 'invoice-void'
        ? [
            'actionUrl' => route('admin.invoices.void', $failedVoidModal['invoice_id']),
            'invoiceNumber' => $failedVoidModal['invoice_number'],
            'leaseId' => $failedVoidModal['lease_id'],
            'reason' => old('reason', ''),
            'wrongPayment' => (bool) old('wrong_payment'),
            'receivedAmount' => (string) old('received_amount', ''),
        ] : null;
@endphp
<x-modals.confirmation-modal id="void-modal" title="Void Invoice" maxWidth="sm:max-w-lg">
    <div x-data="{ actionUrl: '', invoiceNumber: '', leaseId: '', reason: '', loading: false }"
        x-init="if (@js($reopenVoidModal !== null)) $nextTick(() => $dispatch('open-void-modal', @js($reopenVoidModal)))"
        @open-void-modal.window="
            actionUrl = $event.detail.actionUrl;
            invoiceNumber = $event.detail.invoiceNumber;
            leaseId = $event.detail.leaseId || '';
            reason = $event.detail.reason || '';
            $dispatch('check-void-payment', { url: actionUrl.replace(/\/void$/, '/recorded-payment'),
                wrongPayment: $event.detail.wrongPayment, receivedAmount: $event.detail.receivedAmount });
        ">
            <!-- Optional: Display invoice number in the modal content -->
            <x-form.form :action="''" x-bind:action="actionUrl" method="POST" loading="loading">
                @csrf
                @method('PATCH')
                <input type="hidden" name="redirect" value="{{ request()->url() }}">
                <input type="hidden" name="active_id" :value="leaseId">

                <div class="p-6 space-y-4">
                    <div class="flex items-center gap-3 text-amber-600 bg-amber-50 p-4 rounded-xl border border-amber-100 mb-4">
                        <svg class="w-6 h-6 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                        <p class="text-sm text-slate-600 font-medium">
                            Are you sure you want to void invoice <span class="font-bold text-slate-900" x-text="invoiceNumber"></span>? This action cannot be undone.
                        </p>
                    </div>

                    <div>
                        <x-form.input-label value="Reason for Voiding" class="mb-1" />
                        <textarea @keydown.enter.stop="if ($event.ctrlKey &amp;&amp; !$event.isComposing &amp;&amp; $event.keyCode !== 229) { $event.preventDefault(); if (!loading) $el.form.requestSubmit(); }" name="reason" x-model="reason" rows="3" required
                            class="w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm text-sm"></textarea>
                    </div>

                    <x-invoices.wrong-payment-fields event="check-void-payment" />
                </div>

                <div class="px-6 py-4 bg-gray-50/50 border-t border-gray-100 flex justify-end space-x-3">
                    <button type="button" @click="$dispatch('close-void-modal')" class="px-4 py-2 bg-gray-200 text-gray-700 rounded-md text-xs font-semibold uppercase hover:bg-gray-300 transition-colors">
                        Cancel
                    </button>
                    <x-form.primary-button type="submit" loading="loading" class="px-4 py-2 bg-rose-600 text-white rounded-md text-xs font-semibold uppercase hover:bg-rose-700">
                        Confirm Void
                    </x-form.primary-button>
                </div>
            </x-form.form>
        </div>
    </x-modals.confirmation-modal>
