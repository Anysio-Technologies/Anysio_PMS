<x-app-layout>
    <div class="py-12 bg-gray-50 min-h-screen font-sans">
        <div class="max-w-page mx-auto px-4 sm:px-6 lg:px-8">

            <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-8">
                <div>
                    <nav class="flex mb-2" aria-label="Breadcrumb">
                        <a href="{{ route('admin.owners.index') }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-700 flex items-center transition-colors">
                            <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                            </svg>
                            Back to Owners List
                        </a>
                    </nav>
                    <h1 class="text-3xl font-bold text-slate-900 tracking-tight">Owner Details</h1>
                </div>

                @canany(['super-admin', 'owner.edit', 'owner.delete'])
                <div class="flex items-center gap-3">
                    @canany(['super-admin', 'owner.edit'])
                    @if ($owner->user)
                    <x-account.invite-link-button :user="$owner->user" :action="route('invite-link.owner', $owner)" />
                    @endif
                    <x-hub.invite-button :user="$owner->user" :action="\App\Services\Hub\HubMode::enabled() ? route('hub.invite.owner', $owner) : ''" />
                    @endcanany
                    @can('owner.edit')
                    <a href="{{ route('admin.owners.edit', $owner->id) }}"
                        class="inline-flex items-center px-4 py-2.5 border border-gray-300 shadow-sm text-sm font-medium rounded-lg text-gray-700 bg-white hover:bg-gray-50 transition-all">
                        <svg class="w-4 h-4 mr-2 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path>
                        </svg>
                        Edit Owner
                    </a>
                    @endcan

                    @can('owner.delete')
                    <form action="{{ route('admin.owners.destroy', $owner->id) }}" method="POST" onsubmit="return confirm('Are you sure you want to delete this owner?');">
                        @csrf @method('DELETE')
                        <button type="submit" class="inline-flex items-center px-4 py-2.5 border border-transparent text-sm font-medium rounded-lg text-white bg-red-600 hover:bg-red-700 shadow-sm transition-all">
                            <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path>
                            </svg>
                            Delete
                        </button>
                    </form>
                    @endcan
                </div>
                @endcanany
            </div>

            <div class="bg-white rounded-xl shadow-lg overflow-hidden border border-gray-100">
                <div class="px-8 py-8 border-b border-gray-100 bg-white">
                    <div class="flex items-center">
                        <div class="h-16 w-16 bg-indigo-100 rounded-full flex items-center justify-center text-indigo-700 text-2xl font-bold">
                            {{ mb_strtoupper(mb_substr($owner->user->name ?? 'P', 0, 1, 'UTF-8')) }}
                        </div>
                        <div class="ml-6">
                            <h2 class="text-2xl font-bold text-slate-900 tracking-tight">{{ $owner->user->name }}</h2>
                            <p class="text-sm text-gray-500 font-medium">{{ $owner->user->email }}</p>
                        </div>
                    </div>
                </div>

                <div class="px-8 py-10 bg-white">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-y-10 gap-x-12">

                        <div class="space-y-4">
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-widest border-l-4 border-indigo-500 pl-3">Identity</h3>
                            <div class="pl-4">
                                <label class="text-xs font-medium text-gray-400">IC / Passport Number</label>
                                <p class="text-sm font-semibold text-slate-700 mt-0.5">{{ $owner->ic_number ?? '—' }}</p>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-widest border-l-4 border-indigo-500 pl-3">Contact & Identity</h3>
                            <div class="pl-4">
                                <label class="text-xs font-medium text-gray-400">Primary Phone Number</label>
                                <p class="text-sm font-bold text-slate-900 mt-0.5">{{ $owner->phone ?? '—' }}</p>
                            </div>
                            @if($owner->additionalPhoneNumbers->isNotEmpty())
                                <div class="pl-4">
                                    <p class="text-xs font-medium text-gray-400">Additional Phone Numbers</p>
                                    <ul class="mt-0.5 space-y-1 text-sm font-semibold text-slate-700">
                                        @foreach($owner->additionalPhoneNumbers as $contact)
                                            <li>
                                                {{ $contact->phone }}
                                                @if(filled($contact->name) || filled($contact->relationship))
                                                    <span class="block text-xs font-normal text-gray-500">{{ collect([$contact->name, $contact->relationship])->filter(fn ($value) => filled($value))->implode(' · ') }}</span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                            <div class="pl-4">
                                <label class="text-xs font-medium text-gray-400">Gender</label>
                                <p class="text-sm font-bold text-slate-900 mt-0.5">{{ $owner->gender ?? '—' }}</p>
                            </div>
                        </div>

                        <div class="space-y-4">
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-widest border-l-4 border-indigo-500 pl-3">System Info</h3>
                            <div class="pl-4">
                                <label class="text-xs font-medium text-gray-400">Joined Date</label>
                                <p class="text-sm font-semibold text-slate-700 mt-0.5">
                                    {{ $owner->created_at ? $owner->created_at->format('d M Y, H:i') : 'N/A' }}
                                </p>
                            </div>
                            <x-wallet.balance :cents="$walletCents ?? 0" :url="route('admin.owners.wallet', $owner)" />
                            <div class="pl-4">
                                <label class="text-xs font-medium text-gray-400">Outstanding Owner Invoices</label>
                                <p class="text-sm font-semibold mt-0.5 {{ ($ownerOutstandingCents ?? 0) > 0 ? 'text-rose-600' : 'text-slate-700' }}">RM {{ number_format(($ownerOutstandingCents ?? 0) / 100, 2) }}</p>
                            </div>
                        </div>

                    </div>
                        @if($company)
                            <section class="mt-8 space-y-4 border-t border-gray-100 pt-6">
                                <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-widest border-l-4 border-indigo-500 pl-3">Company Details</h3>
                                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6 rounded-xl border border-gray-200 bg-slate-50 p-5">
                                        @if(filled($company->logo_path))
                                            <div class="md:col-span-2 lg:col-span-3">
                                                <img src="{{ asset('storage/' . $company->logo_path) }}" alt="{{ $company->name }} logo" class="h-20 w-20 object-contain" />
                                            </div>
                                        @endif
                                        @foreach(['name' => 'Company Name', 'ssm_old_number' => 'SSM Old Number', 'ssm_new_number' => 'SSM New Number', 'phone' => 'Company Phone', 'email' => 'Company Email', 'address' => 'Company Address'] as $field => $label)
                                            @if(filled($company->{$field}))
                                                <div class="min-w-0">
                                                    <p class="text-xs font-medium text-gray-400">{{ $label }}</p>
                                                    <p class="mt-1 text-sm font-semibold text-slate-900 break-words">{{ $company->{$field} }}</p>
                                                </div>
                                            @endif
                                        @endforeach
                                        @if(filled($company->ssm_cert_path))
                                            <div class="md:col-span-2 lg:col-span-3">
                                                <a href="{{ route('admin.owners.company-certificate', $owner) }}" target="_blank" rel="noopener" class="inline-flex rounded-lg border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-indigo-600 hover:bg-indigo-50">Preview SSM Certificate</a>
                                            </div>
                                        @endif
                                    </div>
                            </section>
                        @endif

                        @if($bankDetail)
                            <section class="mt-8 space-y-4 border-t border-gray-100 pt-6">
                                <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-widest border-l-4 border-indigo-500 pl-3">Bank Details</h3>
                                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 rounded-xl border border-gray-200 bg-slate-50 p-5">
                                    @foreach(['bank_name' => 'Bank Name', 'bank_code' => 'Bank Code', 'account_holder_name' => 'Account Holder'] as $field => $label)
                                        @if(filled($bankDetail->{$field}))
                                            <div>
                                                <p class="text-xs font-medium text-gray-400">{{ $label }}</p>
                                                <p class="mt-1 text-sm font-semibold text-slate-900 break-words">{{ $bankDetail->{$field} }}</p>
                                            </div>
                                        @endif
                                    @endforeach
                                    @if(filled($bankDetail->account_number))
                                        <div>
                                            <p class="text-xs font-medium text-gray-400">Account Number</p>
                                            <p class="mt-1 text-sm font-semibold text-slate-900">******{{ substr($bankDetail->account_number, -4) }}</p>
                                        </div>
                                    @endif
                                </div>
                            </section>
                        @endif

                    {{-- Property / Unit / Room --}}
                    <div class="mt-12 pt-8 border-t border-gray-100">

                        <div class="mb-8">
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-widest border-l-4 border-indigo-500 pl-3">
                                Property / Unit / Room
                            </h3>
                            <p class="text-sm text-gray-500 mt-2 pl-4">
                                Properties, units and rooms belonging to this owner.
                            </p>
                        </div>

                        <div class="space-y-10">
                            @if($properties->isEmpty() && $units->isEmpty() && $rooms->isEmpty())
                            <div class="rounded-xl border border-gray-200 bg-gray-50 px-6 py-8 text-center text-sm text-gray-500">
                                No properties, units or rooms assigned to this owner.
                            </div>
                            @endif

                            {{-- =========================
             PROPERTY
        ========================== --}}
                            @if($properties->isNotEmpty())
                            <div>
                                <div class="flex items-center justify-between mb-4">
                                    <h4 class="text-sm font-bold text-slate-900">
                                        Property
                                    </h4>
                                    <span class="text-xs text-gray-500">
                                        Total: {{ $properties->count() }}
                                    </span>
                                </div>

                                <div class="grid gap-3" style="grid-template-columns: repeat(auto-fill, 180px);">
                                    @foreach($properties as $property)
                                    @php
                                    $propertyBadge = get_status_badge($property->status ?? null);
                                    @endphp

                                    <div
                                        onclick="window.location='{{ route('admin.properties.show', $property->id) }}'"
                                        title="Click to view property details"
                                        class="cursor-pointer rounded-lg border border-gray-200 bg-white p-3 shadow-sm hover:shadow-md hover:border-indigo-300 hover:bg-indigo-50 transition-all min-h-[105px] flex flex-col justify-between">
                                        <div>
                                            <p class="text-sm font-semibold text-slate-900 break-words whitespace-normal leading-5">
                                                {{ filled($property->name) ? $property->display_name : 'Unnamed Property' }}
                                            </p>
                                            <p class="text-xs text-gray-500 mt-2">
                                                {{ $property->units_count }}
                                                {{ Str::plural('Unit', $property->units_count) }}
                                            </p>
                                        </div>

                                        <div class="mt-4">
                                            <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium {{ $propertyBadge }}">
                                                {{ $property->status ?? 'N/A' }}
                                            </span>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                            @endif


                            {{-- =========================
             UNIT
        ========================== --}}
                            @if($units->isNotEmpty())
                            <div>
                                <div class="flex items-center justify-between mb-4">
                                    <h4 class="text-sm font-bold text-slate-900">
                                        Unit
                                    </h4>
                                    <span class="text-xs text-gray-500">
                                        Total: {{ $units->count() }}
                                    </span>
                                </div>

                                <div class="grid gap-3" style="grid-template-columns: repeat(auto-fill, 180px);">
                                    @foreach($units as $unit)
                                    @php
                                    $unitBadge = get_status_badge($unit->status ?? null);
                                    @endphp

                                    <div
                                        onclick="window.location='{{ route('admin.units.show', $unit->id) }}'"
                                        title="Click to view unit details"
                                        class="cursor-pointer rounded-lg border border-gray-200 bg-white p-3 shadow-sm hover:shadow-md hover:border-indigo-300 hover:bg-indigo-50 transition-all min-h-[105px] flex flex-col justify-between">
                                        <div>


                                            <p class="text-sm font-semibold text-slate-900 break-words whitespace-normal leading-5">
                                                {{ filled($unit->unit_no) ? $unit->display_name : 'Unnamed Unit' }}
                                            </p>

                                            <p class="text-xs text-gray-500 mt-2">
                                                {{ $unit->rooms_count }}
                                                {{ Str::plural('Room', $unit->rooms_count) }}
                                            </p>

                                            <div class="mt-3 space-y-1">
                                                <p class="text-xs text-gray-500">
                                                    <span class="font-medium text-gray-600">Property:</span>
                                                </p>
                                                <p class="text-xs text-slate-700 break-words whitespace-normal leading-5">
                                                    {{ $unit->property?->display_name ?? 'No Property' }}
                                                </p>
                                            </div>
                                        </div>

                                        <div class="mt-4">
                                            <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium {{ $unitBadge }}">
                                                {{ $unit->status ?? 'N/A' }}
                                            </span>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                            @endif


                            {{-- =========================
             ROOM
        ========================== --}}
                            @if($rooms->isNotEmpty())
                            <div>
                                <div class="flex items-center justify-between mb-4">
                                    <h4 class="text-sm font-bold text-slate-900">
                                        Room
                                    </h4>
                                    <span class="text-xs text-gray-500">
                                        Total: {{ $rooms->count() }}
                                    </span>
                                </div>

                                <div
                                    class="grid gap-3"
                                    style="grid-template-columns: repeat(auto-fill, 180px);">
                                    @foreach($rooms as $room)
                                    @php
                                    $roomBadge = get_status_badge($room->status ?? null);
                                    @endphp

                                    <div
                                        onclick="window.location='{{ route('admin.rooms.show', $room->id) }}'"
                                        title="Click to view room details"
                                        class="cursor-pointer rounded-lg border border-gray-200 bg-white p-3 shadow-sm hover:shadow-md hover:border-indigo-300 hover:bg-indigo-50 transition-all min-h-[105px] flex flex-col justify-between">
                                        <div>
                                           

                                            <p class="text-sm font-semibold text-slate-900 break-words whitespace-normal leading-5">
                                                {{ filled($room->room_no) ? $room->display_name : 'Unnamed Room' }}
                                            </p>

                                            
                                            <div class="mt-3 space-y-2">
                                                <div>
                                                    <p class="text-xs text-gray-500">
                                                        <span class="font-medium text-gray-600">Property:</span>
                                                    </p>
                                                    <p class="text-xs text-slate-700 break-words whitespace-normal leading-5">
                                                        {{ $room->unit?->property?->display_name ?? 'No Property' }}
                                                    </p>
                                                </div>

                                                <div>
                                                    <p class="text-xs text-gray-500">
                                                        <span class="font-medium text-gray-600">Unit:</span>
                                                    </p>
                                                    <p class="text-xs text-slate-700 break-words whitespace-normal leading-5">
                                                        {{ $room->unit?->display_name ?? 'No Unit' }}
                                                    </p>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="mt-4">
                                            <span class="inline-flex px-2.5 py-1 rounded-full text-xs font-medium {{ $roomBadge }}">
                                                {{ $room->status ?? 'N/A' }}
                                            </span>
                                        </div>
                                    </div>
                                    @endforeach
                                </div>
                            </div>
                            @endif

                        </div>
                    </div>
                    @canany(['super-admin', 'invoice.tab'])
                        <section class="mt-8 space-y-4">
                            <h3 class="text-xs font-semibold text-gray-400 uppercase tracking-widest border-l-4 border-indigo-500 pl-3">Invoices</h3>
                            <div class="rounded-xl border border-gray-200 overflow-hidden">
                                <x-table.invoice-table :endpoint="route('admin.invoices.owner-rows', $owner)" :show-tenant="true" :sortable="false" />
                            </div>
                        </section>
                    @endcanany
                    <div class="mt-16 pt-8 border-t border-gray-100">
                        <div class="bg-gray-50 rounded-xl p-6 border border-gray-200/60">
                            <div class="flex items-center mb-3">
                                <svg class="w-4 h-4 text-gray-400 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path>
                                </svg>
                                <h3 class="text-xs font-bold text-gray-500 uppercase tracking-wider">Internal System Logs</h3>
                            </div>
                            <p class="text-sm text-gray-500 italic">No additional administrative notes available for this owner profile.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
