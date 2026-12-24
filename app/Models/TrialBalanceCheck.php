<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One day signed off on the Trial Balance: the money counted, and the figures as they were at that moment. */
class TrialBalanceCheck extends Model
{
    use Auditable, HasUlids;

    protected $fillable = ['user_id', 'day', 'cash_counted', 'cash_recorded', 'bank_counted', 'bank_recorded',
        'figures', 'remarks', 'checked_by', 'checked_at'];

    protected $casts = [
        'cash_counted' => 'integer', 'cash_recorded' => 'integer', 'bank_counted' => 'integer', 'bank_recorded' => 'integer',
        'figures' => 'array', 'checked_at' => 'datetime',
    ];

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
