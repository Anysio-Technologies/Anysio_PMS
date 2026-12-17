<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\Auditable;

class Maintenance extends Model
{
    use HasUlids, Auditable, SoftDeletes;

    // 指定表名
    protected $table = 'maintenance';

    public const CUSTOMER_MANAGED = 'managed';
    public const CUSTOMER_OUTSIDER = 'outsider';
    public const CUSTOMER_TYPES = [self::CUSTOMER_MANAGED => 'Managed Property', self::CUSTOMER_OUTSIDER => 'Outsider'];
    // Who pays for the job, chosen when it is completed. Older records keep the legacy 'N/A'.
    public const PAYERS = ['owner' => 'Owner', 'tenant' => 'Tenant', 'outsider' => 'Outsider'];

    protected $fillable = [
        'id', 'maintenance_number', 'source_type', 'ticket_id', 'management_user_id', 'location_snapshot', 'location_detail',
        'fee_type_id', 'qty', 'manual_request_key', 'manual_payload_hash', 'refund_id', 'refund_item_id',
        'contractor_name', 'contractor_phone', 'assigned_staff_id', 'created_by', 'assigned_by', 'assigned_at', 'completed_by', 'completed_at', 'version',
        'lease_id', 'leasable_type', 'leasable_id', 'customer_type', 'customer_name', 'customer_phone', 'charge_cents', 'charged_lease_id',
        'asset_room_id',
        'title',
        'desc',
        'photo_path',
        'status',
        'cost',
        'paid_by',
    ];

    protected $casts = [
        'cost' => 'integer', 'qty' => 'integer', 'charge_cents' => 'integer', 'version' => 'integer', 'assigned_at' => 'datetime', 'completed_at' => 'datetime',
    ];

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $search = trim($filters['search'] ?? '');

        return $query->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
            ->where('title', 'like', '%'.$search.'%')
            ->orWhere('maintenance_number', 'like', '%'.$search.'%')
            ->orWhere('location_snapshot', 'like', '%'.$search.'%')
            ->orWhere('customer_name', 'like', '%'.$search.'%')
            ->orWhere('customer_phone', 'like', '%'.$search.'%')))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => match ($status) {
                'unpaid' => $query->where('status', 'completed')->whereHas('invoice', fn (Builder $invoice) => $invoice->whereIn('status', ['unpaid', 'partial', 'overdue'])),
                'uninvoiced' => $query->readyToInvoice(),
                default => $query->where('status', $status),
            })
            ->when($filters['created_year'] ?? null, fn (Builder $query, $year) => $query->whereYear('created_at', $year))
            ->when($filters['created_month'] ?? null, fn (Builder $query, $month) => $query->whereMonth('created_at', $month));
    }

    /** Completed jobs with a charge for the tenant or owner and no invoice that still counts (none yet, or all voided). */
    public function scopeReadyToInvoice(Builder $query): Builder
    {
        return $query->where('status', 'completed')->where('source_type', '!=', 'refund')
            ->where(fn (Builder $query) => $query->whereNull('customer_type')->orWhere('customer_type', '!=', self::CUSTOMER_OUTSIDER))
            ->whereIn('paid_by', ['tenant', 'owner'])->where('charge_cents', '>', 0)
            ->whereDoesntHave('invoiceItems.invoice', fn (Builder $invoice) => $invoice->where('status', '!=', Invoice::STATUS_VOID));
    }

    public function scopeOngoing(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'maintaining']);
    }

    public function ticket() { return $this->belongsTo(Ticket::class); }
    public function attachments() { return $this->hasMany(MaintenanceAttachment::class); }
    public function events() { return $this->hasMany(MaintenanceEvent::class)->orderBy('created_at')->orderBy('id'); }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function leasable(): \Illuminate\Database\Eloquent\Relations\MorphTo
    {
        return $this->morphTo();
    }

    /** cost holds the job total in cents (price x quantity); this gives the price of one item back. */
    public function unitPriceCents(): int
    {
        return intdiv(max(0, (int) $this->cost), max(1, (int) ($this->qty ?? 1)));
    }

    public function isOutsider(): bool
    {
        return $this->customer_type === self::CUSTOMER_OUTSIDER;
    }

    /**
     * A completed job with no invoice, or whose invoice was voided (a mistake), can be invoiced from the job.
     * Outsider jobs have no invoice yet, and check-out jobs are charged through the refund.
     */
    public function canChargeAgain(): bool
    {
        return $this->status === 'completed' && $this->source_type !== 'refund' && !$this->isOutsider()
            && (!$this->invoice || $this->invoice->isVoid());
    }

    /** Ready for Create Invoice on the list: it has a charge and someone to bill (the tenant's lease, or the place for its owner). */
    public function canBeInvoiced(): bool
    {
        return $this->canChargeAgain() && (int) $this->charge_cents > 0 && $this->billKey() !== null;
    }

    /**
     * Jobs with the same key are billed to the same payer, so they can share one invoice:
     * a tenant's lease, or one place for its owner (owner invoices belong to a place).
     */
    public function billKey(): ?string
    {
        return match ($this->paid_by) {
            'tenant' => $this->charged_lease_id ? 'tenant:'.$this->charged_lease_id : null,
            'owner' => $this->leasable_id ? 'owner:'.$this->leasable_type.':'.$this->leasable_id : null,
            default => null,
        };
    }

    /** Button and window title for invoicing a completed job: a first invoice, or a new one after a void. */
    public function chargeActionLabel(): string
    {
        return $this->invoice ? 'Charge Again' : 'Create Invoice';
    }

    /** The payers allowed for this job: outsiders pay their own jobs; checkout deductions were already charged to the tenant. */
    public function payerOptions(): array
    {
        $keys = match (true) {
            $this->isOutsider() => ['outsider'],
            $this->source_type === 'refund' => ['tenant'],
            default => ['owner', 'tenant'],
        };

        return array_intersect_key(self::PAYERS, array_flip($keys));
    }

    public function getPayerLabelAttribute(): ?string
    {
        return self::PAYERS[$this->paid_by] ?? null;
    }

    /** The owner billed when Owner pays: the place's owner (a room without one falls back to its unit's owner). */
    public function payerOwner(): ?User
    {
        if ($this->paid_by !== 'owner' || !$this->leasable) return null;
        return app(\App\Services\OwnerBillingService::class)->payerFor($this->leasable);
    }

    public function getLeasableNameAttribute(): string
    {
        if ($this->isOutsider()) return $this->customer_name ?: 'Not recorded';

        return $this->leasable?->display_name ?? $this->location_snapshot ?? 'Not recorded';
    }

    public function getLeasableTypeLabelAttribute(): string
    {
        if ($this->isOutsider()) return 'Outsider';

        return $this->leasable_type ? class_basename($this->leasable_type) : '';
    }

    public function chargedLease(): BelongsTo
    {
        return $this->belongsTo(Lease::class, 'charged_lease_id');
    }

    /** The job's latest invoice. One invoice can bill several jobs of the same payer, one line each. */
    public function invoice(): \Illuminate\Database\Eloquent\Relations\HasOneThrough
    {
        return $this->hasOneThrough(Invoice::class, InvoiceItem::class, 'maintenance_id', 'id', 'id', 'invoice_id')->latestOfMany();
    }

    public function invoiceItems(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function refundItem(): BelongsTo
    {
        return $this->belongsTo(RefundItem::class);
    }

    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'assigned_staff_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(RoomAsset::class, 'asset_room_id');
    }
}
