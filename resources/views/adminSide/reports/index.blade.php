<x-app-layout>
    <div class="min-h-screen bg-gray-50 py-12 font-sans">
        <div class="mx-auto max-w-page px-4 sm:px-6 lg:px-8">
            <div class="mb-8 flex flex-col items-start justify-between gap-4 md:flex-row md:items-center">
                <div>
                    <h1 class="text-3xl font-bold tracking-tight text-slate-900">Reports</h1>
                    <p class="mt-2 text-sm text-gray-500">View, print and manage your reports.</p>
                </div>
                @if($mayCreate && $manager)
                    <div x-data="{ loading: false }">
                        <x-form.primary-button type="button" loading="loading" @click="loading = true; window.location.href = {{ Js::from(route('admin.reports.create', $accountQuery)) }}">
                            <svg x-show="!loading" class="mr-2 h-4 w-4 shrink-0" aria-hidden="true" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" /></svg>
                            Create Report
                        </x-form.primary-button>
                    </div>
                @endif
            </div>

            <div class="overflow-hidden rounded-xl border border-gray-100 bg-white shadow-lg">
                <div class="border-b border-gray-100 bg-white p-5">
                    <x-form.form method="GET" action="{{ route('admin.reports.index') }}" :autofocus="false" class="flex flex-wrap items-end justify-between gap-4">
                        @can('super-admin')
                            <div class="w-full sm:w-72">
                                <x-form.input-label for="report-manager" value="Management account" class="mb-1" />
                                <x-form.input-select id="report-manager" name="management_user_id" :options="$managers" valueField="id" labelField="name" :value="$manager?->id" placeholder="Select an account" :submitOnChange="true" />
                            </div>
                        @endcan
                        @if($manager)<div class="ml-auto"><x-table.search placeholder="Search reports..." /></div>@endif
                    </x-form.form>
                </div>

                @if(!$manager)
                    <p class="px-6 py-12 text-center text-sm text-gray-500">Choose a management account to see its reports.</p>
                @elseif($reports->isEmpty())
                    <p class="px-6 py-12 text-center text-sm text-gray-500">{{ request('search') ? 'No reports match your search.' : 'No reports yet.' }}</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[900px] table-auto divide-y divide-gray-200 text-left">
                            <thead class="bg-gray-50">
                                <tr>
                                    @foreach(['Report', 'Data', 'Columns', 'Made by', 'Who can see', 'Updated'] as $heading)<x-table.th :name="$heading" />@endforeach
                                    @if($mayEditReports || $mayDelete)<th class="px-6 py-4 text-center text-xs font-semibold uppercase tracking-wider text-gray-500">Action</th>@endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                @foreach($reports as $report)
                                    <tr class="cursor-pointer transition-colors duration-150 hover:!bg-indigo-50" onclick="window.location='{{ route('admin.reports.show', $report) }}'">
                                        <td class="px-6 py-4">
                                            <a href="{{ route('admin.reports.show', $report) }}" class="text-sm font-medium text-slate-900 hover:text-indigo-600">{{ $report->name }}</a>
                                            @if($report->about)<div class="text-xs text-gray-500">{{ $report->about }}</div>@endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $topicNames[$report->topic] }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ count($report->definition['columns'] ?? []) }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">
                                            @if($report->isDefault())<x-ui.badge status="Default" class="!border-indigo-200 !bg-indigo-100 !text-indigo-800" />
                                            @else{{ $report->created_by === auth()->id() ? 'You' : ($report->creator?->name ?? '-') }}@endif
                                        </td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $report->is_shared ? 'Everyone' : 'Only me' }}</td>
                                        <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-700">{{ $report->updated_at->format('d/m/Y') }}</td>
                                        @if($mayEditReports || $mayDelete)
                                            <td class="whitespace-nowrap px-6 py-4 text-center text-sm font-medium">
                                                @if($changeable($report))
                                                    <div class="flex items-center justify-center space-x-2" onclick="event.stopPropagation();">
                                                        @if($mayEditReports)
                                                            <a href="{{ route('admin.reports.edit', $report) }}" class="rounded-lg bg-indigo-50 p-2 text-indigo-600 transition-colors hover:bg-indigo-100 hover:text-indigo-900" title="Edit" aria-label="Edit {{ $report->name }}">
                                                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                                                            </a>
                                                        @endif
                                                        @if($mayDelete)
                                                            <button type="button" x-data @click="$dispatch('report-delete', {{ Js::from(['name' => $report->name, 'url' => route('admin.reports.destroy', $report)]) }})" class="rounded-lg bg-red-50 p-2 text-red-600 transition-colors hover:bg-red-100 hover:text-red-900" title="Delete" aria-label="Delete {{ $report->name }}">
                                                                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                                            </button>
                                                        @endif
                                                    </div>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if($reports->hasPages())<div class="border-t border-gray-100 px-6 py-4">{{ $reports->links() }}</div>@endif
                @endif
            </div>
        </div>
    </div>

    @if($mayDelete)
        <div x-data="{ report: { name: '', url: '' } }" @report-delete.window="report = $event.detail; $dispatch('open-delete-report')">
            <x-modals.confirmation-modal id="delete-report" title="Delete Report">
                <x-form.form method="DELETE" x-bind:action="report.url" :autofocus="false" class="p-6">
                    <p class="text-sm text-gray-700">Delete "<span class="font-semibold" x-text="report.name"></span>"? Your invoices, payments and other records are not affected.</p>
                    <div class="mt-6 flex justify-end gap-2">
                        <x-form.secondary-button @click="$dispatch('close-delete-report')">Cancel</x-form.secondary-button>
                        <x-form.primary-button variant="danger" loading="loading">Delete</x-form.primary-button>
                    </div>
                </x-form.form>
            </x-modals.confirmation-modal>
        </div>
    @endif
</x-app-layout>
