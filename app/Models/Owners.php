<?php

namespace App\Models;

use App\Models\Concerns\SearchesNameOrIc;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Relations\{BelongsTo, HasMany};
use Illuminate\Database\Eloquent\Casts\Attribute;
use App\Traits\Auditable;

class Owners extends Model
{
    use HasUlids, Auditable, SearchesNameOrIc;

    protected $table = 'owners';
    protected $fillable = [
        'user_id',
        'agent_id',
        'company_name',
        'ic_number',
        'phone',
        'gender',
        'address',
        'postcode',
        'city',
        'state',
    ];

    protected $casts = [
        'email_verify_at' => 'datetime',
    ];

    protected function icNumber(): Attribute
    {
        return Attribute::make(set: fn ($value) => blank($value) ? null : $value);
    }

    protected function phone(): Attribute
    {
        return Attribute::make(set: fn ($value) => blank($value) ? null : $value);
    }

    protected function gender(): Attribute
    {
        return Attribute::make(set: fn ($value) => blank($value) ? null : $value);
    }

    /** Owner's own address on one line, for agreements (owner_address). */
    public function getFullAddressAttribute(): string
    {
        return implode(', ', array_filter([
            trim((string) $this->address),
            trim($this->postcode.' '.$this->city),
            trim((string) $this->state),
        ], fn ($part) => $part !== ''));
    }

    public function scopeForManagement(\Illuminate\Database\Eloquent\Builder $query, User $manager): \Illuminate\Database\Eloquent\Builder
    {
        return \Illuminate\Support\Facades\Gate::allows('super-admin')
            ? $query : $query->where('agent_id', $manager->id);
    }

    public function owner()
    {
        return $this->unit()->with('owner');
    }

    public function properties(): HasMany
    {
        // properties.owner_id stores users.id,
        // so match it with owners.user_id instead of owners.id
        return $this->hasMany(Property::class, 'owner_id', 'user_id');
    }

    public function leases()
    {
        // 通过 rooms 找到所有的 leases
        return $this->hasManyThrough(Lease::class, Room::class, 'owner_id', 'leasable_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function additionalPhoneNumbers(): HasMany
    {
        return $this->hasMany(EmergencyContact::class, 'owner_id')->whereNull('tenant_id');
    }

    public function syncAdditionalPhoneNumbers(array $numbers, array $details = []): void
    {
        $phones = collect($numbers)->filter(fn ($phone) => filled($phone));
        $existing = $this->additionalPhoneNumbers;
        foreach ($existing as $contact) {
            if (! $phones->containsStrict($contact->phone)) {
                $contact->delete();
            }
        }

        $savedNumbers = $existing->keyBy('phone');
        foreach ($phones as $index => $phone) {
            $attributes = array_intersect_key($details[$index] ?? [], ['name' => true, 'relationship' => true]);
            $attributes = array_map(fn ($value) => filled($value) ? trim($value) : null, $attributes);
            $contact = $savedNumbers->get($phone);
            if ($contact) {
                $contact->fill($attributes);
                if ($contact->isDirty()) {
                    $contact->save();
                }
            } else {
                $this->additionalPhoneNumbers()->create(['phone' => $phone] + $attributes);
            }
        }
        $this->unsetRelation('additionalPhoneNumbers');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function documentTemplate(): HasMany
    {
        return $this->hasMany(DocumentTemplate::class);
    }

    protected function fullAddress(): Attribute
    {
        return Attribute::make(
            get: fn() => collect([
                $this->address,
                $this->postcode,
                $this->city,
                $this->state,
            ])->filter()->implode(', ')
        );
    }
}
