<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A saved report: a topic and the chosen columns, filters and charts as short codes. It holds no data. */
class Report extends Model
{
    use Auditable, HasUlids, SoftDeletes;

    protected $fillable = ['user_id', 'created_by', 'default_key', 'name', 'about', 'topic', 'definition', 'is_shared'];

    protected $casts = ['definition' => 'array', 'is_shared' => 'boolean'];

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDefault(): bool
    {
        return $this->default_key !== null;
    }

    /** Reports of one account that this person may see: shared ones and their own. */
    public function scopeVisibleTo(Builder $query, User $person, User $manager): Builder
    {
        return $query->where('user_id', $manager->id)
            ->where(fn (Builder $own) => $own->where('is_shared', true)->orWhere('created_by', $person->id));
    }
}
