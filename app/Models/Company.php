<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\URL;
use Illuminate\Database\Eloquent\Relations\{BelongsToMany, HasMany};

class Company extends Model
{
    use HasFactory, HasUlids, Auditable;

    protected $table = 'companies';

    protected $fillable = [
        'name',
        'logo_path',
        'ssm_old_number',
        'ssm_new_number',
        'ssm_cert_path',
        'address',
        'phone',
        'email',
    ];

    /**
     * Signed link to the private logo. It needs no login, so document previews, PDFs
     * and emails can load it; `v` changes when a new logo is uploaded.
     */
    protected function logoUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => filled($this->logo_path)
            ? URL::signedRoute('companies.logo', ['company' => $this->getKey(), 'v' => substr(sha1($this->logo_path), 0, 12)])
            : null);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_user')
            ->using(CompanyUser::class)
            ->withTimestamps();
    }

    public function companyUsers(): HasMany
    {
        return $this->hasMany(CompanyUser::class, 'company_id');
    }
}
