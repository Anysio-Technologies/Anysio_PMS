<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Traits\Auditable;
use App\Enums\RefundStatus;
use Illuminate\Http\Request;

class Lease extends Model
{
    use HasUlids, Auditable;

    protected $table = 'leases';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'leasable_type',
        'leasable_id',
        'parent_lease_id',
        'document_id',
        'refund_document_id',
        'is_current',
        'tenant_id',
        'start_date',
        'end_date',
        'checked_out_at',
        'agreement_ended_at',
        'term_type',
        'premises_use',
        'rent_price',
        'deposit_mode',
        'security_deposit',
        'utilities_deposit',
        'status',
        'is_pending_renewal',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
        'stamping_status',
        'stamping_cert_path',
        'stamping_reference_no',
        'stamped_at',
    ];

    protected $casts = [
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'checked_out_at' => 'date:Y-m-d',
        'agreement_ended_at' => 'date:Y-m-d',
        'stamped_at' => 'date:Y-m-d',
        'monthly_rent' => 'integer',
        'security_deposit' => 'integer',
        'utilities_depost' => 'integer',
        'is_pending_renewal' => 'boolean',
        'is_current' => 'boolean',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Tenants::class, 'leasable_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenants::class, 'tenant_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function refunds()
    {
        return $this->hasMany(Refund::class, 'lease_id');
    }

    /** Refunds that still count. A cancelled one belongs to a check-out that was undone. */
    public function openRefunds(): HasMany
    {
        return $this->refunds()->where('refunds.status', '!=', RefundStatus::CANCELLED->value);
    }

    public function latestRefund(): HasOne
    {
        return $this->hasOne(Refund::class)->ofMany(['created_at' => 'max'],
            fn ($query) => $query->where('refunds.status', '!=', RefundStatus::CANCELLED->value));
    }

    protected function ownerUserId(): Attribute
    {
        return Attribute::make(
            get: function () {
                // 1. 获取关联的 leasable 模型 (Property/Unit/Room)
                $model = $this->leasable;
                if (!$model) return null;

                // 2. 根据类型往上找 owner_id
                return match (get_class($model)) {
                    \App\Models\Property::class => $model->owner_id,
                    \App\Models\Unit::class     => $model->property->owner_id ?? null,
                    \App\Models\Room::class     => $model->unit->property->owner_id ?? null,
                    default                     => null,
                };
            },
        );
    }

    public function utilities(): HasMany
    {
        return $this->hasMany(Utility::class);
    }

    public function unit(): BelongsTo
    {
        // 假设 Lease 表里有 unit_id 字段
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(Maintenance::class);
    }
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function documentTemplate(): BelongsTo
    {
        // 参数 1: 关联的模型类名
        // 参数 2: 你 Lease 表里的外键名 (agreement_id)
        return $this->belongsTo(DocumentTemplate::class, 'document_id');
    }

    public function refundDocumentTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'refund_document_id');
    }

    public function leasable()
    {
        return $this->morphTo();
    }

    public function user_management() {
        return $this->hasOne(UserManagement::class, 'user_id');
    }

    /** Statuses that can no longer be cancelled. New, Renew and End leases can be cancelled. */
    /** Statuses the lease table shows as CHECK OUT. */
    public const CHECKED_OUT_STATUSES = ['Check Out', 'refunded'];

    public const NON_CANCELLABLE_STATUSES = ['cancelled', 'check out'];

    /** Checked out and the deposit refund is paid: nothing on the lease can change any more. */
    public function isComplete(): bool
    {
        $status = $this->latestRefund?->status;
        $status = $status instanceof \BackedEnum ? $status->value : $status;

        return in_array(strtolower(trim((string) $this->status)), ['check out', 'refunded'], true)
            && strtolower((string) $status) === 'paid';
    }

    public function canBeCancelled(): bool
    {
        return !in_array(strtolower(trim((string) $this->status)), self::NON_CANCELLABLE_STATUSES, true);
    }

    /** Check Out can be undone until its refund moves past Draft. */
    public function canUndoCheckout(): bool
    {
        return strtolower(trim((string) $this->status)) === 'check out'
            && in_array($this->latestRefund?->status, [null, RefundStatus::DRAFT], true);
    }

    public function parentLease()
    {
        return $this->belongsTo(Lease::class, 'parent_lease_id')
                    ->with(['charges.feeType', 'parentLease']); 
    }

    /** Property name / unit no / room no, with the road (Jalan) number when the account turns it on. */
    protected function leasableName(): Attribute
    {
        return Attribute::make(
            get: fn () => app(\App\Services\LeasableDisplayService::class)->label($this->leasable),
        );
    }

    /**
     * 获取更易读的类型名称
     */
    protected function leasableTypeLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => match ($this->leasable_type) {
                \App\Models\Property::class => 'Property',
                \App\Models\Unit::class     => 'Unit',
                \App\Models\Room::class     => 'Room',
                default                     => 'N/A',
            },
        );
    }

    protected function rentPrice(): Attribute
    {
        return Attribute::make(
            // 读取时：分 -> 元
            get: fn ($value) => $value / 100,
            // 写入时：元 -> 分 (关键修复)
            // 增加这个之后，无论是 500 还是 500.00，都会被存为 50000
            set: fn ($value) => (int) (round($value * 100)),
        );
    }

    // 同样的，押金也需要加上 set
    protected function securityDeposit(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) (round($value * 100)),
        );
    }

    protected function utilitiesDeposit(): Attribute
    {
        return Attribute::make(
            get: fn ($value) => $value / 100,
            set: fn ($value) => (int) (round($value * 100)),
        );
    }

    protected function startDateFormatted(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->start_date ? $this->start_date->format('d/m/Y') : '-',
        );
    }

    /**
     * 获取格式化的结束日期：d/m/Y
     */
    protected function endDateFormatted(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->end_date ? $this->end_date->format('d/m/Y') : '-',
        );
    }

    /**
     * 获取格式化的退房日期
     */
    protected function checkedOutAtFormatted(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->checked_out_at ? $this->checked_out_at->format('d/m/Y') : '-',
        );
    }

    protected function agreementEndedAtFormatted(): Attribute // 确保拼写是 Formatted
    {
        return Attribute::make(
            get: fn () => $this->agreement_ended_at ? $this->agreement_ended_at->format('d/m/Y') : '-',
        );
    }

    protected function stampedAtFormatted(): Attribute // 确保拼写是 Formatted
    {
        return Attribute::make(
            get: fn () => $this->stamped_at ? $this->stamped_at->format('d/m/Y') : '-',
        );
    }

    // All charges
    public function charges(): HasMany
    {
        return $this->hasMany(LeaseCharge::class)->orderBy('sort_order');
    }

    public function chargeChanges(): HasMany
    {
        return $this->hasMany(LeaseChargeChange::class)->latest();
    }

    // Scoped shortcuts
    public function recurringCharges(): HasMany
    {
        return $this->hasMany(LeaseCharge::class)
                    ->where('charge_type', LeaseCharge::TYPE_RECURRING)
                    ->where('is_active', true)
                    ->orderBy('sort_order');
    }

    public function refundableCharges(): HasMany
    {
        return $this->hasMany(LeaseCharge::class)
                    ->where('charge_type', LeaseCharge::TYPE_REFUNDABLE)
                    ->where('is_active', true)
                    ->orderBy('sort_order');
    }

    public function oneTimeCharges(): HasMany
    {
        return $this->hasMany(LeaseCharge::class)
                    ->where('charge_type', LeaseCharge::TYPE_ONE_TIME)
                    ->where('is_active', true)
                    ->orderBy('sort_order');
    }

    // Financial summaries
    public function getTotalMonthlyAmountAttribute(): int
    {
        return $this->recurringCharges()->sum('amount');
    }

    public function getTotalDepositAmountAttribute(): int
    {
        return $this->refundableCharges()->sum('amount');
    }

    //Search
    public function scopeSearch($query, ?string $search)
    {
        if (!$search) {
            return $query;
        }

        $searchLower = strtolower(trim($search));

        $numericSearch = preg_replace('/[^\d.]/', '', $search);
        $searchAmountCents = is_numeric($numericSearch) ? (float) $numericSearch * 100 : null;

        return $query->where(function ($q) use ($search, $searchLower, $searchAmountCents) {
            // 1. Status search
            $q->where('leases.status', 'like', '%' . $search . '%')

                ->orWhere(function ($pendingQuery) use ($searchLower) {
                    if (str_contains($searchLower, 'pending') || str_contains($searchLower, 'renewal')) {
                        $pendingQuery->where('leases.is_pending_renewal', true);
                    }
                })
                
                // 2. Leasable type keyword matches ('room', 'unit', 'property')
                ->orWhere(function ($typeQuery) use ($searchLower) {
                    if ($searchLower === 'room' || str_contains('room', $searchLower)) {
                        $typeQuery->orWhere('leasable_type', Room::class);
                    }
                    if ($searchLower === 'unit' || str_contains('unit', $searchLower)) {
                        $typeQuery->orWhere('leasable_type', Unit::class);
                    }
                    if ($searchLower === 'property' || str_contains('property', $searchLower)) {
                        $typeQuery->orWhere('leasable_type', Property::class);
                    }
                })

                // 3. Date Range Search (e.g., "01/11/2026 to 31/12/2026")
                ->orWhere(function ($dateQuery) use ($search) {
                    if (str_contains(strtolower($search), ' to ')) {
                        [$rawStart, $rawEnd] = explode(' to ', strtolower($search));
                        $startDate = $this->parseUserDate(trim($rawStart));
                        $endDate = $this->parseUserDate(trim($rawEnd));

                        if ($startDate && $endDate) {
                            // Exactly matches leases whose start and end dates fall within this window
                            $dateQuery->where('leases.start_date', '>=', $startDate)
                                    ->where('leases.end_date', '<=', $endDate);
                        }
                    } else {
                        // Single date search
                        $formattedDate = $this->parseUserDate(trim($search));
                        if ($formattedDate) {
                            $dateQuery->whereDate('leases.start_date', $formattedDate)
                                    ->orWhereDate('leases.end_date', $formattedDate);
                        }
                    }
                })

                // 4. Polymorphic assets & owner search
                ->orWhereHasMorph('leasable', [Room::class, Unit::class, Property::class], function ($mq, $type) use ($search) {
                    $mq->where(fn ($query) => $query->wherePlaceName($search))
                    ->orWhere(function ($query) use ($search, $type) {
                        if ($type === Room::class) {
                            $query->whereHas('unit.owner', function ($oq) use ($search) {
                                $oq->where('name', 'like', '%' . $search . '%');
                            });
                        } else {
                            $query->whereHas('owner', function ($oq) use ($search) {
                                $oq->where('name', 'like', '%' . $search . '%');
                            });
                        }
                    });
                })

                // 5. Tenant user name search
                ->orWhereHas('tenant.user', function ($tq) use ($search) {
                    $tq->where('name', 'like', '%' . $search . '%');
                })

                ->orWhereHas('charges', function ($cq) use ($search) {
                    $cq->where('description', 'like', '%' . $search . '%');
                })

                ->orWhereHas('charges', function ($cq) use ($searchAmountCents) {
                    if ($searchAmountCents !== null) {
                        $cq->where('amount', 'like', '%' . $searchAmountCents . '%');
                    }
                })

                ->when($searchAmountCents !== null, function ($totalQuery) use ($searchAmountCents) {
                    $totalQuery->orWhereRaw(
                        '(select COALESCE(sum(amount), 0) from lease_charges where lease_charges.lease_id = leases.id and lease_charges.deleted_at is null) = ?',
                        [$searchAmountCents]
                    );
                });
        });
    }

    /**
     * Helper to convert user-inputted dates (DD/MM/YYYY or similar) to YYYY-MM-DD
     */
    private function parseUserDate(string $dateStr): ?string
    {
        // Try matching common DD/MM/YYYY or DD-MM-YYYY formats
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $dateStr, $matches)) {
            $day = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
            $month = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
            $year = $matches[3];
            return "{$year}-{$month}-{$day}";
        }

        // Fallback attempt via standard strtotime if user types something standard
        $timestamp = strtotime($dateStr);
        return $timestamp ? date('YYYY-MM-DD', $timestamp) : null;
    }

    /** Leases still binding the tenant: running, ended without checkout, or checked out with the refund not yet paid. */
    public function scopeUnsettled($query)
    {
        return $query->whereNull('cancelled_at')->where(fn ($q) => $q
            ->whereIn('status', ['New', 'Renew', 'End'])
            ->orWhere(fn ($checkout) => $checkout->where('status', 'Check Out')
                ->whereDoesntHave('refunds', fn ($refund) => $refund->where('status', RefundStatus::PAID->value))));
    }

    public function scopeEndingInMonth($query, $month, ?int $year = null)
    {
        return $query->when($year, fn ($query) => $query->whereYear('end_date', $year))
            ->when($month, fn ($query) => $query->whereMonth('end_date', $month));
    }

    public function scopeApplyFilters($query, Request $request)
    {
        if ($request->filled('leaseable_name')) {
            $typeSearch = $request->input('leaseable_name');
            
            if ($typeSearch === 'R') {
                $query->where('leasable_type', Room::class);
            } elseif ($typeSearch === 'U') {
                $query->where('leasable_type', Unit::class);
            } elseif ($typeSearch === 'P') {
                $query->where('leasable_type', Property::class);
            }
        }

        // 1. Property / Unit / Room Filter
        if ($request->filled('leaseable')) {
            $leaseableSearch = $request->input('leaseable');
            $query->whereHasMorph('leasable', [Room::class, Unit::class, Property::class], fn ($mq) => $mq->wherePlaceName($leaseableSearch));
        }

        // Road (Jalan) number filter: exact road, e.g. 10 or 2/24.
        if ($request->filled('road_no')) {
            $road = trim((string) $request->input('road_no'), " ()\t");
            $query->whereHasMorph('leasable', [Room::class, Unit::class, Property::class], fn ($mq) => $mq->onRoad($road));
        }

        // 2. Owner Filter
        if ($request->filled('owner')) {
            $ownerSearch = $request->input('owner');
            $query->whereHasMorph('leasable', [Room::class, Unit::class, Property::class], function ($mq, $type) use ($ownerSearch) {
                if ($type === Room::class) {
                    $mq->whereHas('unit.owner', function ($oq) use ($ownerSearch) {
                        $oq->where('name', 'like', '%' . $ownerSearch . '%');
                    });
                } else {
                    $mq->whereHas('owner', function ($oq) use ($ownerSearch) {
                        $oq->where('name', 'like', '%' . $ownerSearch . '%');
                    });
                }
            });
        }

        // 3. Tenant Filter
        if ($request->filled('tenant')) {
            $tenantSearch = $request->input('tenant');
            $query->whereHas('tenant.user', function ($tq) use ($tenantSearch) {
                $tq->where('name', 'like', '%' . $tenantSearch . '%');
            });
        }

        // 4. Start Date Filter
        if ($request->filled('start_date')) {
            $query->where('leases.start_date', '>=', $request->input('start_date'));
        }

        // 5. End Date Filter
        if ($request->filled('end_date')) {
            $query->where('leases.end_date', '<=', $request->input('end_date'));
        }

        // 6. Status Filter: matches the status shown in the lease table (CURRENT / PENDING ACTION / END / CHECK OUT).
        if ($request->filled('status')) {
            $notPending = fn ($q) => $q->where(fn ($p) => $p->where('leases.is_pending_renewal', false)->orWhereNull('leases.is_pending_renewal'));

            match ($request->input('status')) {
                'current' => $query->whereIn('leases.status', ['New', 'Renew'])->where($notPending),
                'pending_action' => $query->whereNotIn('leases.status', self::CHECKED_OUT_STATUSES)->where('leases.is_pending_renewal', true),
                'end' => $query->where('leases.status', 'End')->where($notPending),
                'check_out' => $query->whereIn('leases.status', self::CHECKED_OUT_STATUSES),
                // Older links
                'N' => $query->where('leases.status', 'New'),
                'R' => $query->where('leases.status', 'Renew'),
                'E' => $query->where('leases.status', 'End'),
                'C' => $query->where('leases.status', 'Check Out'),
                default => null,
            };
        }

        // 6b. Refund Status Filter: the latest refund's stage; "not_started" = checked out with no refund yet.
        if ($request->filled('refund_status')) {
            $refundStatus = $request->input('refund_status');

            if ($refundStatus === 'not_started') {
                $query->where('leases.status', 'Check Out')->whereDoesntHave('openRefunds');
            } elseif ($refundStatus === RefundStatus::CANCELLED->value) {
                // Cancelled refunds are never the latest one: they belong to a check-out that was undone.
                $query->whereHas('refunds', fn ($refund) => $refund->where('refunds.status', $refundStatus));
            } elseif (RefundStatus::tryFrom($refundStatus)) {
                $query->whereHas('latestRefund', fn ($refund) => $refund->where('refunds.status', $refundStatus));
            }
        }

        // 7. Pending Renewal Toggle Filter
        if ($request->filled('pending_renewal')) {
            $typeSearch = $request->input('pending_renewal');

            if ($typeSearch === 'T') {
                $query->where('leases.is_pending_renewal', true);
            } elseif ($typeSearch === 'F') {
                $query->where('leases.is_pending_renewal', false);
            }
        }

        // 8. Charges Min Amount Filter (converted from RM to cents)
        if ($request->filled('min_amount')) {
            $minCents = (float) $request->input('min_amount') * 100;
            $query->whereRaw(
                '(select COALESCE(sum(amount), 0) from lease_charges where lease_charges.lease_id = leases.id and lease_charges.deleted_at is null) >= ?',
                [$minCents]
            );
        }

        // 9. Charges Max Amount Filter (converted from RM to cents)
        if ($request->filled('max_amount')) {
            $maxCents = (float) $request->input('max_amount') * 100;
            $query->whereRaw(
                '(select COALESCE(sum(amount), 0) from lease_charges where lease_charges.lease_id = leases.id and lease_charges.deleted_at is null) <= ?',
                [$maxCents]
            );
        }

        // 10. Stamping Status Filter
        if ($request->filled('stampingStatus')) {
            $stampingStatus = $request->input('stampingStatus');

            if ($stampingStatus === 'S') {
                $query->where('leases.stamping_status', true);
            } elseif ($stampingStatus === 'P') {
                $query->where('leases.stamping_status', false)
                    ->whereNotIn('leases.status', ['Check Out', 'End']);
            } elseif ($stampingStatus === 'N') {
                $query->whereIn('leases.status', ['Check Out', 'End']);
            }
        }

        return $query;
    }
}
