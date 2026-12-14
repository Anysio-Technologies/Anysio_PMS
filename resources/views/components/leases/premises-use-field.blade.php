{{--
    "Use of Premises" field on Create Lease and Renew Lease.
    Shown only when the template chosen in the agreement select (inputId) prints the premises_use
    variable AND the chosen place uses it (Settings > Lease > Agreement Fields, see PremisesUseService;
    the page defines window.leasePlaceUsesPremises). When hidden the input is disabled, so nothing
    is sent: a renewal keeps the current use.
--}}
@props(['templates', 'inputId' => 'document_id'])

@php
    $premisesUse = app(\App\Services\PremisesUseService::class);
    $premisesEnabled = \App\Services\PremisesUseService::enabled($premisesUse->rule(get_effective_user()));
    $premisesTemplateIds = $premisesEnabled
        ? collect($templates)
            ->filter(fn ($template) => $premisesUse->templateUsesIt($template))
            ->map(fn ($template) => (string) $template->id)
            ->values()
        : collect();
@endphp

@if($premisesEnabled)
    <div class="mt-4"
         x-data="{
            templateIds: @js($premisesTemplateIds),
            show: false,
            sync() {
                const selected = document.getElementById(@js($inputId))?.value || '';
                const placeUsesIt = typeof window.leasePlaceUsesPremises === 'function' ? window.leasePlaceUsesPremises() : false;
                this.show = placeUsesIt && this.templateIds.includes(String(selected));
            }
         }"
         x-init="$nextTick(() => sync())"
         @change.window="$nextTick(() => sync())"
         x-show="show"
         x-cloak>
        <x-form.input-label for="premises_use" value="Use of Premises" class="mb-1" />
        <x-form.text-input name="premises_use" id="premises_use" maxlength="255" value="{{ old('premises_use') }}"
            placeholder="e.g. Retail shop, Restaurant, Office" class="w-full"
            data-locked x-bind:disabled="!show" />
        <p class="mt-1 text-xs text-gray-500">The chosen agreement prints this. On a renewal, leave it empty to keep the current use.</p>
        <x-form.input-error :messages="$errors->get('premises_use')" class="mt-1" />
    </div>
@endif
