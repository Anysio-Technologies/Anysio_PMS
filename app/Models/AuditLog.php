<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class AuditLog extends Model
{
    use HasUlids; // 自动生成 ULID

    /** Shown in place of a password, token or other secret. */
    public const MASK = '[hidden]';

    protected $fillable = [
        'user_id', 'event', 'auditable_type', 
        'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        // 这行代码自动根据 auditable_type 找到对应的 Model 类
        return $this->morphTo();
    }
}