<?php

namespace App\Models;

use App\Enums\{ReleaseAudience, ReleaseCategory, ReleaseChangeType};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line in a release: what changed, for whom, with optional before and after pictures. */
class ReleaseChange extends Model
{
    use HasUlids;

    public const SIDES = ['before', 'after'];

    protected $fillable = [
        'type', 'category', 'area', 'title', 'description', 'before_image', 'after_image',
        'for_admins', 'for_staff', 'for_tenants', 'for_owners', 'sort_order',
    ];

    protected $casts = [
        'type' => ReleaseChangeType::class,
        'category' => ReleaseCategory::class,
        'for_admins' => 'boolean',
        'for_staff' => 'boolean',
        'for_tenants' => 'boolean',
        'for_owners' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    /** @param ReleaseAudience[] $audiences */
    public function scopeForAudiences(Builder $query, array $audiences): Builder
    {
        if ($audiences === []) return $query->whereRaw('1 = 0');

        return $query->where(function (Builder $q) use ($audiences) {
            foreach ($audiences as $audience) $q->orWhere($audience->column(), true);
        });
    }

    /** @return ReleaseAudience[] */
    public function audiences(): array
    {
        return array_values(array_filter(ReleaseAudience::cases(), fn (ReleaseAudience $a) => (bool) $this->{$a->column()}));
    }

    public function imagePath(string $side): ?string
    {
        return in_array($side, self::SIDES, true) ? $this->{"{$side}_image"} : null;
    }

    public function hasPictures(): bool
    {
        return (bool) ($this->before_image || $this->after_image);
    }
}
