@php
    $editing = $release->exists;
    $existing = $release->exists ? $release->changes->keyBy('id') : collect();
    $imageUrl = fn ($change, $side) => $change?->imagePath($side) ? route('whats-new.image', [$change, $side]) : null;
    // After a failed save, rows come back from old input; their saved pictures come from the database.
    $rows = old('changes') !== null
        ? collect(old('changes'))->map(function ($row, $key) use ($existing, $imageUrl) {
            $change = $existing->get($row['id'] ?? '');
            return [
                'key' => (string) $key,
                'id' => $change?->id,
                'type' => $row['type'] ?? 'improved',
                'category' => $row['category'] ?? 'general',
                'area' => $row['area'] ?? '',
                'title' => $row['title'] ?? '',
                'description' => $row['description'] ?? '',
                'audiences' => array_values((array) ($row['audiences'] ?? [])),
                'before_url' => $imageUrl($change, 'before'),
                'after_url' => $imageUrl($change, 'after'),
                'remove_before_image' => !empty($row['remove_before_image']),
                'remove_after_image' => !empty($row['remove_after_image']),
            ];
        })->values()
        : $existing->values()->map(fn ($change, $index) => [
            'key' => (string) $index,
            'id' => $change->id,
            'type' => $change->type->value,
            'category' => $change->category?->value ?? 'general',
            'area' => $change->area ?? '',
            'title' => $change->title,
            'description' => $change->description ?? '',
            'audiences' => array_map(fn ($a) => $a->value, $change->audiences()),
            'before_url' => $imageUrl($change, 'before'),
            'after_url' => $imageUrl($change, 'after'),
            'remove_before_image' => false,
            'remove_after_image' => false,
        ]);
    $rowErrors = collect($errors->getMessages())
        ->filter(fn ($m, $field) => str_starts_with($field, 'changes.'))
        ->groupBy(fn ($m, $field) => explode('.', $field)[1] ?? '', true)
        ->map(fn ($group) => $group->flatten()->values())
        ->all();
    $selectClass = 'h-[38px] w-full rounded-md border-gray-300 px-3 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
