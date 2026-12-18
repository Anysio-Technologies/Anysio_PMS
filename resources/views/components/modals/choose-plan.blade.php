{{-- The free demo has ended: the account holder chooses a paid plan; paying its invoice then opens PMS again. --}}
@php
    $isHolder = auth()->user()->is($account);
    $choices = $isHolder ? app(\App\Services\Hub\DemoPlanService::class)->plans($account) : ['can_choose' => false, 'plans' => []];
@endphp
<div x-data x-init="document.body.style.overflow = 'hidden'" class="fixed inset-0 z-[70] flex items-center justify-center bg-gray-900/60 p-4" role="dialog" aria-modal="true" aria-labelledby="choose-plan-title">
    <div class="max-h-[calc(100dvh-2rem)] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 shadow-xl">
        <h2 id="choose-plan-title" class="text-lg font-semibold text-gray-900">{{ __('Your demo has ended') }}</h2>
        <p class="mt-1 text-sm text-gray-600">
            {{ $isHolder ? __('Choose a package to keep using Anysio PMS. Your data stays as it is.') : __('Please ask your account owner to choose a package.') }}
        </p>

        @if ($errors->has('plan_id') || isset($choices['error']))
            <p class="mt-3 rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $errors->first('plan_id') ?: $choices['error'] }}</p>
        @endif

        @if ($choices['can_choose'] && $choices['plans'])
            <x-form.form method="POST" action="{{ route('subscription.plan.store') }}" class="mt-4 space-y-3">
                @foreach ($choices['plans'] as $plan)
                    <label class="flex cursor-pointer items-center justify-between gap-3 rounded-lg border border-gray-200 p-4 has-[:checked]:border-indigo-500 has-[:checked]:bg-indigo-50">
                        <span class="flex items-center gap-3">
                            <input type="radio" name="plan_id" value="{{ $plan['id'] }}" required class="text-indigo-600 focus:ring-indigo-500" @checked($loop->first)>
                            <span class="font-medium text-gray-900">{{ $plan['name'] }}</span>
                        </span>
                        <span class="text-sm text-gray-700">
                            RM {{ number_format($plan['price'] / 100, 2) }} / {{ $plan['price_mode'] === 'yearly' ? __('year') : __('month') }}
                        </span>
                    </label>
                @endforeach
                <div class="flex justify-end gap-2 pt-2">
                    <x-form.secondary-button type="submit" form="choose-plan-logout">{{ __('Log out') }}</x-form.secondary-button>
                    <x-form.primary-button>{{ __('Choose package') }}</x-form.primary-button>
                </div>
            </x-form.form>
        @else
            @if ($isHolder && ! isset($choices['error']))
                <p class="mt-3 text-sm text-gray-600">{{ __('Please contact the Anysio team to choose your package.') }}</p>
            @endif
            <div class="mt-4 flex justify-end">
                <x-form.secondary-button type="submit" form="choose-plan-logout">{{ __('Log out') }}</x-form.secondary-button>
            </div>
        @endif
        <form id="choose-plan-logout" method="POST" action="{{ route('logout') }}" class="hidden">@csrf</form>
    </div>
</div>
