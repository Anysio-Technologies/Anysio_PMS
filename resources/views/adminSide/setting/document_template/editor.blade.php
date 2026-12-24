{{--
    The editor of every document template: a new one, a copy of one, or a new version of one.
    Behaviour: resources/js/document-editor/page.js.
--}}
@php
    $isEdit = $documentTemplate !== null;
    $label = $categories[$category];
    $isLegal = in_array($category, ['tos', 'privacy'], true);
    $action = $isEdit ? route('admin.document-templates.update', $documentTemplate->id) : route('admin.document-templates.store');
    $html = old('html_template', $source->html_template ?? '');
    $title = old('title', $isEdit ? $documentTemplate->title : ($source ? 'Copy of '.$source->title : ''));
    $ownerId = old('user_id', $source->user_id ?? $user->id);
    $showStart = !$isEdit && !$source && blank($html);
    $tool = 'inline-flex h-9 min-w-9 items-center justify-center rounded-md px-2 text-sm text-gray-700 transition hover:bg-indigo-50 hover:text-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600 disabled:cursor-not-allowed disabled:opacity-40';
    $select = 'h-9 rounded-md border-gray-300 py-0 pl-2 pr-8 text-sm text-gray-700 focus:border-indigo-500 focus:ring-indigo-500';
    $on = "'bg-indigo-100 !text-indigo-700'";
@endphp