@endphp
<x-app-layout>
    <div class="min-h-screen bg-gray-50 py-8">
        <div class="mx-auto max-w-5xl px-4 sm:px-6 lg:px-8"
             x-data="{
                rows: @js($rows),
                rowErrors: @js($rowErrors),
                nextKey: {{ $rows->count() + 1000 }},
                saveAction: 'draft',
                addRow() {
                    this.rows.push({ key: String(this.nextKey++), id: null, type: 'improved', category: 'general', area: '', title: '', description: '', audiences: ['staff'],
                        before_url: null, after_url: null, remove_before_image: false, remove_after_image: false });
                    this.$nextTick(() => document.getElementById('change-title-' + this.rows[this.rows.length - 1].key)?.focus());
                },
                removeRow(index) { this.rows.splice(index, 1); },
                move(index, step) {
                    const target = index + step;
                    if (target < 0 || target >= this.rows.length) return;
                    const [row] = this.rows.splice(index, 1);
                    this.rows.splice(target, 0, row);
                },
             }">

            <x-form.form method="{{ $editing ? 'PUT' : 'POST' }}" enctype="multipart/form-data"
                         action="{{ $editing ? route('admin.releases.update', $release) : route('admin.releases.store') }}"
                         :preserveTextareaEnter="true" :autofocus="false" class="space-y-5">

                <div class="flex flex-col items-start justify-between gap-4 md:flex-row md:items-center">
                    <div class="min-w-0">
                        <nav class="text-sm text-gray-500" aria-label="Breadcrumb">
                            <a href="{{ route('admin.releases.index') }}" class="text-indigo-600 hover:text-indigo-800">Release Notes</a>
                            <span aria-hidden="true">/</span> {{ $editing ? 'Edit' : 'New' }}
                        </nav>
                        <h1 class="mt-1 text-2xl font-bold text-slate-900">{{ $editing ? 'Edit '.($release->version ? 'update '.$release->version : 'draft') : 'New update' }}</h1>
                        <p class="mt-1 text-sm text-gray-500">
                            @if($editing && $release->isPublished())
                                Published on {{ $release->published_at->format('d/m/Y') }}. Readers can see it.
                            @else
                                Draft. Readers cannot see it until you publish.
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        @if($editing)
                            <a href="{{ route('admin.releases.show', $release) }}" class="text-sm font-medium text-indigo-600 hover:text-indigo-800">Preview</a>
                        @endif
                        <a href="{{ route('admin.releases.index') }}" class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50">Cancel</a>
                        {{-- The submit buttons disable themselves while saving, so the chosen action travels in a hidden field. --}}
                        <input type="hidden" name="action" :value="saveAction">
                        <button type="submit" @click="saveAction = 'draft'; $el.form.elements.action.value = 'draft'"
                                class="inline-flex items-center rounded-md border border-gray-300 bg-white px-4 py-2 text-xs font-semibold uppercase tracking-widest text-gray-700 shadow-sm hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500"
                                @if($editing && $release->isPublished()) title="Saving as a draft hides this update from readers." @endif>
                            {{ $editing && $release->isPublished() ? 'Unpublish & Save Draft' : 'Save Draft' }}
                        </button>
                        <x-form.primary-button @click="saveAction = 'publish'; $el.form.elements.action.value = 'publish'" loading="loading">{{ $editing && $release->isPublished() ? 'Save & Publish' : 'Publish' }}</x-form.primary-button>
                    </div>
                </div>

                @if($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                        <p class="font-semibold">Not saved. Fix these first:</p>
                        <ul class="mt-1 list-disc space-y-0.5 pl-5">
                            @foreach($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                        @if(old('changes'))
                            <p class="mt-2">Pictures you picked were not uploaded. Pick them again before saving.</p>
                        @endif
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-4 rounded-xl border border-gray-100 bg-white p-5 shadow-sm md:grid-cols-4">
                    <div>
                        <x-form.input-label for="version" value="Update No." info="Leave it empty: publishing gives the next number (1, 2, 3…). Each number can be used once." :floatingInfo="true" />
                        <x-form.text-input id="version" name="version" :value="old('version', $release->version)" maxlength="5" inputmode="numeric" class="mt-1" placeholder="Given when published" />
                        <x-form.input-error :messages="$errors->get('version')" class="mt-1" />
                    </div>
                    <div class="md:col-span-3">
                        <x-form.input-label for="title" value="Title" :required="true" />
                        <x-form.text-input id="title" name="title" :value="old('title', $release->title)" maxlength="150" required class="mt-1" placeholder="e.g. Faster meter readings and a new invoice list" />
                        <x-form.input-error :messages="$errors->get('title')" class="mt-1" />
                    </div>
                    <div class="md:col-span-4">
                        <x-form.input-label for="summary" value="Summary" />
                        <x-form.textarea id="summary" name="summary" rows="2" maxlength="2000" class="mt-1" placeholder="A short note shown above the list of changes">{{ old('summary', $release->summary) }}</x-form.textarea>
                        <x-form.input-error :messages="$errors->get('summary')" class="mt-1" />
                    </div>
                </div>

                <section class="space-y-4" aria-labelledby="changes-heading">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="changes-heading" class="text-lg font-semibold text-gray-900">Changes</h2>
                            <p class="text-sm text-gray-500">One entry per change. Add a before and an after picture to show a design change. Pictures up to 2 MB (JPG, PNG or WEBP), at most 20 new pictures per save.</p>
                        </div>
                        <x-form.secondary-button type="button" @click="addRow()">+ Add Change</x-form.secondary-button>
                    </div>

                    <template x-for="(row, index) in rows" :key="row.key">
                        <div class="rounded-xl border bg-white p-5 shadow-sm" :class="rowErrors[row.key] ? 'border-red-300' : 'border-gray-100'">
                            <input type="hidden" :name="`changes[${row.key}][id]`" :value="row.id ?? ''">
                            <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-semibold text-gray-700" x-text="'Change ' + (index + 1)"></p>
                                <div class="flex items-center gap-1">
                                    <button type="button" class="rounded-md px-2 py-1 text-sm text-gray-600 hover:bg-gray-100 disabled:opacity-40" @click="move(index, -1)" :disabled="index === 0" aria-label="Move up">↑</button>
                                    <button type="button" class="rounded-md px-2 py-1 text-sm text-gray-600 hover:bg-gray-100 disabled:opacity-40" @click="move(index, 1)" :disabled="index === rows.length - 1" aria-label="Move down">↓</button>
                                    <button type="button" class="rounded-md px-2 py-1 text-sm font-medium text-red-600 hover:bg-red-50" @click="removeRow(index)">Remove</button>
                                </div>
                            </div>

                            <template x-if="rowErrors[row.key]">
                                <ul class="mb-3 list-disc space-y-0.5 pl-5 text-sm text-red-700">
                                    <template x-for="message in rowErrors[row.key]"><li x-text="message"></li></template>
                                </ul>
                            </template>

                            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                                <div>
                                    <label :for="`change-type-${row.key}`" class="block text-sm font-medium uppercase text-gray-700">Type <span class="text-red-500">*</span></label>
                                    <select :id="`change-type-${row.key}`" :name="`changes[${row.key}][type]`" x-model="row.type" class="{{ $selectClass }} mt-1" required>
                                        @foreach($types as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label :for="`change-category-${row.key}`" class="block text-sm font-medium uppercase text-gray-700">Category <span class="text-red-500">*</span></label>
                                    <select :id="`change-category-${row.key}`" :name="`changes[${row.key}][category]`" x-model="row.category" class="{{ $selectClass }} mt-1" required>
                                        @foreach($categories as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="md:col-span-2">
                                    <label :for="`change-area-${row.key}`" class="block text-sm font-medium uppercase text-gray-700">Page or module</label>
                                    <x-form.text-input x-bind:id="`change-area-${row.key}`" x-bind:name="`changes[${row.key}][area]`" x-model="row.area" maxlength="80" class="mt-1" placeholder="e.g. Invoices" />
                                </div>
                                <div class="md:col-span-4">
                                    <label :for="`change-title-${row.key}`" class="block text-sm font-medium uppercase text-gray-700">Title <span class="text-red-500">*</span></label>
                                    <x-form.text-input x-bind:id="`change-title-${row.key}`" x-bind:name="`changes[${row.key}][title]`" x-model="row.title" maxlength="150" required class="mt-1" placeholder="e.g. New look for the invoice list" />
                                </div>
                                <div class="md:col-span-4">
                                    <label :for="`change-description-${row.key}`" class="block text-sm font-medium uppercase text-gray-700">Details</label>
                                    <x-form.textarea x-bind:id="`change-description-${row.key}`" x-bind:name="`changes[${row.key}][description]`" x-model="row.description" rows="3" maxlength="5000" class="mt-1" placeholder="What changed and what users should do differently. **Bold** and lists work."></x-form.textarea>
                                </div>
                                <fieldset class="md:col-span-4">
                                    <legend class="block text-sm font-medium uppercase text-gray-700">Show to <span class="text-red-500">*</span></legend>
                                    <div class="mt-2 flex flex-wrap gap-5">
                                        @foreach($audiences as $value => $label)
                                            <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                                                <x-form.checkbox x-bind:name="`changes[${row.key}][audiences][]`" value="{{ $value }}" x-model="row.audiences" />
                                                {{ $label }}
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>

                                @foreach(['before' => 'Before picture', 'after' => 'After picture'] as $side => $label)
                                    <div class="md:col-span-2">
                                        <label :for="`change-{{ $side }}-${row.key}`" class="block text-sm font-medium uppercase text-gray-700">{{ $label }}</label>
                                        <template x-if="row.{{ $side }}_url && !row.remove_{{ $side }}_image">
                                            <img :src="row.{{ $side }}_url" alt="Saved {{ strtolower($label) }}" class="mt-1 max-h-40 rounded-md border border-gray-200 bg-gray-50 object-contain">
                                        </template>
                                        <x-form.file-input x-bind:id="`change-{{ $side }}-${row.key}`" x-bind:name="`changes[${row.key}][{{ $side }}_image]`" accept="image/jpeg,image/png,image/webp" class="mt-2" />
                                        <template x-if="row.{{ $side }}_url">
                                            <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                                                <x-form.checkbox x-bind:name="`changes[${row.key}][remove_{{ $side }}_image]`" value="1" x-model="row.remove_{{ $side }}_image" />
                                                Remove saved picture
                                            </label>
                                        </template>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </template>

                    <div x-show="rows.length === 0" class="rounded-xl border border-dashed border-gray-300 bg-white py-10 text-center">
                        <p class="text-sm text-gray-500">No changes yet. Add one to describe what changed.</p>
                        <button type="button" class="mt-3 text-sm font-medium text-indigo-600 hover:text-indigo-800" @click="addRow()">+ Add Change</button>
                    </div>
                </section>
            </x-form.form>
        </div>
    </div>
</x-app-layout>
