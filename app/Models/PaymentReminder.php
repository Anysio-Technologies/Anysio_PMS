<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One reminder a manager reviewed and sent: the record of what the tenant was told. */
class PaymentReminder extends Model
{
    use Auditable, HasUlids;

    public const CHANNEL_APP = 'app';
    /** The chat was opened with the message filled in. Whether it was sent there is not known. */
    public const CHANNEL_WHATSAPP = 'whatsapp';

    protected $fillable = [
        'batch_id', 'lease_id', 'tenant_user_id', 'sent_by', 'notification_id', 'channel',
        'stage', 'language', 'days_overdue', 'amount', 'invoice_ids', 'message',
    ];

    protected $casts = [
        'days_overdue' => 'integer',
        'amount' => 'integer',
        'invoice_ids' => 'array',
    ];

    protected function channelLabel(): Attribute
    {
        return Attribute::make(get: fn () => $this->channel === self::CHANNEL_WHATSAPP ? 'Opened in WhatsApp' : 'Anysio app');
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
