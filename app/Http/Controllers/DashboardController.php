<?php

namespace App\Http\Controllers;

use App\Models\{Invoice, Owners, UserManagement, User, Lease, Property, Unit, Room, Refund, Tenants};
use App\Support\TableSort;
use Illuminate\Support\Arr;
use App\Services\{SetupCheckerService, LeaseService, InvoiceService, LeaseActivityService};
use Illuminate\Support\Facades\{Auth, File, DB, Gate, Log};
use App\Traits\RoleBasedDataTrait;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    use RoleBasedDataTrait;

    public function __construct(
        private readonly InvoiceService $invoiceService
    ) {}

    public function index(SetupCheckerService $checker, Request $request, LeaseService $leaseService)
    {
        if (Gate::denies('super-admin') && Gate::denies('dashboard.tab')) {
            return redirect()->route(app(\App\Services\LandingPageService::class)->routeFor(Auth::user()));
        }

        $filters = $request->validate([
            'maintenance_month' => ['nullable', 'regex:/^(0?[1-9]|1[0-2])$/'],
            'refund_month' => ['nullable', 'regex:/^(0?[1-9]|1[0-2])$/'],
            'maintenance_year' => ['nullable', 'integer', 'between:1,9999'],
            'refund_year' => ['nullable', 'integer', 'between:1,9999'],
            'maintenance_page' => ['nullable', 'integer', 'min:1'],
            'refund_page' => ['nullable', 'integer', 'min:1'],
            'stamping_month' => ['nullable', 'regex:/^(0?[1-9]|1[0-2])$/'],
            'stamping_year' => ['nullable', 'integer', 'between:1,9999'],
            'stamping_page' => ['nullable', 'integer', 'min:1'],
            'lease_sort' => ['nullable', 'string', 'max:40'],
            'stamping_sort' => ['nullable', 'string', 'max:40'],
            'refund_sort' => ['nullable', 'string', 'max:40'],
            'maintenance_sort' => ['nullable', 'string', 'max:40'],
            'invoice_sort' => ['nullable', 'string', 'max:40'],
            'activity_start_year' => ['nullable', 'integer', 'between:2000,2100'],
            'activity_end_year' => ['nullable', 'integer', 'between:2000,2100'],
        ]);
        $ongoingMaintenance = null;
        if (Gate::allows('dashboard.ongoing maintenance list') && Gate::allows('maintenance.tab') && Gate::allows('maintenance.view')) {
            $maintenanceService = app(\App\Services\MaintenanceService::class);
            if ($maintenanceService->ready()) {
                $maintenanceQuery = $maintenanceService->visibleOrders()->ongoing()
                    ->with(['leasable', 'lease.leasable', 'lease.tenant.user'])
                    ->filter(['created_month' => $filters['maintenance_month'] ?? null,
                        'created_year' => $request->filled('maintenance_month') ? ($filters['maintenance_year'] ?? now()->year) : null]);
                $ongoingMaintenance = TableSort::apply($maintenanceQuery, $filters['maintenance_sort'] ?? null,
                        ['title' => 'title', 'source' => 'source_type', 'status' => 'status'],
                        fn ($query) => $query->orderBy('created_at')->orderBy('id'))
                    ->paginate(5, ['*'], 'maintenance_page')
                    ->onEachSide(1)->appends($request->query())->fragment('maintenance-section');
            }
        }

        $user = get_effective_user();
        $actualUserId = Auth::id();
        $effectiveUser = get_effective_user();
        $effectiveUserId = $effectiveUser?->id;

        // 1. Base query for Leases needing attention (Pending Renewal or Ended)
        // Fixed: Removed 'property' which doesn't exist on the Lease model.
        // Now 'leasable' and 'tenant.user' will load properly.
        $pendingOrEndedLeasesQuery = Lease::with([
            'leasable', 
            'tenant.user'
        ]);

        // 2. Apply authorization/ownership filtering
        if (!Gate::allows('super-admin')) {
            $pendingOrEndedLeasesQuery->where(function ($q) use ($effectiveUserId, $actualUserId) {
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

        $leaseSorts = $this->leaseSortColumns();

        // Lease Activity chart: New / Renew / End / Check Out per month.
        // Last 12 months up to this month, or January of the start year to December of the end year.
        $leaseActivity = null;
        if (Gate::any(['super-admin', 'dashboard.lease list'])) {
            $activityService = app(LeaseActivityService::class);
            [$activityFrom, $activityTo] = $activityService->range(
                isset($filters['activity_start_year']) ? (int) $filters['activity_start_year'] : null,
                isset($filters['activity_end_year']) ? (int) $filters['activity_end_year'] : null,
            );
            $leaseActivity = $activityService->monthly(clone $pendingOrEndedLeasesQuery, $activityFrom, $activityTo) + [
                'years' => $activityService->availableYears(clone $pendingOrEndedLeasesQuery),
            ];
        }

        // Reuse the same ownership scope before applying the attention filters.
        $incompleteRefundLeasesQuery = (clone $pendingOrEndedLeasesQuery)
            ->endingInMonth($filters['refund_month'] ?? null, $request->filled('refund_month') ? (int) ($filters['refund_year'] ?? now()->year) : null)
            ->with('latestRefund')
            ->whereHas('latestRefund', fn ($query) => $query->whereIn('status', [
                \App\Enums\RefundStatus::DRAFT,
                \App\Enums\RefundStatus::PENDING,
                \App\Enums\RefundStatus::APPROVED,
                \App\Enums\RefundStatus::REJECTED,
            ]));
        $incompleteRefundLeases = TableSort::apply($incompleteRefundLeasesQuery, $filters['refund_sort'] ?? null,
                Arr::only($leaseSorts, ['tenant', 'phone', 'end_date', 'refund_status']),
                fn ($query) => $query->orderBy('leases.end_date')->orderBy('leases.id'))
            ->paginate(5, ['*'], 'refund_page')
            ->onEachSide(1)
            ->appends($request->query())
            ->fragment('refund-section');

        // Current, running leases whose agreement has not been stamped with LHDN yet, oldest start first.
        $unstampedLeases = null;
        if (Gate::any(['super-admin', 'dashboard.lease list'])) {
            $unstampedLeasesQuery = (clone $pendingOrEndedLeasesQuery)
                ->where('is_current', true)
                ->whereNull('cancelled_at')
                ->whereIn('status', ['New', 'Renew'])
                ->where(fn ($query) => $query->where('stamping_status', false)->orWhereNull('stamping_status'))
                ->when($filters['stamping_month'] ?? null, fn ($query, $month) => $query
                    ->whereYear('start_date', (int) ($filters['stamping_year'] ?? now()->year))
                    ->whereMonth('start_date', $month));
            $unstampedLeases = TableSort::apply($unstampedLeasesQuery, $filters['stamping_sort'] ?? null,
                    Arr::only($leaseSorts, ['tenant', 'phone', 'start_date']),
                    fn ($query) => $query->orderBy('leases.start_date')->orderBy('leases.id'))
                ->paginate(5, ['*'], 'stamping_page')
                ->onEachSide(1)
                ->appends($request->query())
                ->fragment('stamping-section');
        }

        // 3. Filter specifically for "Leases Needing Attention" 
        $pendingOrEndedLeasesQuery
            ->where('is_current', true)
            ->where('status', '!=', 'cancelled')
            ->where(function ($q) {
                $q->where('is_pending_renewal', true)
                ->orWhere('status', 'End');
            })
            // 👇 Make sure this is present and handles both month and year
            ->when($request->filled('lease_month'), function ($q) use ($request) {
                $year = $request->input('lease_year', date('Y'));
                $q->whereYear('end_date', $year)
                ->whereMonth('end_date', $request->input('lease_month'));
            });
        $pendingOrEndedLeases = TableSort::apply($pendingOrEndedLeasesQuery, $filters['lease_sort'] ?? null,
                Arr::only($leaseSorts, ['tenant', 'phone', 'end_date', 'status']),
                fn ($query) => $query->orderBy('leases.end_date')->orderBy('leases.id'))
            ->paginate(5, ['*'], 'lease_page')
            ->onEachSide(1)
            ->appends($request->query())
            ->fragment('lease-section');

        // 4. Property Statistics Query
        $statsQuery = DB::table('properties')
            ->leftJoin('units', 'properties.id', '=', 'units.property_id')
            ->leftJoin('rooms', 'units.id', '=', 'rooms.unit_id');

        if (!Gate::allows('super-admin')) {
            $statsQuery->where(function ($q) use ($user) {
                if ($user->role === 'ownerAdmin') {
                    $q->where('properties.owner_id', $user->id)
                      ->orWhere('units.owner_id', $user->id);
                } elseif ($user->role === 'agentAdmin') {
                    $managedOwnerIds = Owners::where('agent_id', $user->id)
                        ->select('user_id');

                    $q->where(function ($sub) use ($user, $managedOwnerIds) {
                        $sub->where('properties.owner_id', $user->id)
                            ->orWhereIn('properties.owner_id', $managedOwnerIds)
                            ->orWhere('units.owner_id', $user->id)
                            ->orWhereIn('units.owner_id', $managedOwnerIds);
                    });
                }
            });
        }

        $stats = $statsQuery
            ->selectRaw("
                COUNT(DISTINCT properties.id) AS total_properties,
                COUNT(DISTINCT CASE WHEN units.status = 'Vacant' THEN properties.id END) AS vacant_properties,
                COUNT(DISTINCT CASE WHEN units.status = 'Occupied' THEN properties.id END) AS occ_properties,
                COUNT(DISTINCT CASE WHEN units.status = 'Maintenance' THEN properties.id END) AS main_properties,
                COUNT(DISTINCT CASE WHEN units.status = 'Cleaning' THEN properties.id END) AS clean_properties,

                COUNT(DISTINCT units.id) AS total_units,
                COUNT(DISTINCT CASE WHEN units.status = 'Vacant' THEN units.id END) AS vacant_units,
                COUNT(DISTINCT CASE WHEN units.status = 'Occupied' THEN units.id END) AS occ_units,
                COUNT(DISTINCT CASE WHEN units.status = 'Maintenance' THEN units.id END) AS main_units,
                COUNT(DISTINCT CASE WHEN units.status = 'Cleaning' THEN units.id END) AS clean_units,

                COUNT(DISTINCT rooms.id) AS total_rooms,
                COUNT(DISTINCT CASE WHEN rooms.status = 'Vacant' THEN rooms.id END) AS vacant_rooms,
                COUNT(DISTINCT CASE WHEN rooms.status = 'Occupied' THEN rooms.id END) AS occ_rooms,
                COUNT(DISTINCT CASE WHEN rooms.status = 'Maintenance' THEN rooms.id END) AS main_rooms,
                COUNT(DISTINCT CASE WHEN rooms.status = 'Cleaning' THEN rooms.id END) AS clean_rooms
            ")
            ->first();

        $counts = (array) $stats;

        // 5. Overdue Invoices
        $overdueInvoicesQuery = Invoice::with([
            'documentTemplate',
            'user',
            'billable',
            'lease.tenant.user',
            'lease.leasable.owner',
            'items.feeType',
            'transactions.documentTemplate',
            'transactions.approver',
            'payments' => function ($query) {
                $query->where('status', 'pending');
            },
        ])
            ->where('status', 'unpaid')
            ->where('due_date', '<', now())
            ->whereHas('lease.tenant', function ($query) use ($user) {
                $query->where('created_by', $user->id);
            })
            // 👇 Add month and year filtering for overdue invoices
            ->when($request->filled('invoice_month'), function ($q) use ($request) {
                $year = $request->input('invoice_year', date('Y'));
                $q->whereYear('due_date', $year)
                  ->whereMonth('due_date', $request->input('invoice_month'));
            });
        $paginatedOverdueInvoices = TableSort::apply($overdueInvoicesQuery, $filters['invoice_sort'] ?? null, [
                'tenant' => User::select('users.name')
                    ->join('tenants', 'tenants.user_id', '=', 'users.id')
                    ->join('leases', 'leases.tenant_id', '=', 'tenants.id')
                    ->whereColumn('leases.id', 'invoices.lease_id')
                    ->limit(1),
                'amount' => 'invoices.total_amount',
                'due_date' => 'invoices.due_date',
            ], fn ($query) => $query->orderBy('invoices.due_date')->orderBy('invoices.id'))
            ->paginate(5, ['*'], 'invoice_page')
            ->onEachSide(1)
            ->appends($request->query())
            ->fragment('overdue-section');

        // Transform collection using InvoiceService
        $paginatedOverdueInvoices->setCollection(
            $paginatedOverdueInvoices->getCollection()->map(function ($invoice) {
                return (object) $this->invoiceService->transformInvoice($invoice);
            })
        );

        $overdueInvoices = $paginatedOverdueInvoices;

        // 6. Setup Checks & Seeders
        $checks = $checker->check(['property', 'tenant', 'template', 'owner'], 'exists');

        $seederPath = database_path('seeders');
        $seeders = collect(File::exists($seederPath) ? File::files($seederPath) : [])
            ->map(fn ($file) => $file->getFilenameWithoutExtension())
            ->reject(fn ($name) => $name === 'DatabaseSeeder')
            ->mapWithKeys(fn ($name) => [$name => $name])
            ->toArray();
        
        $leaseModalData = $leaseService->getLeaseFormPayload($user, $request, $incompleteRefundLeases->pluck('id')->all());

        return view('dashboard', array_merge([
            'overdueInvoices' => $overdueInvoices,
            'checks' => $checks,
            'counts' => $counts,
            'seeders' => $seeders,
            'pendingOrEndedLeases' => $pendingOrEndedLeases,
            'incompleteRefundLeases' => $incompleteRefundLeases,
            'unstampedLeases' => $unstampedLeases,
            'leaseActivity' => $leaseActivity,
            'ongoingMaintenance' => $ongoingMaintenance,
        ], $leaseModalData));
    }

    /**
     * Sortable columns shared by the dashboard lease lists. Each section picks the ones it shows.
     * Subqueries are used instead of joins so the ownership scope and eager loads stay untouched.
     */
    private function leaseSortColumns(): array
    {
        return [
            'tenant' => User::select('users.name')
                ->join('tenants', 'tenants.user_id', '=', 'users.id')
                ->whereColumn('tenants.id', 'leases.tenant_id')
                ->limit(1),
            'phone' => Tenants::select('tenants.phone')
                ->whereColumn('tenants.id', 'leases.tenant_id')
                ->limit(1),
            'start_date' => 'leases.start_date',
            'end_date' => 'leases.end_date',
            'status' => fn ($query, string $direction) => $query
                ->orderBy('leases.status', $direction)
                ->orderBy('leases.is_pending_renewal', $direction),
            'refund_status' => Refund::select('refunds.status')
                ->whereColumn('refunds.lease_id', 'leases.id')
                ->where('refunds.status', '!=', \App\Enums\RefundStatus::CANCELLED)
                ->latest('refunds.created_at')
                ->limit(1),
        ];
    }
}
