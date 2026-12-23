<?php

namespace App\Http\Controllers;

use App\Models\{Invoice, Lease, MeterScan, Property, Room, Unit, User, Utility, UtilityService};
use App\Services\SmartScan\{ReadingFormat, SmartScan};
use App\Services\{UtilitySetupService, UtilityReadingService, UtilityInvoiceService};
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Gate, Storage};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class UtilityController extends Controller
{
    private function canAccess(string $permission): bool
    {
        return Gate::any(['super-admin', 'utilities.tab'])
            && Gate::any(['super-admin', $permission])
            && Gate::none(['is-tenant', 'is-owner'])
            && !in_array(Auth::user()?->role, [User::ROLE_TENANT, User::ROLE_OWNER], true);
    }

    private function managementAccount(Request $request): ?User
    {
        if (Gate::allows('super-admin')) {
            $id = $request->validate(['management_user_id' => ['nullable', 'ulid']])['management_user_id'] ?? null;
            return $id ? User::whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN])->findOrFail($id) : null;
        }
        $user = get_effective_user();
        abort_unless($user && in_array($user->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN]), 403);
        return $user;
    }

    public function index(Request $request, UtilitySetupService $setup)
    {
        if (!$this->canAccess('utilities.tab')) return view('errors.403');
        $manager = $this->managementAccount($request);
        $filters = $request->validate(array_merge([
            'type' => ['nullable', Rule::in(UtilityService::TYPES)],
            'search' => ['nullable', 'string', 'max:255'],
        ], UtilityService::filterRules($request->all())));
        $utilityFilterDefaults = array_fill_keys(array_keys(UtilityService::filterRules()), '');
        $type = $filters['type'] ?? 'water';
        $managers = Gate::allows('super-admin')
            ? User::whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN])->orderBy('name')->get(['id', 'name']) : collect();
        $services = UtilityService::forManagement($manager?->id)->forActiveLocations()->where('type', $type)
            ->search($filters['search'] ?? null)
            ->applyFilters($filters)
            ->with(['parentService', 'latestRecord.invoiceItem.invoice.documentTemplate', 'latestRecord.allocations', 'location' => function (MorphTo $morphTo) {
                $morphTo->morphWith([Unit::class => ['property'], Room::class => ['unit.property']]);
            }])->orderBy('location_type')->orderBy('location_id')->paginate(10)->withQueryString();

        $locationIds = $services->pluck('location_id');
        $leases = $manager && $locationIds->isNotEmpty()
            ? Lease::with('tenant.user')->whereIn('leasable_id', $locationIds)->where('is_current', true)
                ->whereIn('status', ['New', 'Renew'])->whereNull('cancelled_at')->whereNull('checked_out_at')
                ->whereNull('agreement_ended_at')->whereDate('start_date', '<=', today())
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))->get()
            : collect();
        $tenants = [];
        foreach ($services as $service) {
            // Transfers or ambiguous location ownership require review before exposing tenants.
            $tenants[$service->id] = $service->location && $setup->managerFor($service->location)?->id === $manager?->id
                ? $leases->where('leasable_type', $service->location_type)->where('leasable_id', $service->location_id)
                    ->map(fn ($lease) => $lease->tenant)->filter(fn ($tenant) => $tenant?->user?->name)->unique('id')->values()
                : collect();
        }
        $hasAdvancedFilters = collect(array_intersect_key($filters, $utilityFilterDefaults))->contains(fn ($value) => filled($value));
        return view('adminSide.utilities.index', compact('services', 'manager', 'managers', 'type', 'tenants', 'utilityFilterDefaults', 'hasAdvancedFilters'));
    }

    public function edit(Request $request, UtilityService $utilityService, UtilitySetupService $setup)
    {
        if (!$this->canAccess('utilities.manage meters')) return view('errors.403');
        $manager = $this->managementAccount($request);
        abort_unless($manager && $utilityService->management_user_id === $manager->id, 404);
        $navigation = $request->validate([
            'return_to' => ['nullable', Rule::in(['index', 'readings'])],
            'month' => ['required_if:return_to,readings', 'nullable', 'date_format:Y-m'],
        ]);
        $parents = UtilityService::forManagement($manager->id)->where('type', $utilityService->type)
            ->where('billing_method', 'metered')->where('id', '!=', $utilityService->id)
            ->with('location')->get()->filter(fn ($parent) => $setup->isAncestor($parent, $utilityService));
        $readingRow = ($navigation['return_to'] ?? '') === 'readings'
            ? collect(app(UtilityReadingService::class)->rows($manager, $navigation['month']))->firstWhere('id', $utilityService->id) : null;
        return view('adminSide.utilities.edit', ['service' => $utilityService, 'manager' => $manager, 'parents' => $parents,
            'returnTo' => $navigation['return_to'] ?? 'index', 'returnMonth' => $navigation['month'] ?? null, 'readingRow' => $readingRow]);
    }

    public function update(Request $request, UtilityService $utilityService, UtilitySetupService $setup)
    {
        if (!$this->canAccess('utilities.manage meters')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        abort_unless($manager && $utilityService->management_user_id === $manager->id, 404);
        $navigation = $request->validate([
            'return_to' => ['nullable', Rule::in(['index', 'readings'])],
            'month' => ['required_if:return_to,readings', 'nullable', 'date_format:Y-m'],
        ]);
        $dateInput = $request->validate([
            'previous_reading_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reading_revision' => ['required_with:previous_reading_date', 'string', 'size:64'],
        ]);
        DB::transaction(function () use ($setup, $utilityService, $request, $navigation, $manager, $dateInput) {
            if (($navigation['return_to'] ?? '') === 'readings' && !empty($dateInput['previous_reading_date'])) {
                app(UtilityReadingService::class)->updatePreviousDate($manager, $utilityService, $navigation['month'], $dateInput['previous_reading_date'], $dateInput['reading_revision']);
            }
            $setup->update($utilityService, $request->all());
        });
        if (($navigation['return_to'] ?? '') === 'readings') {
            return redirect()->route('admin.utilities.readings', ['management_user_id' => $manager->id, 'month' => $navigation['month']])
                ->with('success', 'Utility service updated.');
        }
        return redirect()->route('admin.utilities.index', ['management_user_id' => $manager->id, 'type' => $utilityService->type])
            ->with('success', 'Utility service updated.');
    }

    public function history(Request $request)
    {
        if (!$this->canAccess('utilities.reading history')) return view('errors.403');
        $manager = $this->managementAccount($request);

        $visibleLeases = Invoice::statementLeases($manager?->id, $manager?->id);
        $utilities = Utility::query()
            ->where(fn ($q) => $q->whereHas('utilityService', fn ($s) => $s->forManagement($manager?->id))
                ->orWhere(fn ($legacy) => $legacy->whereNull('utility_service_id')->whereIn('lease_id', $visibleLeases->select('leases.id'))))
            ->with([
                'invoiceItem.invoice.documentTemplate', 'allocations',
                'utilityService.location',
                'lease.tenant.user',
                'lease.leasable' => function (MorphTo $morphTo) {
                    $morphTo->morphWith([
                        Property::class => ['owner'],
                        Unit::class => ['property', 'owner'],
                        Room::class => ['unit.property', 'unit.owner'],
                    ]);
                },
            ])
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(25)->withQueryString();

        return view('adminSide.utilities.history', compact('utilities', 'manager'));
    }

    public function destroy(Request $request, UtilityService $utilityService, UtilitySetupService $setup)
    {
        if (!$this->canAccess('utilities.manage meters')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        abort_unless($manager && $utilityService->management_user_id === $manager->id, 404);
        $navigation = $request->validate([
            'return_to' => ['nullable', Rule::in(['index', 'readings'])],
            'month' => ['required_if:return_to,readings', 'nullable', 'date_format:Y-m'],
            'readings' => ['nullable', 'json', 'max:1000000'],
            'reading_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $setup->delete($utilityService);
        if (($navigation['return_to'] ?? '') === 'readings') {
            return redirect()->route('admin.utilities.readings', ['management_user_id' => $manager->id, 'month' => $navigation['month']])
                ->withInput($request->only(['readings', 'reading_date']))
                ->with('success', 'Water meter setup deleted. Existing history has been preserved.');
        }
        return redirect()->route('admin.utilities.index', ['management_user_id' => $manager->id, 'type' => $utilityService->type])
            ->with('success', 'Utility service deleted. Reading and billing history has been preserved.');
    }

    public function deleteReadingMeters(Request $request, UtilitySetupService $setup)
    {
        if (!$this->canAccess('utilities.manage meters')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'selected_services' => ['required', 'json', 'max:100000'],
            'readings' => ['nullable', 'json', 'max:1000000'],
            'reading_date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $ids = json_decode($data['selected_services'], true);
        $request->validate(['selected_services' => [function ($attribute, $value, $fail) use ($ids) {
            if (!is_array($ids)) $fail('Select the meters to delete.');
        }]]);
        $count = $setup->deleteWaterMeters($manager, $ids);
        return redirect()->route('admin.utilities.readings', ['management_user_id' => $manager->id, 'month' => $data['month']])
            ->withInput($request->only(['readings', 'reading_date']))
            ->with('success', "Deleted {$count} water meter setup(s). Existing history has been preserved.");
    }

    // Temporary one-time water history import (remove with its routes and view once the import is done).
    public function waterImport(Request $request, \App\Services\WaterHistoryImportService $import, ?array $plan = null)
    {
        if (!$this->canAccess('utilities.import water history')) return view('errors.403');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $preview = $plan ? [
            'units' => collect($plan['units'])->map(fn ($item) => ['unit_no' => $item['unit']->unit_no,
                'property' => $item['unit']->property?->name, 'new_meter' => !$item['meter'],
                'readings' => collect($item['readings'])->map(fn ($r) => $r['date']->format('d/m/Y').': '.$r['previous'].' → '.$r['current'])->all()])->all(),
            'skipped' => $plan['skipped'],
        ] : null;
        return view('adminSide.utilities.water-import', ['manager' => $manager, 'preview' => $preview, 'batches' => $import->batches($manager)]);
    }

    public function previewWaterImport(Request $request, \App\Services\WaterHistoryImportService $import)
    {
        if (!$this->canAccess('utilities.import water history')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $file = $request->validate(['file' => ['required', 'file', 'max:10240', 'extensions:xlsx,csv']])['file'];
        try {
            $rows = $import->readFile($file->getRealPath(), $file->getClientOriginalExtension());
        } catch (\RuntimeException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
        // Keep the parsed rows only until the user confirms; the plan is rebuilt then against current data.
        $request->session()->put('water_import.'.$manager->id, $rows);
        return $this->waterImport($request, $import, $import->plan($manager, $rows));
    }

    public function confirmWaterImport(Request $request, \App\Services\WaterHistoryImportService $import)
    {
        if (!$this->canAccess('utilities.import water history')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $back = redirect()->route('admin.utilities.water-import', ['management_user_id' => $manager->id]);
        $rows = $request->session()->pull('water_import.'.$manager->id);
        if (!$rows) return $back->with('error', 'Upload the file again before confirming.');
        $plan = $import->plan($manager, $rows);
        if (!$plan['units']) return $back->with('error', 'Nothing to import.');
        try {
            $result = $import->import($manager, $plan);
        } catch (\RuntimeException $e) {
            return $back->with('error', 'Import failed, nothing was saved: '.$e->getMessage());
        }
        return $back->with('success', "Imported {$result['count']} reading(s). You can revert this import below.");
    }

    public function revertWaterImport(Request $request, \App\Services\WaterHistoryImportService $import)
    {
        if (!$this->canAccess('utilities.import water history')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $batch = $request->validate(['batch' => ['required', 'ulid']])['batch'];
        $back = redirect()->route('admin.utilities.water-import', ['management_user_id' => $manager->id]);
        try {
            $result = $import->revert($manager, $batch);
        } catch (\RuntimeException $e) {
            return $back->with('error', 'Revert failed, nothing was changed: '.$e->getMessage());
        }
        return $back->with('success', "Reverted: deleted {$result['readings']} reading(s) and removed {$result['meters_removed']} meter(s) created by the import.");
    }

    public function readings(Request $request, UtilityReadingService $readingService)
    {
        if (!$this->canAccess('utilities.enter readings')) return view('errors.403');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $filters = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'preview_invoices' => ['nullable', 'boolean'],
            'building' => ['nullable', 'ulid']]);
        $month = $filters['month'] ?? now(config('app.timezone'))->format('Y-m');
        $readingRows = $this->readingRows($readingService, $manager, $month);
        $readingHierarchy = $readingService->hierarchy($manager, $readingRows);
        $readingDate = today(config('app.timezone'))->toDateString();
        $tariffPlan = $readingService->pricingPlan($manager);
        $tariffUpdates = $readingService->tariffUpdates($manager, $readingRows);
        $invoicePreview = null; $invoicePreviewToken = null;
        if ($request->boolean('preview_invoices')) {
            if (!Gate::any(['super-admin', 'utilities.generate invoices'])) return view('errors.403');
            $invoicePreview = app(UtilityInvoiceService::class)->preview($manager, $month);
            if ($invoicePreview['entries'] || $invoicePreview['charges']) {
                $invoicePreviewToken = (string) Str::ulid();
                $plans = $request->session()->get('utility_invoice_previews', []);
                $plans[$invoicePreviewToken] = ['manager' => $manager->id, 'month' => $month,
                    'digest' => $invoicePreview['digest'], 'expires' => now()->addMinutes(30)->timestamp];
                $request->session()->put('utility_invoice_previews', array_slice($plans, -5, null, true));
            }
        }
        $smartScan = ['enabled' => SmartScan::enabledFor($manager), 'available' => app(SmartScan::class)->available()];
        if ($smartScan['enabled']) $smartScan['format'] = ReadingFormat::for($manager);
        if ($smartScan['enabled']) $readingRows = $this->withPendingScans($readingRows, $manager, $month);
        return view('adminSide.utilities.readings', compact('manager', 'month', 'readingRows', 'readingHierarchy', 'readingDate', 'tariffPlan', 'tariffUpdates', 'invoicePreview', 'invoicePreviewToken', 'smartScan'));
    }

    public function generateReadingInvoices(Request $request, UtilityInvoiceService $invoices)
    {
        if (!$this->canAccess('utilities.generate invoices')) return redirect()->back()->with('error', 'You have no permission.');
        if (!Gate::any(['super-admin', 'utilities.generate invoices'])) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $data = $request->validate(['preview_token' => ['required', 'ulid']]);
        $plan = $request->session()->get('utility_invoice_previews.'.$data['preview_token']);
        if (!$plan || $plan['manager'] !== $manager->id || $plan['expires'] < now()->timestamp) {
            throw ValidationException::withMessages(['invoices' => 'The invoice preview expired or is unavailable. Open a fresh preview.']);
        }
        // Hundreds of invoices are saved in one go; the normal page time limit can be too short.
        @set_time_limit(300);
        $walletSummary = null;
        try {
            $count = $invoices->generate($manager, $plan['month'], $plan['digest'], $walletSummary);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['invoices' => 'Invoice numbering changed during generation. No invoices were saved. Open a fresh preview and try again.']);
        }
        $request->session()->forget('utility_invoice_previews.'.$data['preview_token']);
        $response = redirect()->route('admin.utilities.readings', ['management_user_id' => $manager->id, 'month' => $plan['month']])
            ->with('success', "Generated {$count} invoice(s). Invoiced readings are marked in Utilities and Reading History.");
        if ($walletSummary) $response->with('wallet_auto_payment_summary', $walletSummary);
        return $response;
    }

    public function saveReadings(Request $request, UtilityReadingService $readingService)
    {
        if (!$this->canAccess('utilities.enter readings')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $context = $request->validate(['building' => ['nullable', 'ulid']]);
        $result = $readingService->save($manager, $request->all(), keepFirst: true);
        if ($request->expectsJson()) {
            // Smart Scan Walk Round saves each meter as soon as it is read, and gets the saved rows back so the page
            // stays in step with the server (new revisions, saved photo) without reloading.
            $ids = collect(json_decode((string) $request->input('readings'), true))->pluck('id')->all();
            return response()->json(['count' => $result['count'], 'leftOut' => $result['leftOut'], 'rows' => array_values(array_filter(
                $this->readingRows($readingService, $manager, $request->input('month')), fn ($row) => in_array($row['id'], $ids, true)))]);
        }
        $leftOut = collect($result['leftOut']); $notSaved = $leftOut->where('same', false)->values(); $already = $leftOut->where('same', true)->count();
        // A meter whose details changed before anything was saved for it stays in the draft, to be checked and saved again.
        $stillDraft = $leftOut->where('reason', 'changed')->pluck('id')->all();
        $message = implode(' ', array_filter([
            $result['count'] ? "Saved {$result['count']} water reading(s). No invoices were generated." : null,
            $already ? "{$already} water reading(s) were already saved." : null,
            $notSaved->isNotEmpty() ? "{$notSaved->count()} not saved: see the list on this page." : null,
        ]));
        return redirect()->route('admin.utilities.readings', ['management_user_id' => $manager->id, 'month' => $request->input('month'),
            'building' => $context['building'] ?? null])
            ->with('utility_reading_notices', $notSaved->all())
            ->with('utility_reading_draft_saved', ['scope' => Auth::id().':'.$manager->id.':'.$request->input('month'),
                'readingDate' => $request->input('reading_date'), 'leftOut' => $leftOut->pluck('id')->all(),
                'rows' => array_values(array_filter(json_decode($request->input('readings'), true), fn ($entry) => !in_array($entry['id'], $stillDraft, true)))])
            ->with($result['count'] || $notSaved->isEmpty() ? 'success' : 'error', $message);
    }

    /** Saved readings keep the tariff they were saved with; this recalculates the month's open ones with the current tariff. */
    public function recalculateReadings(Request $request, UtilityReadingService $readingService)
    {
        if (!$this->canAccess('utilities.enter readings')) return redirect()->back()->with('error', 'You have no permission.');
        $manager = $this->managementAccount($request);
        if (!$manager) return redirect()->route('admin.utilities.index')->with('error', 'Select a management account first.');
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'building' => ['nullable', 'ulid'], 'preview_invoices' => ['nullable', 'boolean']]);
        $count = $readingService->applyCurrentTariff($manager, $data['month']);
        $preview = $request->boolean('preview_invoices') && Gate::any(['super-admin', 'utilities.generate invoices']);
        return redirect()->route('admin.utilities.readings', ['management_user_id' => $manager->id, 'month' => $data['month'], 'building' => $data['building'] ?? null]
            + ($preview ? ['preview_invoices' => 1] : []))
            ->with('success', $count ? "Recalculated {$count} water reading(s) with the current tariff." : 'All open readings already use the current tariff.');
    }

    private function readingRows(UtilityReadingService $readingService, User $manager, string $month): array
    {
        $rows = $readingService->rows($manager, $month);
        foreach ($rows as &$row) {
            $row['editUrl'] = route('admin.utilities.edit', ['utilityService' => $row['id'], 'management_user_id' => $manager->id, 'return_to' => 'readings', 'month' => $month]);
            $row['deleteUrl'] = route('admin.utilities.destroy', $row['id']);
        }
        unset($row);
        return $rows;
    }

    /**
     * A meter photo that was read but whose reading is not saved yet (for example one marked to check during a Walk
     * Round), so it is never lost when the phone or page closes: shown again in the meter's row until it is saved.
     * Photos taken from the start of the month to 10 days after it count, since readings are often taken just after.
     */
    private function withPendingScans(array $rows, User $manager, string $month): array
    {
        $open = collect($rows)->filter(fn ($row) => !$row['locked'] && $row['current'] === '')->pluck('id');
        if ($open->isEmpty()) return $rows;
        $from = \Carbon\Carbon::parse($month.'-01', config('app.timezone'));
        $scans = MeterScan::where('management_user_id', $manager->id)->whereNull('utility_id')->whereIn('utility_service_id', $open)
            ->where('created_at', '>=', $from)->where('created_at', '<', $from->copy()->addMonthNoOverflow()->addDays(10))
            ->orderByDesc('created_at')->get()->unique('utility_service_id')->keyBy('utility_service_id');
        if ($scans->isEmpty()) return $rows;
        $smartScan = app(SmartScan::class);
        $meters = $smartScan->meters($manager);
        $services = UtilityService::whereIn('id', $scans->keys())->get()->keyBy('id');
        $format = ReadingFormat::for($manager);
        foreach ($rows as &$row) {
            $scan = $scans->get($row['id']);
            if (!$scan || !$services->has($row['id'])) continue;
            $row['pendingScan'] = $this->scanJson($scan, $manager, $format) + ['wrongMeter' => $this->wrongMeter($scan, $services[$row['id']], $meters),
                'usedBefore' => $this->usedBefore($scan, $month)];
        }
        unset($row);
        return $rows;
    }

    /** Smart Scan Walk Round: saves the order a building's meters are walked in, kept for every month. */
    public function saveRoundOrder(Request $request, SmartScan $smartScan)
    {
        if (!$this->canAccess('utilities.enter readings')) return response()->json(['message' => 'You have no permission.'], 403);
        $manager = $this->managementAccount($request);
        if (!$manager) return response()->json(['message' => 'Select a management account first.'], 422);
        if (!SmartScan::enabledFor($manager)) return response()->json(['message' => 'Smart Scan is a paid add-on. Ask Anysio to turn it on for this account.'], 403);
        $ids = $request->validate(['meters' => ['required', 'array', 'min:1', 'max:2000'], 'meters.*' => ['required', 'ulid', 'distinct']])['meters'];
        $own = $smartScan->meters($manager)->pluck('id');
        if (collect($ids)->diff($own)->isNotEmpty()) {
            return response()->json(['message' => 'A meter in this list is unavailable or outside this management account. Reload the page and try again.'], 422);
        }
        DB::transaction(function () use ($ids) {
            foreach ($ids as $index => $id) UtilityService::whereKey($id)->update(['round_order' => $index + 1]);
        });
        return response()->json(['message' => 'Walking order saved.']);
    }

    /** Smart Scan: reads one water meter photo, from a meter's row (utility_service_id) or from the bulk upload. */
    public function scanMeterPhoto(Request $request, SmartScan $smartScan)
    {
        if (!$this->canAccess('utilities.enter readings')) return response()->json(['message' => 'You have no permission.'], 403);
        $manager = $this->managementAccount($request);
        if (!$manager) return response()->json(['message' => 'Select a management account first.'], 422);
        if (!SmartScan::enabledFor($manager)) return response()->json(['message' => 'Smart Scan is a paid add-on. Ask Anysio to turn it on for this account.'], 403);
        if (!$smartScan->available()) return response()->json(['message' => 'Smart Scan cannot read photos right now. Type the readings, or try again later.'], 503);
        $data = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'utility_service_id' => ['nullable', 'ulid'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $service = null;
        if (!empty($data['utility_service_id'])) {
            $service = UtilityService::whereKey($smartScan->meters($manager)->firstWhere('id', $data['utility_service_id'])?->id)->first();
            if (!$service) return response()->json(['message' => 'This meter is unavailable or outside this management account.'], 404);
        }
        // Two Claude calls can take longer than PHP's usual 30 seconds; a host that forbids raising it keeps its own limit.
        @set_time_limit(150);
        $scan = $smartScan->scan($manager, $request->file('photo')->get(), $service, Auth::user());
        if (!$scan) return response()->json(['message' => 'This photo could not be read. Take it again closer and straight, or type the reading.'], 422);
        return response()->json($this->scanJson($scan, $manager) + ['wrongMeter' => $service ? $this->wrongMeter($scan, $service, $smartScan->meters($manager)) : null,
            'usedBefore' => $this->usedBefore($scan, $data['month'] ?? null)]);
    }

    /** Remove Photo: the meter's photo of this month is let go so its reading is typed instead. The file itself is kept. */
    public function removeMeterPhoto(Request $request, UtilityReadingService $readingService)
    {
        if (!$this->canAccess('utilities.enter readings')) return response()->json(['message' => 'You have no permission.'], 403);
        $manager = $this->managementAccount($request);
        if (!$manager) return response()->json(['message' => 'Select a management account first.'], 422);
        $data = $request->validate(['utility_service_id' => ['required', 'ulid'], 'month' => ['required', 'date_format:Y-m'], 'saved' => ['required', 'boolean']]);
        $service = UtilityService::forManagement($manager->id)->where('type', 'water')->whereKey($data['utility_service_id'])->first();
        if (!$service) return response()->json(['message' => 'This meter is unavailable or outside this management account.'], 404);
        $readingService->removePhoto($manager, $service, $data['month'], (bool) $data['saved']);
        return response()->json(['message' => 'Photo removed.']);
    }

    /** The same photo file already saved with a reading of another month: an old photo sent again. */
    private function usedBefore(MeterScan $scan, ?string $month): ?array
    {
        $used = MeterScan::where('management_user_id', $scan->management_user_id)->where('photo_sha256', $scan->photo_sha256)
            ->whereNotNull('utility_id')->with('utility')->get()
            ->first(fn (MeterScan $other) => $other->utility && (!$month || substr((string) $other->utility->period, 0, 7) !== $month));
        if (!$used) return null;
        return ['month' => \Carbon\Carbon::parse($used->utility->period)->format('m/Y'),
            'location' => UtilityService::find($used->utility->utility_service_id)?->location_label];
    }

    /** A photo taken from a meter's row whose printed number is another meter's: the wrong meter was photographed. */
    private function wrongMeter(MeterScan $scan, UtilityService $service, $meters): ?array
    {
        $serial = \App\Services\SmartScan\MeterReading::serial($scan->reading['serial'] ?? '');
        if (trim((string) $service->meter_number) === '') {
            // No number to compare with yet, but the photo shows a number that already belongs to another meter.
            $otherId = \App\Services\SmartScan\MeterMatcher::exact($serial, $meters->where('id', '!=', $service->id));
            if (!$otherId) return null;
        } elseif (strlen(\App\Services\SmartScan\MeterReading::plainSerial($serial)) < 4
            || \App\Services\SmartScan\MeterMatcher::match($serial, collect([$service])) !== null) {
            return null;
        } else {
            $otherId = \App\Services\SmartScan\MeterMatcher::match($serial, $meters);
        }
        $other = $otherId ? UtilityService::find($otherId) : null;
        return ['serial' => $serial, 'expected' => $service->meter_number,
            'otherId' => $other?->id, 'otherNumber' => $other?->meter_number, 'otherLocation' => $other?->location_label];
    }

    public function meterScanPhoto(Request $request, MeterScan $meterScan, string $kind)
    {
        if (!$this->canAccess('utilities.enter readings')) abort(403);
        $manager = $this->managementAccount($request);
        abort_unless($manager && $meterScan->management_user_id === $manager->id, 404);
        $path = $kind === 'cut' ? $meterScan->cut_path : $meterScan->photo_path;
        abort_unless($path, 404);
        return app(\App\Services\FileService::class)->getImageResponse($path);
    }

    /** A read photo for the page. Its value is in the account's Meter Reading Format; black and red are the digits as read. */
    private function scanJson(MeterScan $scan, User $manager, ?array $format = null): array
    {
        $url = fn (string $kind) => route('admin.utilities.readings.scans.photo', ['meterScan' => $scan, 'kind' => $kind, 'management_user_id' => $manager->id]);
        return ['id' => $scan->id, 'serviceId' => $scan->utility_service_id] + array_intersect_key($scan->reading, array_flip(['black', 'red', 'serial', 'unclear']))
            + ['value' => ReadingFormat::ofScan($scan->reading, $format ?? ReadingFormat::for($manager)), 'photoUrl' => $url('photo'), 'cutUrl' => $url('cut')];
    }
}
