@props(['accounts', 'account' => null])
{{-- System admin only: choose whose maintenance to check. Picking an account reloads the list. --}}
<section class="mb-6 rounded-xl border border-gray-100 bg-white p-5 shadow-lg">
    <x-form.form method="GET" :action="route('admin.maintenance.work-orders.index')" :autofocus="false" class="sm:max-w-lg">
        <x-form.input-label for="maintenance-account" value="Select Management User" class="mb-1" />
        <x-form.input-select id="maintenance-account" name="management_user_id" :submit-on-change="true"
            :options="collect(['' => 'My own account'])->union($accounts->mapWithKeys(fn ($user) => [$user->id => $user->name.' - '.$user->email]))->all()"
            :value="$account?->id" placeholder="My own account" />
    </x-form.form>
    @if($account)
        <p class="mt-3 text-sm text-gray-500" role="status">Showing maintenance of <span class="font-semibold text-slate-900">{{ $account->name }}</span>. View only: the account itself creates, assigns, completes and invoices its jobs.</p>
    @endif
</section>
