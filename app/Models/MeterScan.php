<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One water meter photo read by Smart Scan, and what was read from it. */
class MeterScan extends Model
{
    use HasUlids;

    public const DISK = 'local';

    protected $fillable = ['management_user_id', 'utility_service_id', 'utility_id', 'scanned_by', 'photo_path', 'cut_path', 'photo_sha256', 'reading', 'usage'];

    protected $casts = ['reading' => 'array', 'usage' => 'array'];

    public function service(): BelongsTo { return $this->belongsTo(UtilityService::class, 'utility_service_id'); }

    public function utility(): BelongsTo { return $this->belongsTo(Utility::class); }
}
