{{-- One Upload Stamping window for a whole lease list. A row opens it with
     $dispatch('open-stamping-upload', { start_date, end_date, upload_url }). --}}
<div x-data="{ openUpload: false, shake: false, activeLease: {} }"
     @open-stamping-upload.window="activeLease = $event.detail; openUpload = true">
    <x-modals.lease-stamping-modal />
</div>
