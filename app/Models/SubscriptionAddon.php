<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A paid add-on on a customer's package, such as Smart Scan. */
class SubscriptionAddon extends Model
{
    use HasUlids, Auditable;

    public const SMART_SCAN = 'smart_scan';

    public const STATUS_PENDING = 'pending';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_CANCELLING = 'cancelling';
    public const STATUS_ENDED = 'ended';

    protected $fillable = [
        'user_management_id', 'addon', 'status', 'monthly_price', 'with_package',
        'started_on', 'ends_on', 'cancelled_at', 'bought_by',
    ];

    protected $casts = [
        'monthly_price' => 'integer',
        'with_package' => 'boolean',
        'started_on' => 'date',
        'ends_on' => 'date',
        'cancelled_at' => 'datetime',
    ];

    public function management(): BelongsTo
    {
        return $this->belongsTo(UserManagement::class, 'user_management_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    /** On and paid up: active, or turned off but still inside the paid period. */
    public function isOn(): bool
    {
        return in_array($this->status, [self::STATUS_ACTIVE, self::STATUS_CANCELLING], true)
            && $this->ends_on !== null && $this->ends_on->gt(today());
    }
}
