@props([
    'choices',            // Alpine expression: [{ value, label }]
    'selected',           // Alpine expression: the chosen value, or a blank for none
    'pick',               // Alpine statement that receives the new `value` ('' for none)
    'label',
    'placeholder' => 'Choose',
])
{{-- The shared dropdown for choices that change while the page is open. An empty choice uses the value "none". --}}
<div {{ $attributes }}
    @change.stop="if ($event.detail?.value != null) { const value = $event.detail.value === 'none' ? '' : $event.detail.value; {{ $pick }} }">
    <x-form.input-select x-effect="options = {{ $choices }}; selectedValues = [({{ $selected }}) || 'none']"
        x-bind:aria-label="'{{ $label }}'" :placeholder="$placeholder" :ignore-checkout-or-renew="true" :open-on-focus="false" />
</div>
