<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Traits\Auditable;

class InvoiceItem extends Model
{
    use HasUlids, Auditable;

    protected $table = 'invoice_items';

    protected $fillable = [
        'invoice_id',
        'lease_charge_id',
        'maintenance_id',
        'fee_type_id',
        'subscription_addon_id',
        'paid_until',
        'description',
        'amount',
    ];

    protected $casts = [
        'paid_until' => 'date',
    ];

    /**
     * 关联所属账单
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** The add-on (such as Smart Scan) this subscription line pays for, until paid_until. */
    public function subscriptionAddon(): BelongsTo
    {
        return $this->belongsTo(SubscriptionAddon::class);
    }

    /** The maintenance job this line bills, when it is a maintenance charge. */
    public function maintenance(): BelongsTo
    {
        return $this->belongsTo(Maintenance::class);
    }

    /**
     * 关联费用类型
     */
    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    // --- 财务辅助方法 ---

    /**
     * 格式化金额 (Cents -> Decimal)
     */
    public function getFormattedAmountAttribute(): string
    {
        return number_format($this->amount / 100, 2);
    }
}
