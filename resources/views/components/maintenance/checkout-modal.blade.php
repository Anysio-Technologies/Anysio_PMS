{{--
    Add a maintenance job from the Check Out window. The job is for the lease's place and its total is
    invoiced to the tenant at once, so the refund deducts it from the deposit.
    Open with: $dispatch('open-checkout-maintenance', { leaseId, place })
    On success it dispatches 'checkout-maintenance-added' with { leaseId, jobs, message }.
--}}
@canany(['super-admin', 'maintenance.create'])
@php($checkoutItemOptions = app(\App\Services\MaintenanceService::class)->ready() ? app(\App\Services\MaintenanceService::class)->itemOptions() : [])
{{-- z-[60]: opens on top of the Check Out window, which is also a z-50 overlay. --}}
<div class="relative z-[60]" x-data="{
        leaseId: '',
        place: '',
        error: '',
        open(detail) {
            this.leaseId = detail?.leaseId || '';
            this.place = detail?.place || '';
            this.error = '';
            // The form has its own Alpine scope, so it is found by id rather than $refs.
            const form = document.getElementById('checkout-maintenance-form');
            form?.reset();
            if (form) form.querySelector('[name=request_key]').value = this.requestKey();
            this.$dispatch('open-modal', 'checkout-maintenance');
        },
        requestKey() {
            // randomUUID only exists on https or localhost; fall back for other local addresses.
            if (window.crypto?.randomUUID) return window.crypto.randomUUID();
            return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
                const r = Math.random() * 16 | 0;
                return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
            });
        },
        fail(message) {
            // Shared error modal where the layout has it; the message also stays above the buttons.
            this.error = message;
            if (typeof window.showErrorModal === 'function') window.showErrorModal(message, 'Unable to add maintenance');
        },
        async submit(form) {
            if (!this.leaseId) return;
            this.error = '';
            form.dispatchEvent(new CustomEvent('form-loading', { detail: true }));
            try {
                const response = await fetch(@js(url('admin/maintenance/work-orders/checkout')) + '/' + encodeURIComponent(this.leaseId), {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
                    body: new FormData(form),
                });
                const result = await response.json().catch(() => ({}));
                if (!response.ok) {
                    const messages = Object.values(result.errors || {}).flat();
                    this.fail(messages.length ? messages.join('\n') : (result.message || `The job could not be added (error ${response.status}). Please try again.`));
                    return;
                }
                this.$dispatch('close-modal', 'checkout-maintenance');
                window.dispatchEvent(new CustomEvent('checkout-maintenance-added', { detail: { leaseId: this.leaseId, jobs: result.jobs || [], message: result.message } }));
            } catch (exception) {
                this.fail('The job could not be added. Check your connection and try again.');
            } finally {
                form.dispatchEvent(new CustomEvent('form-loading', { detail: false }));
            }
        },
    }" x-on:open-checkout-maintenance.window="open($event.detail)">
    <x-modal name="checkout-maintenance" :shake-on-backdrop="true">
        <x-form.form :async="true" id="checkout-maintenance-form" class="max-h-[calc(100dvh-3rem)] space-y-4 overflow-y-auto p-6" x-on:submit.prevent="submit($el)">
            <input type="hidden" name="request_key">
            <div class="flex items-center justify-between gap-4">
                <h2 class="text-xl font-semibold">Add Maintenance</h2>
                <button type="button" aria-label="Close" :disabled="loading" x-on:click="$dispatch('close-modal', 'checkout-maintenance')" class="rounded-md p-1 text-gray-400 hover:text-gray-600 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-500 disabled:opacity-50">
                    <svg class="h-6 w-6" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
            <p class="text-sm text-gray-600">A work order is created for <span class="font-semibold text-gray-900" x-text="place || 'this lease'"></span>. Its total is invoiced to the tenant now and taken from the deposit in this refund. Assign, add photos and complete the job later in Maintenance.</p>
            <x-maintenance.item-fields :item-options="$checkoutItemOptions" id-prefix="checkout-maintenance" />
            <div>
                <x-form.input-label for="checkout-maintenance-description" value="Problem description" :required="true" />
                <x-form.textarea id="checkout-maintenance-description" name="desc" required maxlength="20000" rows="3" placeholder="e.g. Hole in the bedroom wall found at check-out" />
            </div>
            <div>
                <x-form.input-label for="checkout-maintenance-location" value="Exact location (optional)" />
                <x-form.text-input id="checkout-maintenance-location" name="location_detail" maxlength="255" class="w-full" placeholder="e.g. bedroom wall" />
            </div>
            <x-maintenance.invoice-remarks id="checkout-maintenance-remarks" />
            <p x-show="error" x-text="error" role="alert" class="whitespace-pre-line text-sm text-red-700"></p>
            <div class="flex justify-end gap-2">
                <x-form.secondary-button type="button" x-on:click="$dispatch('close-modal', 'checkout-maintenance')">Cancel</x-form.secondary-button>
                <x-form.primary-button loading="loading">Add and Charge Tenant</x-form.primary-button>
            </div>
        </x-form.form>
    </x-modal>
</div>
@endcanany
