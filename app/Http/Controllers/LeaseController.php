<?php

namespace App\Http\Controllers;

use App\Models\{Lease, Room, Unit, Property, Tenants, User, FeeType, Owners};
use App\Services\{DocumentTemplateService, FileService, InvoiceService, LeaseService, SettingService};
use App\Http\Requests\Lease\{StoreLeaseRequest};
use Illuminate\Support\Facades\{Auth, Gate, Log};
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Traits\RoleBasedDataTrait;
use App\Models\DocumentTemplate;
use App\FeeTypeCategory;

class LeaseController extends Controller
{
    use RoleBasedDataTrait;
    protected InvoiceService $invoiceService;
    protected LeaseService $leaseService;
    protected SettingService $settingService;

    public function __construct(InvoiceService $invoiceService, LeaseService $leaseService, SettingService $settingService)
    {
        $this->invoiceService = $invoiceService;
        $this->leaseService = $leaseService;
        $this->settingService = $settingService;
    }

    public function index(Request $request, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.tab')) {
            return view('errors.403');
        }

        $userId = get_effective_user();
        $effectiveUserId = $userId->id;
        $status = $request->input('status');

        // 1. 预加载多态关联与租客关联
        $query = Lease::with([
            // Rooms show their unit's road number; every row shows the place's owner.
            'leasable' => fn ($morphTo) => $morphTo->morphWith([
                Room::class => ['unit.owner.owner'],
                Unit::class => ['owner.owner'],
                Property::class => ['owner'],
            ]),
            'tenant.user',
        ]);

        // 2. 权限过滤
        if (!Gate::allows('super-admin')) {
            $actualUserId = Auth::id(); 
            $effectiveUser = get_effective_user();
            $effectiveUserId = $effectiveUser?->id;

            $query->where(function ($q) use ($effectiveUserId, $actualUserId) {
                $q->whereHasMorph('leasable', [Room::class, Unit::class, Property::class], function ($mq, $type) use ($effectiveUserId, $actualUserId) {
                    if ($type === Room::class) {
                        $mq->whereHas('unit.owner', function ($oq) use ($effectiveUserId, $actualUserId) {
                            $oq->where(function ($q) use ($effectiveUserId, $actualUserId) {
                                $q->where('created_by', $effectiveUserId)
                                    ->orWhere('created_by', $actualUserId)
                                    ->orWhere('owner_id', $effectiveUserId);
                            });
                        });
                    } else {
                        $mq->whereHas('owner', function ($oq) use ($effectiveUserId, $actualUserId) {
                            $oq->where(function ($q) use ($effectiveUserId, $actualUserId) {
                                $q->where('created_by', $effectiveUserId)
                                    ->orWhere('created_by', $actualUserId)
                                    ->orWhere('owner_id', $effectiveUserId);
                            });
                        });
                    }
                })
                    ->orWhereHas('tenant', function ($tq) use ($effectiveUserId, $actualUserId) {
                        $tq->where('created_by', $effectiveUserId)
                            ->orWhere('created_by', $actualUserId);
                    });
            });
        }

        // 💡 Calculate total base active count BEFORE applying search, filters, or sorting
        $countQuery = clone $query;
        $currentActiveCount = $countQuery->where('is_current', true)
            ->whereIn('status', ['New', 'Renew', 'End'])
            ->count();

        // Cancelled leases are never the current term, so they have their own view (?cancelled=1).
        $showCancelled = $request->boolean('cancelled');
        $cancelledCount = (clone $query)->where('leases.status', 'cancelled')->count();

        // 3. 全局搜索逻辑
        $query->search($request->input('search'));

        // 4. 高级筛选代码
        $query->applyFilters($request);

        // 5. 排序逻辑
        $sortParam = $request->query('sort');
        $field = Str::beforeLast($sortParam, '_');
        $direction = Str::afterLast($sortParam, '_');

        if ($field === 't' && in_array($direction, ['asc', 'desc'])) {
            $query->leftJoin('tenants', 'leases.tenant_id', '=', 'tenants.id')
                ->leftJoin('users as tu', 'tenants.user_id', '=', 'tu.id')
                ->orderBy('tu.name', $direction)
                ->select('leases.*'); 
        } else {
            $sortMapping = [
                'd'  => 'leases.start_date',
                'r'  => 'leases.rent_price',
                'de' => 'leases.security_deposit',
                's'  => 'leases.status',
            ];

            if (array_key_exists($field, $sortMapping) && in_array($direction, ['asc', 'desc'])) {
                $query->orderBy($sortMapping[$field], $direction);
            } else {
                $query->orderBy('leases.created_at', 'desc');
            }
        }

        $user = Auth::user();

        // The normal list shows only the current term; the cancelled view shows every cancelled lease.
        if ($showCancelled) {
            $query->where('leases.status', 'cancelled');
        } else {
            $query->where('is_current', true);
        }

        $leases = $query->orderByRaw("CASE WHEN leases.status IN ('Check Out', 'cancelled') THEN 1 ELSE 0 END ASC")
            ->orderBy('leases.created_at', 'desc')
            ->paginate(10)
            ->onEachSide(1)
            ->appends($request->query());

