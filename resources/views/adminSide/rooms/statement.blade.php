@php($backUrl = route(['property' => 'admin.properties.show', 'unit' => 'admin.units.show', 'room' => 'admin.rooms.show'][$type], $place->getKey()))
<x-app-layout>
    <div class="py-12 bg-gray-50 min-h-screen font-sans">
        <div class="max-w-page mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row justify-between items-start md:items-end gap-4 mb-8">
                <div>
                    <a href="{{ $backUrl }}" class="mb-3 inline-flex items-center text-indigo-600 hover:text-indigo-900 text-sm font-medium transition-colors">
                        <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path>
                        </svg>
                        Back to {{ ucfirst($type) }}
                    </a>
                    <h1 class="text-3xl font-bold text-slate-900 tracking-tight">Statement of Account</h1>
                    <p class="mt-2 text-sm text-gray-500">{{ $statement['place'] }}: what the owner was billed and paid. Tenant invoices are on the lease statement.</p>
                </div>
                <x-form.primary-button type="button" x-data
                    @click="window.documentLayout.printDocument(document.getElementById('place-statement').outerHTML, {{ Js::from('Statement '.$statement['place']) }})">Print</x-form.primary-button>
            </div>

            <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-6 mb-8">
                <x-form.form method="GET" :action="route('admin.invoices.place-statement', ['type' => $type, 'id' => $place->getKey()])" :autofocus="false"
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end">
                    <div>
                        <x-form.input-label for="statement_from" value="From" />
                        <x-form.date-input id="statement_from" name="statement_from" :value="$statement['from']->toDateString()" />
                    </div>
                    <div>
                        <x-form.input-label for="statement_to" value="To" />
                        <x-form.date-input id="statement_to" name="statement_to" :value="$statement['to']->toDateString()" />
                    </div>
                    <div>
                        <x-form.primary-button loading="loading">Show</x-form.primary-button>
                    </div>
                </x-form.form>
                @if($statement['other_owners'])
                    <p class="mt-4 text-sm text-amber-600">This statement also includes invoices billed to an earlier owner: {{ implode(', ', $statement['other_owners']) }}. Check it before you send it to the current owner.</p>
                @endif
            </div>

            <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-6 overflow-x-auto">
                @include('adminSide.rooms.partials.statement-document')
            </div>
        </div>
    </div>
</x-app-layout>
