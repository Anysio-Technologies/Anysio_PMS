<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Traits\Auditable;

class Invoice extends Model
{
    use HasUlids, SoftDeletes, Auditable;

    protected $table = 'invoices';

    // -------------------------------------------------------------------------
    // Constants — single source of truth, no magic strings anywhere in codebase
    // -------------------------------------------------------------------------

    const CONTEXT_TENANT       = 'tenant';
    const CONTEXT_SUBSCRIPTION = 'subscription';
    const CONTEXT_OWNER        = 'owner';

    const TYPE_RENT          = 'rent';
    const TYPE_MANUAL        = 'manual';
    const TYPE_DEPOSIT       = 'deposit';
    const TYPE_DEPOSIT_TOPUP = 'deposit_topup';
    const TYPE_ONE_TIME      = 'one_time';
    const TYPE_WATER         = 'water';
    const TYPE_SUBSCRIPTION  = 'subscription';
    const TYPE_RENEWAL       = 'renewal';
    const TYPE_OWNER_CHARGE  = 'owner_charge';
    /** Charge added from the Check Out window (TNB, water, lost key...), deducted from the deposit. */
    const TYPE_CHECKOUT      = 'checkout';

    /**
     * Groups for the "pay oldest first" payment setting. Invoices in a ticked group must be
     * paid in date order among themselves; unticked groups can be paid at any time.
     * Penalties and processing fees follow their own rules and are not listed.
     */
    const PAYMENT_ORDER_GROUPS = [
        'rent' => ['label' => 'Rent', 'types' => [self::TYPE_RENT, self::TYPE_RENEWAL, null]],
        'deposit' => ['label' => 'Deposit', 'types' => [self::TYPE_DEPOSIT, self::TYPE_DEPOSIT_TOPUP]],
        'one_time' => ['label' => 'One-time charges', 'types' => [self::TYPE_ONE_TIME]],
        'water' => ['label' => 'Water bills', 'types' => [self::TYPE_WATER]],
        'manual' => ['label' => 'Manual invoices', 'types' => [self::TYPE_MANUAL]],
        'maintenance' => ['label' => 'Maintenance', 'types' => ['maintenance']],
        'adjustment' => ['label' => 'Post-refund adjustments', 'types' => ['adjustment']],
    ];

    /** Invoice type for a lease charge's own invoice: deposit, one-time charge or rent. */
    public static function typeForLeaseCharge(LeaseCharge $charge): string
    {
        return match (true) {
            $charge->isRefundable() => self::TYPE_DEPOSIT,
            $charge->isOneTime() => self::TYPE_ONE_TIME,
            default => self::TYPE_RENT,
        };
    }

    /** The PAYMENT_ORDER_GROUPS key this invoice belongs to, or null when it is not ordered (penalty, fee, owner charge). */
    public function paymentOrderGroup(): ?string
    {
        foreach (self::PAYMENT_ORDER_GROUPS as $group => $config) {
            if (in_array($this->type, $config['types'], true)) return $group;
        }
        return null;
    }

    /** Limits a query to invoices in the given PAYMENT_ORDER_GROUPS. */
    public function scopeInPaymentOrderGroups(Builder $query, array $groups): Builder
    {
        $types = collect($groups)->flatMap(fn ($group) => self::PAYMENT_ORDER_GROUPS[$group]['types'] ?? []);
        return $query->where(function ($query) use ($types) {
            $query->whereIn('type', $types->filter()->values()->all());
            if ($types->contains(null)) $query->orWhereNull('type');
        });
    }

    const STATUS_UNPAID  = 'unpaid';
    const STATUS_PARTIAL = 'partial';
    const STATUS_PAID    = 'paid';
    const STATUS_OVERDUE = 'overdue';
    const STATUS_VOID    = 'void';

    // -------------------------------------------------------------------------
    // Fillable
    // -------------------------------------------------------------------------

    protected $fillable = [
        'parent_id',
        'context',
        'billable_type',
        'billable_id',
        'lease_id',
        'user_id',
        'billed_to',
        'invoice_no',
        'document_template_id',
        'type',
        'period',
        'due_date',
        'total_amount',
        'amount_paid',
        'amount_balance',
        'status',
        'remarks',
        'prepared_by',
        'settlement_refund_id',
        'adjustment_reason',
        'voided_at',
    ];

    // -------------------------------------------------------------------------
    // Casts — modern Attribute casting, no manual /100 scattered in views
    // -------------------------------------------------------------------------

    protected $casts = [
        'period'         => 'date',
        'due_date'       => 'date',
        'voided_at'      => 'datetime',
        'total_amount'   => 'integer',
        'amount_paid'    => 'integer',
        'amount_balance' => 'integer',
        'billed_to'      => 'array',
    ];

    // -------------------------------------------------------------------------
    // Relationships
    // -------------------------------------------------------------------------

