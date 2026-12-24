{{-- The remark printed on a new maintenance invoice. --}}
@props(['id' => 'maintenance-invoice-remarks'])
<div {{ $attributes }}>
    <x-form.input-label :for="$id" value="Remark on the invoice (optional)" />
    <x-form.textarea :id="$id" name="invoice_remarks" maxlength="255" rows="2" placeholder="e.g. Deposit refund" />
    <p class="mt-1 text-xs text-gray-500">Leave it empty to print the job number.</p>
</div>