        $statusOptions = ['New', 'Renew', 'Check Out', 'End', 'cancelled'];

        if ($request->ajax()) {
            return view('adminSide.leases._table', compact('leases', 'statusOptions'));
        }

        $leaseModalData = $leaseService->getLeaseFormPayload($userId, $request);

        $packageLimitInfo = null;
        if (!in_array($user->role, ['admin']) && $userId) {
            $management = $userId->user_management;
            if ($management && $management->package) {
                $baseLimit = (int) $management->package->base_lease;
                $extraLimit = (int) $management->extra_lease;
                $totalLimit = $baseLimit + $extraLimit;

                $packageLimitInfo = [
                    'packageName' => $management->package->name,
                    'current' => $currentActiveCount, 
                    'limit' => $totalLimit,
                    'isReached' => $currentActiveCount >= $totalLimit,
                ];
            }
        }

        return view('adminSide.leases.index', array_merge(
            $leaseModalData,
            [
                'statusOptions' => $statusOptions,
                'packageLimitInfo' => $packageLimitInfo,
                'leases' => $leases,
                'showCancelled' => $showCancelled,
                'cancelledCount' => $cancelledCount,
            ]
        ));
    }

    public function create(Request $request, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.lease controller')) {
            return view('errors.403');
        }

        $user = get_effective_user();
        $payload = $leaseService->getLeaseFormPayload($user, $request);

        return view('adminSide.leases.create', array_merge($payload, [
            'selectedRoom' => null,
            'selectedTenant' => null,
        ]));
    }

    public function store(StoreLeaseRequest $request, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.lease controller')) {
            if ($request->expectsJson()) return response()->json(['success' => false, 'message' => 'You have no permission.'], 403);
            return redirect()->back()->with('error', 'You have no permission.');
        }

        try {
            $leaseService->process(get_effective_user(), $request->validated());
        } catch (\Illuminate\Validation\ValidationException $exception) {
            if (!$request->expectsJson()) throw $exception;
            $message = implode(' ', \Illuminate\Support\Arr::flatten($exception->errors()));
            session()->flash('error', $message);
            return response()->json(['success' => false, 'message' => $message, 'errors' => $exception->errors(),
                'session_status' => ['type' => 'error', 'message' => $message]], 422);
        }

        if ($request->expectsJson()) {
            $message = $request->input('redirect_to') === 'dashboard' ? 'Lease created successfully.' : 'Lease processed successfully.';
            session()->forget('error');
            session()->flash('success', $message);
            return response()->json(['success' => true, 'message' => $message,
                'redirect' => route($request->input('redirect_to') === 'dashboard' ? 'admin.dashboard' : 'admin.leases.index')]);
        }

        if ($request->input('redirect_to') === 'dashboard') {
            return redirect()->route('admin.dashboard')->with('success', 'Lease created successfully.');
        }

        return redirect()->route('admin.leases.index')->with('success', 'Lease processed successfully.');
    }

    /**
     * An unsaved copy of the lease carrying the renewal form's dates, so the
     * agreement preview shows the new term (the lease itself is not changed).
     */
    private function renewalPreviewLease(Lease $lease, Request $request): Lease
    {
        $draft = clone $lease;
        $draft->checked_out_at = null;
        $draft->agreement_ended_at = null;

        foreach (['start_date', 'end_date'] as $key) {
            $value = trim((string) $request->input($key, ''));
            if ($value === '') {
                continue;
            }
            try {
                $draft->{$key} = \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $value);
            } catch (\Throwable) {
                // Ignore a malformed date; the preview keeps the current value.
            }
        }

        if ($request->filled('premises_use')) {
            $draft->premises_use = (string) $request->input('premises_use');
        }

        return $draft;
    }

    public function previewTemplate(
        Request $request,
        DocumentTemplateService $documentTemplateService,
        LeaseService $leaseService
    ) {
        if (Gate::denies('super-admin') && Gate::denies('leases.lease controller')) {
            return response()->json(['message' => 'You have no permission.'], 403);
        }

        $category = $request->input('category', 'agreement');
        if (!in_array($category, ['agreement', 'refund'], true)) {
            return response()->json(['message' => 'Choose an agreement or refund template.'], 422);
        }

        // Same rule as the template dropdowns: the account's own templates and,
        // for an agent, its managed owners' templates (all for the super admin).
        $template = $this->applyOwnershipFilter(
            DocumentTemplate::query()
                ->whereKey($request->input('template_id'))
                ->where('category', $category)
                ->where('status', 'active'),
            Auth::user(),
            'user_id'
        )->first();
        if (!$template) {
            return response()->json([
                'message' => 'This template could not be found or is not available to your account. Choose another template.',
            ], 404);
        }
        $requiredVariables = $documentTemplateService->extractVariableNames($template->html_template);
        $needsUserVariables = collect($requiredVariables)
            ->contains(fn (string $variable): bool => str_starts_with($variable, 'user_'));
        $needsTenantVariables = collect($requiredVariables)
            ->contains(fn (string $variable): bool => str_starts_with($variable, 'tenant_'));
        $needsOwnerVariables = collect($requiredVariables)
            ->contains(fn (string $variable): bool => str_starts_with($variable, 'owner_'));

        $effectiveUser = get_effective_user();
        $leaseId = trim((string) $request->input('lease_id', ''));
        $lease = $leaseId !== ''
            ? Lease::with(['tenant.user', 'leasable', 'charges.feeType'])->find($leaseId)
            : null;
        if ($leaseId !== '' && (!$lease || !\App\Models\Invoice::statementLeases(Auth::id(), $effectiveUser?->id, Gate::allows('super-admin'))
            ->whereKey($lease->id)->exists())) {
            return response()->json([
                'message' => 'The selected lease could not be found.',
            ], 422);
        }
        $tenantId = $request->input('tenant_id') ?: $lease?->tenant_id;
        $ownerId = $this->resolvePreviewOwnerId($request, $lease);

        // The company that manages the lease issues its documents (logo, name, bank), as on its invoices.
        // With a lease, never fall back to the viewer: a super admin would print the Anysio logo instead.
        $issuer = $lease ? app(\App\Services\LeaseManagementResolver::class)->letterheadIssuer($lease) : $effectiveUser;
        $variables = match (true) {
            !$needsUserVariables => [],
            $issuer !== null => $documentTemplateService->userVariables($issuer, 'user', $requiredVariables),
            default => array_fill_keys(array_filter($requiredVariables, fn ($v) => str_starts_with($v, 'user_')), 'N/A'),
        };
        $tenant = $needsTenantVariables
            ? ($lease?->tenant ?? Tenants::with('user')->find($tenantId))
            : null;

        if ($tenant?->user) {
            $variables += $documentTemplateService->userVariables(
                $tenant->user,
                'tenant',
                $requiredVariables
            );
            $variables['tenant_name'] = $tenant->user->name ?? 'N/A';
            $variables['tenant_ic'] = $documentTemplateService->identificationValue($tenant, $tenant->user);
            $variables['tenant_address'] = LeaseService::tenantAddress($tenant) ?? 'Not recorded';
        }

        $owner = $needsOwnerVariables && $ownerId ? User::find($ownerId) : null;
        if ($owner) {
            $variables += $documentTemplateService->userVariables(
                $owner,
                'owner',
                $requiredVariables
            );
            $variables['owner_name'] = $owner->name ?? 'N/A';
            $variables['owner_ic'] = $documentTemplateService->identificationValue($owner->owner, $owner);
            $variables['owner_address'] = filled($owner->owner?->full_address) ? $owner->owner->full_address : 'Not recorded';
        }

        $refundContext = [];

        if ($lease) {
            // Renew previews the new term: use the dates typed in the form, not the current term's.
            $agreementLease = $category === 'agreement' && $request->input('status') === 'Renew'
                ? $this->renewalPreviewLease($lease, $request)
                : $lease;

            $variables = array_merge(
                $variables,
                $leaseService->getAgreementVariables($agreementLease)
            );
        }

        $selectedAsset = $category === 'agreement' && !$lease
            ? $this->resolvePreviewAsset($request)
            : null;
        if ($selectedAsset) {
            $servicePackage = match (true) {
                $selectedAsset instanceof Property => $selectedAsset->type,
                $selectedAsset instanceof Unit => $selectedAsset->type,
                $selectedAsset instanceof Room => $selectedAsset->room_type,
                default => null,
            };
            $servicePackage = filled($servicePackage) ? $servicePackage : 'Not recorded';
            $servicePackageDescription = match (strtoupper(trim($servicePackage))) {
                'WIFI UNIT' => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER, FACILITY ALLOWANCE & HIGH SPEED WIFI',
                'WIFI ZONE' => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER, FACILITY ALLOWANCE, CCTV, FACILITY ROOM & HIGH SPEED WIF',
                'STANDARD UNIT' => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER & FACILITY ALLOWANCE',
                'PREMIUM UNIT' => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER, FACILITY ALLOWANCE, CCTV, FACILITY ROOM & HIGH SPEED WIFI',
                default => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER,FACILITY ALLOWANCE, CCTV, FACILITY ROOM &HIGH SPEED WIFI',
            };

            $variables['property_name'] = $selectedAsset->display_name ?? 'N/A';
            $variables['property_address'] = $selectedAsset->full_address
                ?? $selectedAsset->property?->full_address
                ?? $selectedAsset->unit?->property?->full_address
                ?? 'N/A';
            $variables['property_type'] = class_basename($selectedAsset);
            $variables['premises_address'] = LeaseService::premisesAddress($selectedAsset) ?: 'Not recorded';
            $variables['leasable_type'] = $servicePackage;
            $variables['leasalable_type'] = $servicePackage;
            $variables['service_package'] = $servicePackage;
            $variables['service_package_description'] = $servicePackageDescription;
        }

        foreach ($category === 'agreement' ? [
            'start_date',
            'end_date',
            'check_out_date',
            'end_agreement_date',
            'rent_price',
            'security_deposit',
            'utilities_deposit',
            'combined_deposit',
            'total_deposit',
            'management_fee',
            'premises_use',
        ] : ['check_out_date'] as $key) {
            // Refund preview describes the pending checkout, not only the date
            // already persisted on the selected lease.
            if ((!$lease && $request->filled($key))
                || ($category === 'refund' && $key === 'check_out_date' && $request->has($key))) {
                $variables[$key] = $request->input($key);
            }
        }

        if ($category === 'refund') {
            $submittedRefundContext = $request->input('refund_context');
            if (is_string($submittedRefundContext)) {
                $submittedRefundContext = json_decode($submittedRefundContext, true);
            }

            if (is_array($submittedRefundContext)) {
                $refundContext = $submittedRefundContext;
            } elseif ($lease) {
                $refund = $lease->openRefunds()
                    ->with('items.feeType')
                    ->latest('created_at')
                    ->first();

                if (!$refund) {
                    return response()->json([
                        'message' => 'No saved refund was found for this lease.',
                    ], 422);
                }

                $refundContext = [
                    'total_deposit_collected_cents' => (int) $refund->deposit_collected_cents,
                    'wallet_refund_cents' => (int) $refund->wallet_refund_cents,
                    'auto_deduction_total_cents' => (int) $refund->auto_deduction_cents,
                    'active_refund' => [
                        'id' => $refund->id,
                        'status' => $refund->status?->value ?? $refund->status,
                        'gross_amount_cents' => (int) $refund->gross_amount_cents,
                        'manual_deduction_cents' => (int) $refund->manual_deduction_cents,
                        'deduction_amount_cents' => (int) $refund->deduction_amount_cents,
                        'net_amount_cents' => (int) $refund->net_amount_cents,
                        'items' => $refund->items->map(function ($item) {
                            return [
                                'id' => $item->id,
                                'type' => $item->type?->value ?? $item->type,
                                'description' => $item->description
                                    ?: $item->feeType?->name
                                    ?: 'Refund deduction',
                                'fee_type_id' => $item->fee_type_id,
                                'qty' => (int) ($item->qty ?: 1),
                                'unit_amount_cents' => (int) $item->unit_amount_cents,
                                'amount_cents' => (int) $item->amount_cents,
                            ];
                        })->values()->all(),
                    ],
                ];
            } else {
                $refundContext = [];
            }

            $totalDeposit = (int) data_get($refundContext, 'total_deposit_collected_cents', 0);
            $walletRefund = (int) data_get($refundContext, 'wallet_refund_cents', 0);
            $autoDeduction = (int) data_get($refundContext, 'auto_deduction_total_cents', 0);
            $unpaidInvoiceItems = is_array($submittedRefundContext)
                ? collect(data_get($refundContext, 'unpaid_invoices', []))
                ->map(fn ($invoice) => [
                    'description' => $invoice['description'] ?? 'Unpaid Invoice',
                    'invoice_no' => $invoice['invoice_no'] ?? null,
                    'type' => 'utility',
                    'source' => 'Unpaid invoice',
                    'qty' => 1,
                    'amount_cents' => (int) ($invoice['balance_cents'] ?? 0),
                ])
                : collect();
            $manualItems = collect(data_get($refundContext, 'active_refund.items', []))
                ->map(fn ($item) => is_array($item) ? $item : $item->toArray())
                ->map(function (array $item) {
                    $type = $item['type'] ?? null;
                    $item['type'] = is_array($type)
                        ? ($type['value'] ?? null)
                        : (is_object($type) && property_exists($type, 'value')
                            ? $type->value
                            : $type);
                    $item['description'] = $item['description']
                        ?? data_get($item, 'fee_type.name')
                        ?? $item['fee_type_name']
                        ?? 'Refund deduction';
                    $item['qty'] = (int) ($item['qty'] ?? 1);
                    $item['amount_cents'] = (int) ($item['amount_cents'] ?? 0);

                    return $item;
                })
                ->map(fn ($item) => array_merge($item, [
                    'source' => 'Manual deduction',
                ]))
                ->values()
                ->all();
            $isSavedRefundView = !is_array($submittedRefundContext);
            $refundItems = $isSavedRefundView
                ? $manualItems
                : $unpaidInvoiceItems->concat($manualItems)->values()->all();
            $customDeduction = $isSavedRefundView
                ? (int) data_get($refundContext, 'active_refund.manual_deduction_cents', 0)
                : collect($manualItems)->sum(fn ($item) => (int) ($item['amount_cents'] ?? 0));
            $totalDeductions = $isSavedRefundView
                ? (int) data_get($refundContext, 'active_refund.deduction_amount_cents', 0)
                : $autoDeduction + $customDeduction;
            $netRefund = max(
                0,
                (int) data_get(
                    $refundContext,
                    'active_refund.net_amount_cents',
                    $totalDeposit + $walletRefund - $totalDeductions
                )
            );
            $amount = fn (int $cents) => number_format($cents / 100, 2);
            $depositReceiptNo = $lease
                ? $leaseService->getDepositReceiptNumbers($lease)
                : 'N/A';

            $variables += [
                'checkout_date' => $request->input('check_out_date', 'N/A'),
                'total_deposit_collected' => $amount($totalDeposit),
                'wallet_refund_amount' => $amount($walletRefund),
                'deposit_receipt_no' => $depositReceiptNo,
                'auto_deductions_total' => $amount($autoDeduction),
                'custom_deductions_total' => $amount($customDeduction),
                'total_deductions' => $amount($totalDeductions),
                'nett_refund_amount' => $amount($netRefund),
                'unpaid_invoices_breakdown' => $amount($autoDeduction),
                'custom_items_breakdown' => $amount($customDeduction),
            ];
        }

        $rent = 0;
        $security = 0;
        $utilities = 0;
        $totalDeposit = 0;
        $management = 0;
        $feeTypes = $category === 'agreement'
            ? FeeType::visibleToActor()->whereIn('id', collect($request->input('charges', []))
                ->pluck('fee_type_id')
                ->filter())
                ->get()
                ->keyBy('id')
            : collect();

        foreach ($category === 'agreement' ? $request->input('charges', []) : [] as $charge) {
            $amount = (float) ($charge['amount'] ?? 0);
            $feeType = $feeTypes->get($charge['fee_type_id']);
            $categoryName = strtolower($feeType?->category?->value ?? '');
            $description = strtolower((string) ($charge['description'] ?? $feeType?->name ?? ''));

            if ($categoryName === 'rent') {
                $rent += $amount;
            } elseif ($categoryName === 'deposit') {
                $totalDeposit += $amount;
                if (str_contains($description, 'security')) {
                    $security += $amount;
                }
                if (str_contains($description, 'utilities')) {
                    $utilities += $amount;
                }
            } elseif ($categoryName === 'management') {
                $management += $amount;
            }
        }

        if ($category === 'agreement' && $request->has('charges')) {
            $variables += [
                'rent_price' => number_format($rent, 2),
                'security_deposit' => number_format($security, 2),
                'utilities_deposit' => number_format($utilities, 2),
                'combined_deposit' => number_format($security + $utilities, 2),
                'total_deposit' => number_format($totalDeposit, 2),
                'management_fee' => number_format($management, 2),
            ];
        }

        $content = $documentTemplateService->replaceData($template->html_template, $variables);
        if ($category === 'refund') {
            $content = $documentTemplateService->replaceRefundTable($content, $refundItems ?? [], [
                'deposit_receipt_no' => $variables['deposit_receipt_no'] ?? 'N/A',
                'total_deposit_collected' => $variables['total_deposit_collected'] ?? '0.00',
                'wallet_refund_amount' => $variables['wallet_refund_amount'] ?? '0.00',
            ]);
        }

        return response()->json([
            'title' => $template->title,
            'content' => $content,
        ]);
    }

    public function checkoutPreview(Lease $lease, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.lease controller')) {
            return response()->json(['message' => 'You have no permission.'], 403);
        }

        $user = get_effective_user();
        $query = Lease::query()->whereKey($lease->id);
        if ($user->role !== 'admin') {
            $query = $this->applyLeaseOwnershipFilter($query, $user);
        }

        $lease = $query->firstOrFail();

        return response()->json($leaseService->getCheckoutPreviewData($lease));
    }

    private function resolvePreviewOwnerId(Request $request, ?Lease $lease = null): ?string
    {
        if ($request->filled('owner_id')) {
            return (string) $request->input('owner_id');
        }

        if ($lease?->leasable) {
            return $lease->leasable->owner_id
                ?? $lease->owner_user_id;
        }

        foreach ([
            ['property_id', Property::class],
            ['unit_id', Unit::class],
            ['room_id', Room::class],
        ] as [$field, $model]) {
            if (!$request->filled($field)) {
                continue;
            }

            $record = $model::with($model === Room::class ? 'unit' : [])->find($request->input($field));
            return $record?->owner_id
                ?? ($model === Room::class ? $record?->unit?->owner_id : null);
        }

        return null;
    }

    private function resolvePreviewAsset(Request $request): Property|Unit|Room|null
    {
        if ($request->filled('property_id')) {
            return Property::with('owner')->find($request->input('property_id'));
        }

        if ($request->filled('unit_id')) {
            return Unit::with(['owner', 'property'])->find($request->input('unit_id'));
        }

        if ($request->filled('room_id')) {
            return Room::with(['owner', 'unit.property'])->find($request->input('room_id'));
        }

        return null;
    }

    public function show(Request $request, Lease $lease, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.show')) {
            return view('errors.403');
        }
        $this->authorizeLeaseAccess($lease);

        $settings = $this->settingService->getEffectiveSettings();
        $latePenaltyConfig = $settings['late_penalty_config'] ?? null;
        // Default due date for a new manual invoice follows the lease's managing account.
        $dueDateDays = SettingService::dueDateDays($this->settingService->getEffectiveSettings(
            app(\App\Services\LeaseManagementResolver::class)->resolve($lease) ?? get_effective_user()));

        //Log::channel('testing')->info('Formatted Invoices Payload:', [
        //    'settings' => $settings,
        //    'latePenaltyConfig' => $latePenaltyConfig,
        //]);

        // If it's an AJAX request, we want to support fetching invoices 
        // for ANY lease in the history chain (passed via query parameter, fallback to current route lease)
        if ($request->ajax()) {
            $targetLease = Lease::findOrFail($request->get('lease_id', $lease->id));
            return app(InvoiceController::class)->leaseRows($request, $targetLease);
        }

        // --- Standard Page Load ---
        $lease->load([
            'tenant.user',
            'utilities',
            'documentTemplate',
            'leasable' => function ($morphTo) {
                $morphTo->morphWith([
                    Room::class => ['owner', 'assets'],
                    Unit::class => ['owner'],
                    Property::class => ['owner'],
                ]);
            }
        ]);

        // --- 开始获取历史链条 ---
        $leaseHistory = collect([$lease]);
        $current = $lease;

        while ($current->parent_lease_id) {
            $parent = Lease::with(['tenant.user', 'room'])->find($current->parent_lease_id);
            if ($parent) {
                $leaseHistory->push($parent);
                $current = $parent;
            } else {
                break;
            }
        }

        // Invoice rows and documents are requested separately when needed.
        $invoices = collect();

        $leaseHistory = $leaseHistory->reverse();
        (new \Illuminate\Database\Eloquent\Collection($leaseHistory->all()))->loadMissing(['latestRefund', 'charges.feeType']);
        $chargesById = $leaseHistory->flatMap(fn ($item) => $item->charges)->keyBy('id');
        $leasesById = $leaseHistory->keyBy('id');
        $invoicedChargeIds = \App\Models\InvoiceItem::query()
            ->whereIn('lease_charge_id', $leaseHistory->flatMap(fn ($item) => $item->charges->pluck('id')))
            ->whereHas('invoice', fn ($query) => $query->where('status', '!=', \App\Models\Invoice::STATUS_VOID))
            ->with('invoice:id,lease_id,period')
            ->get(['lease_charge_id', 'invoice_id'])
            ->filter(function ($invoiceItem) use ($chargesById, $leasesById) {
                $charge = $chargesById->get($invoiceItem->lease_charge_id);
                if ($charge->charge_type !== \App\Models\LeaseCharge::TYPE_RECURRING) return true;
                $lease = $leasesById->get($charge->lease_id);
                if (!$lease?->start_date || !$invoiceItem->invoice?->period) return false;
                return $invoiceItem->invoice->lease_id === $lease->id && in_array(
                    $invoiceItem->invoice->period->toDateString(),
                    [$lease->start_date->toDateString(), $lease->start_date->copy()->startOfMonth()->toDateString()],
                    true
                );
            })
            ->pluck('lease_charge_id')->flip();

        $canOpenTenant = Gate::any(['super-admin', 'tenant.show']);
        $canOpenOwner = Gate::any(['super-admin', 'owner.show']);
        $historyJson = $leaseHistory->keyBy('id')->map(function ($item) use ($latePenaltyConfig, $invoicedChargeIds, $canOpenTenant, $canOpenOwner) {
            $ownerProfile = ($item->leasable instanceof Room) ? $item->leasable->unit?->owner?->owner : $item->leasable?->owner?->owner;
            $chargesSum = $item->charges->sum('amount');
            $totalRentPrice = $item->rent_price + $chargesSum;

            return [
                'status' => $item->status,
                'refund_id' => $item->latestRefund?->id,
                'refund_status' => $item->latestRefund?->status?->value,
                'is_current' => (bool) $item->is_current,
                'checked_out_at' => $item->checked_out_at ? $item->checked_out_at_formatted : null,
                'agreement_ended_at' => $item->agreement_ended_at ? $item->agreement_ended_at_formatted : null,
                'start_date' => $item->start_date_formatted ?? null,
                'end_date' => $item->end_date_formatted ?? null,
                'term_type' => strtoupper($item->term_type) ?? 'N/A',
                'premises_use' => $item->premises_use,
                'total_rent_price' => number_format($totalRentPrice / 100, 2),
                'charges' => $item->charges->map(function ($charge) use ($invoicedChargeIds) {
                    return [
                        'id' => $charge->id,
                        'has_invoice' => $invoicedChargeIds->has($charge->id) || $charge->effective_from !== null || !$charge->is_active,
                        'period' => trim(($charge->effective_from ? 'From '.$charge->effective_from->format('d/m/Y') : '')
                            .($charge->effective_to ? ' to '.$charge->effective_to->format('d/m/Y') : '')),
                        'name' => $charge->feeType?->name ?? 'Charge',
                        'description' => $charge->description,
                        'amount' => number_format($charge->amount / 100, 2),
                        'next_billing_date' => $charge->next_billing_date?->format('d/m/Y') ?? '',
                    ];
                }),
                'edit_url' => route('admin.leases.edit', $item->id),
                'stamping_status' => (bool) $item->stamping_status,
                'stamping_cert_path' => $item->stamping_cert_path,
                'stamping_reference_no' => $item->stamping_reference_no,
                'stamped_at' => $item->stamped_at ? $item->stamped_at_formatted : null,
                'can_stamp' => in_array($item->status, ['New', 'Renew']),
                'upload_url' => route('admin.leases.upload-stamping', $item->id),
                'view_url' => route('admin.leases.view-cert', $item->id),
                'agreement' => [
                    'title' => $item->agreement?->title ?? 'Agreement',
                    'content' => $item->agreement?->content ?? '',
                ],
                'agreement_id' => $item->agreement_id,
                'tenant_name' => $item->tenant?->user?->name ?? 'N/A',
                'tenant_ic' => $item->tenant?->ic_number ?? 'N/A',
                'tenant_url' => $canOpenTenant && $item->tenant ? route('admin.tenants.show', $item->tenant->id) : null,

                'owner_name' => ($item->leasable instanceof Room)
                    ? ($item->leasable->unit?->owner?->name ?? 'N/A')
                    : ($item->leasable->owner?->name ?? 'N/A'),

                'owner_ic' => ($item->leasable instanceof Room)
                    ? ($item->leasable->unit?->owner?->owner?->ic_number ?? 'N/A')
                    : ($item->leasable->owner?->owner?->ic_number ?? 'N/A'),
                'owner_url' => $canOpenOwner && $ownerProfile ? route('admin.owners.show', $ownerProfile->id) : null,

                'property_address' => $item->leasable?->full_address ?? 'N/A',
                'property_type' => strtolower(class_basename($item->leasable_type)),
                'property_name' => $item->leasableName ?? 'N/A',
                'leasable_url' => match (true) {
                    $item->leasable instanceof Property => route('admin.properties.show', $item->leasable->id),
                    $item->leasable instanceof Unit => route('admin.units.show', $item->leasable->id),
                    $item->leasable instanceof Room => route('admin.rooms.show', $item->leasable->id),
                    default => null,
                },
                'rent_mode' => strtoupper($item->term_type ?? 'N/A'),
                'check_out_date' => $item->checked_out_at?->format('d/m/Y') ?? 'N/A',
                'end_agreement_date' => $item->agreement_ended_at?->format('d/m/Y') ?? 'N/A',
                'wallet_balance' => $item->tenant?->user?->wallet?->formatted_balance ?? '0.00',
                'settings' => $latePenaltyConfig,

                // 🌟 這裡加上 with(['documentTemplate']) 載入模板關聯
                // 🌟 加入 transactions.documentTemplate 關聯
                'invoices' => [],
            ];
        });

        $userId = get_effective_user();
        $feeTypes = app(\App\Services\FeeTypeService::class)->getActiveInvoiceFeeTypes();

        $leaseModalData = $leaseService->getLeaseFormPayload($userId, $request);
        $currentTerm = $leaseHistory->firstWhere('is_current', true);
        $chargeEditor = $currentTerm && !$currentTerm->isComplete() && Gate::any(['super-admin', 'leases.modify lease'])
            ? app(\App\Services\LeaseChargeService::class)->editorData($currentTerm) : null;

        return view('adminSide.leases.show', array_merge([
            'lease' => $lease,
            'leaseHistory' => $leaseHistory,
            'invoices' => $invoices,
            'historyJson' => $historyJson,
            'feeTypes' => $feeTypes,
            'settings' => $settings,
            'dueDateDays' => $dueDateDays,
            'chargeEditor' => $chargeEditor,
            'allowManualRecurringInvoice' => data_get($settings, 'due_date_config.value.recurring_type') !== 'auto',
        ], $leaseModalData));
    }

    public function edit()
    {
        abort(403);
    }

    public function update()
    {
        abort(403);
    }

    public function destroy()
    {
        abort(403);
    }

    public function getDetailsJson(Lease $lease)
    {
        return view('admin.leases.partials.details-content', [
            'lease' => $lease
        ])->render();
    }

    public function uploadStamping(Request $request, Lease $lease, FileService $fileService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.upload stamping')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        $this->authorizeLeaseAccess($lease);

        $validated = $request->validate([
            'stamping_reference_no' => 'required|string|max:100',
            'stamping_cert' => 'required|mimes:pdf|max:2048',
        ]);

        try {
            if ($lease->stamping_cert_path) {
                $fileService->delete($lease->stamping_cert_path);
            }

            $userId = Auth::id();

            $path = $fileService->upload(
                $request->file('stamping_cert'),
                $userId,
                'lease_stamping'
            );

            $lease->update([
                'stamping_status' => true,
                'stamping_cert_path' => $path,
                'stamping_reference_no' => $validated['stamping_reference_no'],
                'stamped_at' => now(),
            ]);

            return back()->with('success', 'Stamping certificate uploaded successfully!');
        } catch (\Exception $e) {
            return back()->with('error', 'Something went wrong: ' . $e->getMessage())->withInput();
        }
    }

    // Returns the Blade view wrapper with the header and iframe
    public function viewCert(Lease $lease)
    {
        $this->authorizeLeaseAccess($lease);
        if (empty($lease->stamping_cert_path)) {
            abort(404, 'No certificate path record.');
        }

        // Pass the stream route URL to the blade so the iframe can load it
        $pdfData = route('admin.leases.cert-file', $lease->id);

        return view('adminSide.leases.view-cert', compact('lease', 'pdfData'));
    }

    public function showCertFile(Lease $lease, FileService $fileService)
    {
        $this->authorizeLeaseAccess($lease);
        abort_if(empty($lease->stamping_cert_path), 404, 'No certificate path record.');

        return $fileService->getStreamResponse($lease->stamping_cert_path);
    }

    /** 403 unless the lease belongs to the signed-in account (staff use their boss's account). */
    private function authorizeLeaseAccess(Lease $lease): void
    {
        abort_unless(\App\Models\Invoice::statementLeases(Auth::id(), get_effective_user()?->id, Gate::allows('super-admin'))
            ->whereKey($lease->id)->exists(), 403);
    }

    /** Can the signed-in user void every listed invoice? (needed to cancel a lease that has unpaid invoices) */
    private function canVoidInvoices($invoices): bool
    {
        if (Gate::allows('super-admin')) {
            return true;
        }

        return Gate::allows('invoice.void')
            && ($invoices->whereNotNull('settlement_refund_id')->isEmpty() || Gate::allows('leases.create refund adjustment'));
    }

    /** View Agreement in a lease list: the agreement is loaded when it is opened, not printed into every row. */
    public function agreementContent(Lease $lease, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.view agreement')) {
            return response()->json(['message' => 'You have no permission.'], 403);
        }
        $this->authorizeLeaseAccess($lease);

        $lease->loadMissing(['charges.feeType', 'tenant.user', 'documentTemplate']);
        $template = $lease->documentTemplate;
        if (!$template || blank($template->html_template)) {
            return response()->json(['message' => 'This lease has no agreement content.'], 404);
        }

        // Tenant and owner details: never keep a copy in a browser or proxy cache.
        return response()->json([
            'title' => $template->title,
            'content' => $template->html_template,
            'replacements' => $leaseService->getAgreementVariables($lease),
            'rental_breakdown' => !$lease->stamping_status && !$lease->stamping_cert_path,
            'rental_basis' => $leaseService->getAgreementRentalBasis($lease),
        ])->header('Cache-Control', 'no-store, private');
    }

    /** Cancel Lease window: the unpaid invoices that would be voided, as JSON. */
    public function cancelPreview(Lease $lease, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.cancel lease')) {
            return response()->json(['message' => 'You have no permission.'], 403);
        }
        $this->authorizeLeaseAccess($lease);

        $invoices = $leaseService->cancelBlockingInvoices($lease);
        $money = fn ($cents) => \App\Support\Money::amount((int) $cents);

        return response()->json([
            'invoices' => $invoices->map(fn ($invoice) => [
                'invoice_no' => $invoice->invoice_no,
                'due_date' => $invoice->due_date?->format('d/m/Y'),
                'status' => ucfirst((string) $invoice->status),
                'items' => $invoice->items->map(fn ($item) => [
                    'description' => $item->description ?: 'Item',
                    'amount' => $money($item->amount),
                ])->values(),
                'total' => $money($invoice->total_amount),
                'paid' => $money($invoice->amount_paid),
                'balance' => $money($invoice->amount_balance),
                'paid_cents' => (int) $invoice->amount_paid,
            ])->values(),
            'total_balance' => $money($invoices->sum('amount_balance')),
            'total_paid' => $money($invoices->sum('amount_paid')),
            'can_void' => $this->canVoidInvoices($invoices),
        ]);
    }

    /** Undo Check Out window: the status the lease goes back to and the check-out charges it keeps, as JSON. */
    public function undoCheckoutPreview(Lease $lease, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.check out lease')) {
            return response()->json(['message' => 'You have no permission.'], 403);
        }
        $this->authorizeLeaseAccess($lease);

        try {
            $leaseService->assertCheckoutCanBeUndone($lease);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'returns_to' => $leaseService->statusBeforeCheckout($lease) === 'End' ? 'END' : 'CURRENT',
            'charges' => $leaseService->keptCheckoutCharges($lease),
        ]);
    }

    public function undoCheckout(Request $request, Lease $lease, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('leases.check out lease')) {
            return redirect()->back()->with('error', 'You have no permission.');
        }
        $this->authorizeLeaseAccess($lease);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        try {
            $leaseService->undoCheckout($lease, $validated['reason'], get_effective_user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'Check-out undone. The lease is back to its previous status.');
    }

    public function cancel(Request $request, Lease $lease, LeaseService $leaseService)
    {
        Gate::authorize('leases.cancel lease');
        $this->authorizeLeaseAccess($lease);

        $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:1000'],
            'void_unpaid_invoices' => ['nullable', 'boolean'],
        ]);

        $voidUnpaid = $request->boolean('void_unpaid_invoices');
        if ($voidUnpaid && !$this->canVoidInvoices($leaseService->cancelBlockingInvoices($lease))) {
            return redirect()->back()->with('error', 'You have no permission to void invoices.');
        }

        try {
            $leaseService->cancelLease($lease, $request->cancellation_reason, $voidUnpaid);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->back()->with('error', implode(' ', \Illuminate\Support\Arr::flatten($e->errors())));
        } catch (\Exception $e) {
            return redirect()->back()->withErrors(['cancellation_reason' => $e->getMessage()]);
        }

        return redirect()->route('admin.leases.index')->with('success', 'Lease has been successfully cancelled.');
    }
}