    /**
     * Polymorphic — Tenants (lease), UserManagement (subscription), or the
     * Property / Unit / Room an owner invoice is charged against.
     */
    public function billable(): MorphTo
    {
        return $this->morphTo();
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function latestPayment()
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    /**
     * Shortcut to tenant — only valid for tenant context invoices.
     * Always eager load lease when using this to avoid N+1.
     */
    public function tenant(): \Illuminate\Database\Eloquent\Relations\HasOneThrough
    {
        return $this->hasOneThrough(
            Tenants::class,
            Lease::class,
            'id',        // leases.id
            'id',        // tenants.id
            'lease_id',  // invoices.lease_id
            'tenant_id'  // leases.tenant_id
        );
    }

    public function isOwnerInvoice(): bool
    {
        return $this->context === self::CONTEXT_OWNER;
    }

    /** The user whose wallet pays and receives excess: the lease tenant, or the billed owner. */
    public function payerUserId(): ?string
    {
        if ($this->lease_id) return $this->lease?->tenant?->user_id;
        return $this->isOwnerInvoice() ? $this->user_id : null;
    }

    // -------------------------------------------------------------------------
    // Scopes
    // -------------------------------------------------------------------------

    /**
     * Invoices for one property, unit or room: owner charges billed to the place,
     * plus tenant invoices of leases on that exact place.
     */
    public function scopeForPlace($query, Model $place)
    {
        return $query->where(fn ($q) => $q
            ->where(fn ($owner) => $owner->where('billable_type', $place->getMorphClass())->where('billable_id', $place->getKey()))
            ->orWhereHas('lease', fn ($lease) => $lease->where('leasable_type', $place->getMorphClass())
                ->where('leasable_id', $place->getKey())));
    }

    public function scopeSearch($query, ?string $search)
    {
        $search = trim($search ?? '');
        if ($search === '') return $query;

        $pattern = '%'.$search.'%';
        $status = strtolower($search);
        $knownStatus = in_array($status, [self::STATUS_UNPAID, self::STATUS_PARTIAL,
            self::STATUS_PAID, self::STATUS_OVERDUE, self::STATUS_VOID], true);
        $amount = preg_replace('/^(?:RM\s*|MYR\s*)/i', '', $search);
        $amount = str_replace(',', '', $amount);
        $cents = preg_match('/^-?\d{1,12}(?:\.\d{1,2})?$/D', $amount)
            ? (int) round((float) $amount * 100) : null;

        // Match the table's m/Y period and d/m/Y due date as well as ISO dates.
        $date = null;
        $month = null;
        if (preg_match('~^(\d{1,2})/(\d{1,2})/(\d{4})$~D', $search, $parts)
            && checkdate((int) $parts[2], (int) $parts[1], (int) $parts[3])) {
            $date = sprintf('%04d-%02d-%02d', $parts[3], $parts[2], $parts[1]);
        } elseif (preg_match('~^(\d{1,2})/(\d{4})$~D', $search, $parts)
            && checkdate((int) $parts[1], 1, (int) $parts[2])) {
            $month = sprintf('%04d-%02d', $parts[2], $parts[1]);
        }

        return $query->where(function ($q) use ($search, $pattern, $status, $knownStatus, $cents, $date, $month) {
            $q->where('invoices.invoice_no', 'like', $pattern)
                ->orWhere('invoices.remarks', 'like', $pattern)
                ->orWhere('invoices.status', $knownStatus ? '=' : 'like', $knownStatus ? $status : $pattern)
                ->orWhereHas('lease.tenant.user', fn ($user) => $user->where('name', 'like', $pattern))
                ->orWhere(function ($fallback) use ($pattern) {
                    $fallback->whereDoesntHave('lease')
                        ->whereHas('user', fn ($user) => $user->where('name', 'like', $pattern));
                })
                ->orWhereHas('lease', function ($lease) use ($search, $pattern) {
                    $lease->whereHasMorph('leasable', [Property::class, Unit::class, Room::class],
                        function ($asset, $type) use ($search, $pattern) {
                            if (strcasecmp($search, class_basename($type)) !== 0) {
                                $asset->wherePlaceName($search);
                            }
                        });
                });

            foreach (['period', 'due_date'] as $column) {
                $q->orWhere('invoices.'.$column, 'like', '%'.($date ?? $month ?? $search).'%');
            }
            if ($cents !== null) {
                foreach (['total_amount', 'amount_paid', 'amount_balance'] as $column) {
                    $q->orWhere('invoices.'.$column, $cents);
                }
            }
        });
    }

    public function scopeTenant($q)
    {
        return $q->where('context', self::CONTEXT_TENANT);
    }

    /** Existing invoice-index visibility, shared by the list and statement. */
    public function scopeVisibleTo($query, ?string $actualId, ?string $effectiveId, bool $superAdmin = false)
    {
        if ($superAdmin) return $query;
        if (!$actualId || !$effectiveId) return $query->whereRaw('1 = 0');

        return $query->where(function ($visible) use ($actualId, $effectiveId, $superAdmin) {
            $visible->whereIn('lease_id', static::statementLeases($actualId, $effectiveId, $superAdmin)->select('leases.id'))
                ->orWhere(function ($owner) use ($actualId, $effectiveId) {
                    // Owner invoices follow the same place ownership rule as lease invoices.
                    $owner->where('context', self::CONTEXT_OWNER)->whereNull('lease_id')
                        ->whereHasMorph('billable', [Room::class, Unit::class, Property::class], function ($asset, $type) use ($actualId, $effectiveId) {
                            static::whereManagedOwner($asset, $type, $actualId, $effectiveId);
                        });
                });
        });
    }

    /** Places whose owner (a room's unit owner) belongs to this management account. */
    private static function whereManagedOwner($asset, string $type, string $actualId, string $effectiveId): void
    {
        $asset->whereHas($type === Room::class ? 'unit.owner' : 'owner', function ($owner) use ($actualId, $effectiveId) {
            $owner->where(function ($q) use ($actualId, $effectiveId) {
                $q->where('created_by', $effectiveId)->orWhere('created_by', $actualId)->orWhere('owner_id', $effectiveId);
            });
        });
    }

    public static function statementLeases(?string $actualId, ?string $effectiveId, bool $superAdmin = false)
    {
        $query = Lease::query();
        if ($superAdmin) return $query;
        if (!$actualId || !$effectiveId) return $query->whereRaw('1 = 0');

        return $query->where(function ($lease) use ($actualId, $effectiveId) {
            $lease->where(function ($scope) use ($actualId, $effectiveId) {
                $scope->whereHasMorph('leasable', [Room::class, Unit::class, Property::class], function ($asset, $type) use ($actualId, $effectiveId) {
                    static::whereManagedOwner($asset, $type, $actualId, $effectiveId);
                })->orWhereHas('tenant', fn ($tenant) => $tenant->whereIn('created_by', [$actualId, $effectiveId]));
            });
        });
    }

    public static function indexPage(?string $actualId, ?string $effectiveId, bool $superAdmin, int $page = 1)
    {
        return static::with([
            'documentTemplate', 'user', 'billable', 'lease.leasable.owner', 'lease.tenant.user',
            'items.feeType', 'transactions.documentTemplate', 'transactions.approver', 'payments',
        ])->visibleTo($actualId, $effectiveId, $superAdmin)->latest()
            ->paginate(10, ['*'], 'page', $page)->onEachSide(1);
    }

    public function scopeSubscription($q)
    {
        return $q->where('context', self::CONTEXT_SUBSCRIPTION);
    }

    public function scopeUnpaid($q)
    {
        return $q->whereIn('status', [self::STATUS_UNPAID, self::STATUS_PARTIAL, self::STATUS_OVERDUE]);
    }

    public function scopeOverdue($q)
    {
        return $q->where('status', self::STATUS_OVERDUE);
    }

    public function scopePaid($q)
    {
        return $q->where('status', self::STATUS_PAID);
    }

    public function scopeForLease($q, string $leaseId)
    {
        return $q->where('lease_id', $leaseId);
    }

    public function scopeForUser($q, int|string $userId)
    {
        return $q->where('user_id', $userId);
    }

    public function scopeByPeriodAsc($q)
    {
        return $q->orderBy('period');
    }

    public function scopeByPeriodDesc($q)
    {
        return $q->orderByDesc('period');
    }

    /**
     * 關聯到發票所使用的 Document Template
     */
    public function documentTemplate()
    {
        return $this->belongsTo(DocumentTemplate::class, 'document_template_id');
    }
    
    // -------------------------------------------------------------------------
    // Computed Attributes — modern Attribute::make() style
    // -------------------------------------------------------------------------

    /**
     * Formatted total for UI display — reads cents, returns decimal string.
     * Usage: $invoice->formatted_total  →  "1,200.00"
     */
    protected function formattedTotal(): Attribute
    {
        return Attribute::make(
            get: fn () => number_format($this->total_amount / 100, 2),
        );
    }

    protected function formattedPaid(): Attribute
    {
        return Attribute::make(
            get: fn () => number_format($this->amount_paid / 100, 2),
        );
    }

    protected function formattedBalance(): Attribute
    {
        return Attribute::make(
            get: fn () => number_format($this->amount_balance / 100, 2),
        );
    }

    // -------------------------------------------------------------------------
    // Status helpers — use constants, no magic strings
    // -------------------------------------------------------------------------

    public function isVoidable(): bool
    {
        return in_array($this->status, [
            self::STATUS_UNPAID,
            self::STATUS_PARTIAL,
            self::STATUS_OVERDUE,
        ]);
    }

    public function isPaid(): bool    { return $this->status === self::STATUS_PAID; }
    public function isVoid(): bool    { return $this->status === self::STATUS_VOID; }
    public function isPartial(): bool { return $this->status === self::STATUS_PARTIAL; }

    public function isOverdue(): bool
    {
        return $this->due_date->lt(now())
            && in_array($this->status, [self::STATUS_UNPAID, self::STATUS_PARTIAL]);
    }

    // -------------------------------------------------------------------------
    // Context helpers
    // -------------------------------------------------------------------------

    public function isTenantInvoice(): bool
    {
        return $this->context === self::CONTEXT_TENANT;
    }

    public function isSubscriptionInvoice(): bool
    {
        return $this->context === self::CONTEXT_SUBSCRIPTION;
    }
}