<x-app-layout>
    <div class="min-h-screen bg-gray-50 py-8"
         x-data="documentEditor(@js([
            'category' => $category,
            'source' => $html,
            'standard' => $standardLayout,
            'activeOwners' => $activeOwners,
            'draftKey' => auth()->id().':'.($isEdit ? $documentTemplate->id : 'new:'.$category.($source ? ':'.$source->id : '')),
            'sample' => $sample,
            'hidden' => $hiddenVariables,
            'unsaved' => filled(old('html_template')),
            'maxLength' => \App\Models\DocumentTemplate::MAX_HTML_LENGTH,
         ]))">
        <div class="mx-auto max-w-page px-4 sm:px-6 lg:px-8">
            <form x-ref="form" method="POST" action="{{ $action }}" @submit="submit($event)">
                @csrf
                @if($isEdit) @method('PUT') @endif
                <input type="hidden" name="category" value="{{ $category }}">
                <input type="hidden" name="html_template" x-ref="html">
                @if($isOwnerAdmin)
                    <input type="hidden" name="user_id" value="{{ $ownerId }}">
                @endif

                <div class="mb-4 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                    <div>
                        <a href="{{ route('admin.document-templates.index') }}" class="flex items-center text-sm font-medium text-indigo-600 transition-colors hover:text-indigo-900">
                            <svg class="mr-1 h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                            Back to List
                        </a>
                        <h1 class="mt-2 text-2xl font-bold text-slate-900">{{ $isEdit ? 'Edit' : 'New' }} {{ $label }}</h1>
                        <p class="mt-1 text-sm text-gray-500">
                            Saves as version {{ $nextVersion }}.
                            @if($isEdit) Documents that use version {{ $documentTemplate->version }} keep it. @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <x-form.secondary-button type="button" x-bind:disabled="!ready" @click="showPreview()">Preview</x-form.secondary-button>
                        <x-form.primary-button type="submit" loading="saving">{{ $isEdit ? 'Save New Version' : 'Save '.$label }}</x-form.primary-button>
                    </div>
                </div>

                <div class="mb-4 flex flex-wrap gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
                    <div class="w-full sm:w-96">
                        <x-form.input-label for="doc-title" value="Template Title" class="mb-1" />
                        <x-form.text-input id="doc-title" name="title" type="text" class="w-full text-sm" :value="$title" maxlength="255" required placeholder="e.g. {{ $category === 'agreement' ? 'Room Tenancy Agreement' : ($isLegal || $category === 'maintenance_invoice' ? $label : 'Monthly '.$label) }}" />
                    </div>
                    @unless($isOwnerAdmin)
                        <div class="w-full sm:w-64">
                            <x-form.input-label value="Owner" class="mb-1" />
                            <x-form.input-select id="doc-owner" name="user_id" :options="$ownerOptions" valueField="id" labelField="name" :value="$ownerId" />
                        </div>
                    @endunless
                </div>
            </form>

            <div x-show="converted" x-cloak class="mb-4 flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900 sm:flex-row sm:items-center sm:justify-between">
                <p><strong>Check this document before you save.</strong> It was made in the old editor, so some layouts can look a little different here. Nothing changes until you save, and the current version is kept.</p>
                <x-form.secondary-button type="button" class="shrink-0" @click="showPreview(true)">See Current Version</x-form.secondary-button>
            </div>

            <div x-show="draft" x-cloak class="mb-4 flex flex-col gap-3 rounded-xl border border-indigo-100 bg-indigo-50 p-4 text-sm text-indigo-900 sm:flex-row sm:items-center sm:justify-between">
                <p>You have unsaved changes on this computer from <span x-text="draft?.time"></span>.</p>
                <div class="flex shrink-0 gap-2">
                    <x-form.secondary-button type="button" @click="restoreDraft()">Restore</x-form.secondary-button>
                    <x-form.secondary-button type="button" @click="discardDraft()">Discard</x-form.secondary-button>
                </div>
            </div>

            <div class="rounded-xl border border-gray-200 bg-gray-100 shadow-sm">
                {{-- mousedown.prevent keeps the cursor in the agreement while a button is clicked. --}}
                <div role="toolbar" aria-label="Formatting" class="sticky top-0 z-20 flex flex-wrap items-center gap-1 rounded-t-xl border-b border-gray-200 bg-white p-2"
                     @mousedown="if (!$event.target.closest('select, input')) $event.preventDefault()">
                    <button type="button" class="{{ $tool }}" title="Undo" aria-label="Undo" :disabled="!state.undo" @click="run('undo')">&#8630;</button>
                    <button type="button" class="{{ $tool }}" title="Redo" aria-label="Redo" :disabled="!state.redo" @click="run('redo')">&#8631;</button>
                    <span class="mx-1 h-6 w-px bg-gray-200"></span>
                    <select class="{{ $select }}" aria-label="Text style" :value="state.block" @change="setBlock($event.target.value)">
                        <option value="0">Normal text</option>
                        <option value="1">Title</option>
                        <option value="2">Heading</option>
                        <option value="3">Small heading</option>
                    </select>
                    <select class="{{ $select }}" aria-label="Text size" :value="state.size" @change="setSize($event.target.value)">
                        <option value="">Size</option>
                        @foreach([8, 9, 10, 11, 12, 14, 16, 18, 20, 24, 28] as $size)<option value="{{ $size }}">{{ $size }}</option>@endforeach
                    </select>
                    <button type="button" class="{{ $tool }} font-bold" title="Bold" aria-label="Bold" :aria-pressed="state.bold" :class="state.bold && {{ $on }}" @click="run('toggleBold')">B</button>
                    <button type="button" class="{{ $tool }} italic" title="Italic" aria-label="Italic" :aria-pressed="state.italic" :class="state.italic && {{ $on }}" @click="run('toggleItalic')">I</button>
                    <button type="button" class="{{ $tool }} underline" title="Underline" aria-label="Underline" :aria-pressed="state.underline" :class="state.underline && {{ $on }}" @click="run('toggleUnderline')">U</button>
                    <button type="button" class="{{ $tool }}" title="Capital letters" aria-label="Capital letters" :aria-pressed="state.uppercase" :class="state.uppercase && {{ $on }}" @click="run('toggleUppercase')">AA</button>
                    <label class="{{ $tool }} cursor-pointer gap-1" title="Text colour">A
                        <input type="color" aria-label="Text colour" class="h-5 w-5 cursor-pointer border-0 bg-transparent p-0" :value="state.color" @change="setColor($event.target.value)">
                    </label>
                    <span class="mx-1 h-6 w-px bg-gray-200"></span>
                    @foreach(['left' => ['Align left', 'M4 6h16M4 10h10M4 14h16M4 18h10'], 'center' => ['Centre', 'M4 6h16M7 10h10M4 14h16M7 18h10'], 'right' => ['Align right', 'M4 6h16M10 10h10M4 14h16M10 18h10'], 'justify' => ['Justify', 'M4 6h16M4 10h16M4 14h16M4 18h16']] as $align => [$tip, $path])
                        <button type="button" class="{{ $tool }}" title="{{ $tip }}" aria-label="{{ $tip }}" :aria-pressed="state.align === '{{ $align }}'" :class="state.align === '{{ $align }}' && {{ $on }}" @click="setAlign('{{ $align }}')">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}"/></svg>
                        </button>
                    @endforeach
                    <span class="mx-1 h-6 w-px bg-gray-200"></span>
                    <button type="button" class="{{ $tool }}" :aria-pressed="state.numbers" :class="state.numbers && {{ $on }}" @click="run('toggleOrderedList')">1. Numbers</button>
                    <button type="button" class="{{ $tool }}" :aria-pressed="state.bullets" :class="state.bullets && {{ $on }}" @click="run('toggleBulletList')">&bull; Bullets</button>
                    <span class="mx-1 h-6 w-px bg-gray-200"></span>
                    <button type="button" class="{{ $tool }}" @click="run('insertTable', { rows: 3, cols: 2, withHeaderRow: true })">Table</button>
                    <button type="button" class="{{ $tool }}" x-show="hasItems" @click="insertItems()">Items Table</button>
                    <button type="button" class="{{ $tool }}" @click="$refs.picture.click()">Picture</button>
                    @unless($isLegal)
                        <button type="button" class="{{ $tool }}" @click="insertDetail('user_company_logo')">Company Logo</button>
                        <button type="button" class="{{ $tool }}" @click="insertLetterhead()">Letterhead</button>
                    @endunless
                    @if(in_array($category, ['agreement', 'refund'], true))
                        <button type="button" class="{{ $tool }}" @click="insertSignatures()">Signatures</button>
                    @endif
                    <button type="button" class="{{ $tool }}" @click="run('insertPageBreak')">Page Break</button>
                    <input type="file" x-ref="picture" class="hidden" accept="image/jpeg,image/png" data-photo-compression="false" aria-label="Choose a picture"
                           @change="addPicture($event.target.files[0]); $event.target.value = ''">

                    {{-- Only the options for what the cursor is on. --}}
                    <div x-show="state.numbers || state.table || state.image" x-cloak class="flex w-full flex-wrap items-center gap-x-4 gap-y-1 border-t border-gray-100 pt-2 text-sm text-gray-600">
                        <div x-show="state.numbers" class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">List</span>
                            <select class="{{ $select }}" aria-label="Number style" :value="state.marker" @change="setMarker($event.target.value)">
                                @foreach(['decimal' => '1, 2, 3', 'section' => '1, 1.1, 1.1.1', 'lower-alpha' => 'a, b, c', 'lower-alpha-paren' => '(a), (b), (c)', 'upper-alpha' => 'A, B, C', 'lower-roman' => 'i, ii, iii', 'lower-roman-paren' => '(i), (ii), (iii)', 'upper-roman' => 'I, II, III', 'none' => 'No number'] as $id => $markerName)
                                    <option value="{{ $id }}">{{ $markerName }}</option>
                                @endforeach
                            </select>
                            <label class="flex items-center gap-2">Start at <input type="number" min="1" class="h-9 w-16 rounded-md border-gray-300 text-sm focus:border-indigo-500 focus:ring-indigo-500" :value="state.start" @change="setStart($event.target.value)"></label>
                            <button type="button" class="{{ $tool }}" @click="run('sinkListItem', 'listItem')">Move in</button>
                            <button type="button" class="{{ $tool }}" @click="run('liftListItem', 'listItem')">Move out</button>
                        </div>
                        <div x-show="state.table" class="flex flex-wrap items-center gap-1">
                            <span class="font-medium">Table</span>
                            <button type="button" class="{{ $tool }}" @click="run('addRowAfter')">+ Row</button>
                            <button type="button" class="{{ $tool }}" @click="run('addColumnAfter')">+ Column</button>
                            <button type="button" class="{{ $tool }}" @click="run('deleteRow')">Delete Row</button>
                            <button type="button" class="{{ $tool }}" @click="run('deleteColumn')">Delete Column</button>
                            <button type="button" class="{{ $tool }}" @click="run('mergeOrSplit')">Merge / Split</button>
                            <button type="button" class="{{ $tool }}" @click="run('updateAttributes', 'table', { borderless: !state.borderless })" x-text="state.borderless ? 'Show Lines' : 'Hide Lines'"></button>
                            <label class="{{ $tool }} cursor-pointer gap-1">Fill
                                <input type="color" aria-label="Cell fill colour" class="h-5 w-5 cursor-pointer border-0 bg-transparent p-0" :value="state.fill" @change="setFill($event.target.value)">
                            </label>
                            <button type="button" class="{{ $tool }}" @click="run('deleteTable')">Delete Table</button>
                        </div>
                        <div x-show="state.image" class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">Picture</span>
                            <label class="flex items-center gap-2">Size
                                <input type="range" min="40" max="640" step="10" class="w-40 accent-indigo-600" :value="state.image?.width" @input="setPictureWidth($event.target.value)">
                            </label>
                            <button type="button" class="{{ $tool }}" @click="run('deleteSelection')">Delete Picture</button>
                        </div>
                    </div>
                </div>

                <div class="grid items-start gap-6 p-4" :class="hasDetails && 'lg:grid-cols-[minmax(0,1fr)_20rem]'">
                    <div class="min-w-0 overflow-x-auto">
                        <p x-show="!ready" class="py-24 text-center text-sm text-gray-500">Opening the editor...</p>
                        <div class="document-paper" x-ref="paper" x-show="ready" x-cloak></div>
                    </div>

                    <aside x-show="hasDetails" aria-label="Details" class="order-first max-h-80 overflow-y-auto rounded-xl border border-gray-100 bg-white p-4 shadow-sm lg:sticky lg:top-28 lg:order-none lg:max-h-[calc(100vh-8rem)]">
                        <h2 class="text-sm font-bold uppercase tracking-wider text-slate-900">{{ $category === 'agreement' ? 'Lease' : $label }} Details</h2>
                        <p class="mb-3 mt-1 text-sm text-gray-500">Click one to put it where your cursor is. Anysio fills it in for each {{ $category === 'agreement' ? 'lease' : strtolower($label) }}.</p>
                        <x-form.text-input type="search" x-model="search" class="w-full text-sm" placeholder="Search, e.g. tenant" aria-label="Search details" />
                        <template x-for="group in groups" :key="group.label">
                            <div class="mt-4">
                                <h3 class="mb-1 text-xs font-semibold uppercase tracking-wider text-gray-500" x-text="group.label"></h3>
                                <template x-for="item in group.items" :key="item.name">
                                    <button type="button" @mousedown.prevent @click="insertDetail(item.name)" class="block w-full rounded-md px-2 py-1.5 text-left transition hover:bg-indigo-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600">
                                        <span class="block text-sm font-medium text-slate-800" x-text="item.label"></span>
                                        <span class="block truncate text-xs text-gray-500" x-text="item.sample"></span>
                                    </button>
                                </template>
                            </div>
                        </template>
                        <p x-show="!groups.length" class="mt-4 text-sm text-gray-500">No detail matches. Try tenant, date or company.</p>
                    </aside>
                </div>
            </div>
        </div>

        @if($showStart)
            <x-modal name="template-start" :show="true" :shake-on-backdrop="true" maxWidth="xl">
                <div class="p-6">
                    <div class="mb-4 flex items-start justify-between gap-4">
                        <div>
                            <h2 class="text-lg font-black text-slate-800">Start your {{ $isLegal ? $label : strtolower($label) }}</h2>
                            <p class="mt-1 text-sm text-gray-500">You can change everything afterwards.</p>
                        </div>
                        <button type="button" aria-label="Close" @click="$dispatch('close-modal', 'template-start')" class="rounded-full p-2 text-gray-500 hover:bg-gray-100">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    @php($choice = 'block w-full rounded-lg border border-gray-200 p-4 text-left transition hover:border-indigo-500 hover:bg-indigo-50 disabled:opacity-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-600')
                    <nav aria-label="Kind of document" class="mb-4 flex flex-wrap gap-2">
                        @foreach($categories as $kind => $name)
                            <a href="{{ route('admin.document-templates.create', ['category' => $kind]) }}" @if($kind === $category) aria-current="page" @endif
                               class="rounded-md px-3 py-1.5 text-sm font-medium {{ $kind === $category ? 'bg-indigo-100 text-indigo-700' : 'text-gray-600 hover:bg-gray-100' }}">{{ $name }}</a>
                        @endforeach
                    </nav>
                    <div class="space-y-3">
                        <button type="button" x-show="draft" x-cloak class="{{ $choice }}" @click="restoreDraft()">
                            <span class="block text-sm font-semibold text-slate-900">Continue where you stopped</span>
                            <span class="block text-sm text-gray-500">Kept on this computer from <span x-text="draft?.time"></span></span>
                        </button>
                        @if($standardLayout !== '')
                            <button type="button" :disabled="!ready" class="{{ $choice }}" @click="startWith('standard')">
                                <span class="block text-sm font-semibold text-slate-900">Standard layout</span>
                                <span class="block text-sm text-gray-500">The Anysio {{ strtolower($label) }} with its items and totals. Add your logo and change what you need.</span>
                            </button>
                        @endif
                        <button type="button" :disabled="!ready" class="{{ $choice }}" @click="startWith('blank')">
                            <span class="block text-sm font-semibold text-slate-900">Blank page</span>
                            <span class="block text-sm text-gray-500">Type it, or copy your document in Word and paste it here</span>
                        </button>
                        @if($category === 'agreement')
                            <button type="button" :disabled="!ready" class="{{ $choice }}" @click="startWith('outline')">
                                <span class="block text-sm font-semibold text-slate-900">Simple outline</span>
                                <span class="block text-sm text-gray-500">Parties, tenancy details and signatures are in place. You write the terms.</span>
                            </button>
                        @endif
                        @if($copyOptions->isNotEmpty())
                            <div class="rounded-lg border border-gray-200 p-4">
                                <span class="block text-sm font-semibold text-slate-900">Copy one of your templates</span>
                                <div class="mt-2 max-h-40 divide-y divide-gray-100 overflow-y-auto">
                                    @foreach($copyOptions as $option)
                                        <a href="{{ route('admin.document-templates.create', ['from_id' => $option->id]) }}" class="block py-2 text-sm font-medium text-indigo-600 hover:text-indigo-900">{{ $option->title }} (v{{ $option->version }})</a>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                    <div class="mt-6 flex justify-end">
                        <x-form.secondary-button type="button" @click="$dispatch('close-modal', 'template-start')">Cancel</x-form.secondary-button>
                    </div>
                </div>
            </x-modal>
        @endif

        <x-modal name="template-replace" :shake-on-backdrop="true" maxWidth="md">
            <div class="p-6">
                <h2 class="text-lg font-black text-slate-800">Replace the active {{ strtolower($label) }} template?</h2>
                <p class="mt-2 text-sm text-gray-600">This owner already has an active {{ strtolower($label) }} template. Saving this one makes the old one inactive. Documents already made keep the old one.</p>
                <div class="mt-6 flex justify-end gap-3">
                    <x-form.secondary-button type="button" @click="$dispatch('close-modal', 'template-replace')">Cancel</x-form.secondary-button>
                    <x-form.primary-button type="button" @click="confirmReplace()">Confirm & Deactivate</x-form.primary-button>
                </div>
            </div>
        </x-modal>

        <x-modal name="template-preview" :shake-on-backdrop="true" maxWidth="7xl">
            <div class="flex items-start justify-between gap-4 border-b border-gray-200 p-4">
                <div>
                    <h2 class="text-lg font-black text-slate-800" x-text="preview.original ? 'Current version' : 'Preview'"></h2>
                    <p class="text-sm text-gray-500">Filled with sample details and your own company details.</p>
                    <p x-show="preview.noLogo" class="mt-1 text-sm text-amber-700">Your company has no logo yet, so its space is empty. Add it under Company Information in your profile.</p>
                </div>
                <button type="button" aria-label="Close preview" @click="$dispatch('close-modal', 'template-preview')" class="rounded-full p-2 text-gray-500 hover:bg-gray-100">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="h-[70vh] overflow-auto bg-gray-200 p-4">
                <iframe title="Document preview" sandbox="allow-same-origin" class="mx-auto block border-0" style="width: 210mm; height: 297mm;"
                        :srcdoc="preview.html" @load="window.documentLayout.resizeDocumentPaper($el)"></iframe>
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t border-gray-200 p-4">
                <x-form.secondary-button type="button" x-show="converted" @click="showPreview(!preview.original)">
                    <span x-text="preview.original ? 'See New Version' : 'See Current Version'"></span>
                </x-form.secondary-button>
                <x-form.secondary-button type="button" @click="$dispatch('close-modal', 'template-preview')">Close</x-form.secondary-button>
            </div>
        </x-modal>
    </div>
</x-app-layout>
