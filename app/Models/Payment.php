<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use App\Traits\Auditable;

class Payment extends Model
{
    use HasFactory, HasUlids, Auditable;

    protected $fillable = [
        'invoice_id',
        'submitted_by',
        'receipt_path',
        'transaction_ref',
        'status',
        'reviewed_by',
        'reviewed_at',
        'rejection_reason',
        'receipt_reading',
        'receipt_reference',
        'receipt_sha256',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
        'receipt_reading' => 'array',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewedBy()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }
}