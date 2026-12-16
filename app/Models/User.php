<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\{BelongsToMany, HasMany, HasOne};
use Spatie\Permission\Traits\HasRoles;
use App\Traits\Auditable;

/**
 * @mixin \Illuminate\Contracts\Auth\Access\Authorizable
 * @mixin \Spatie\Permission\Traits\HasRoles
 */

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, HasUlids, Auditable, HasRoles;

    const ROLE_ADMIN = 'admin';
    const ROLE_AGENT_ADMIN = 'agentAdmin';
    const ROLE_OWNER_ADMIN = 'ownerAdmin';
    const ROLE_OWNER = 'owner';
    const ROLE_TENANT = 'tenant';
    const ROLE_STAFF = 'staff';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $table = 'users';
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'is_agree',
        'tos_id',
        'privacy_id',
        'agreed_at',
        'status',
        'email_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'invite_token_hash',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'account_permissions' => 'array',
            'email_verified_at' => 'datetime',
            'passkey_prompted_at' => 'datetime',
            'whats_new_seen_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function passkeys(): HasMany
    {
        return $this->hasMany(PasskeyCredential::class);
    }

    /** The account that manages this staff member, looked up once per user instance (one page load). */
    private ?User $staffManagerCache = null;
    private bool $staffManagerResolved = false;

    public function staffManager(): ?User
    {
        if ($this->role !== self::ROLE_STAFF) {
            return null;
        }
        if (!$this->staffManagerResolved) {
            $managementId = Staff::where('user_id', $this->id)->value('user_mgnt_id');
            $this->staffManagerCache = $managementId ? UserManagement::with('user')->find($managementId)?->user : null;
            $this->staffManagerResolved = true;
        }

        return $this->staffManagerCache;
    }

    /** Forget the cached manager so the next lookup reads the database again (start of each request). */
    public function forgetStaffManager(): void
    {
        $this->staffManagerCache = null;
        $this->staffManagerResolved = false;
    }

    public function getRoleLevel(): int
    {
        // Staff of an agent-admin get level 4; other staff match owner-admin (3).
        if ($this->role === self::ROLE_STAFF) {
            return $this->staffManager()?->role === self::ROLE_AGENT_ADMIN ? 4 : 3;
        }

        // Standard levels for non-staff roles
        $levels = [
            self::ROLE_ADMIN       => 5,
            self::ROLE_AGENT_ADMIN => 4,
            self::ROLE_OWNER_ADMIN => 3,
            self::ROLE_OWNER       => 2,
            self::ROLE_TENANT      => 1,
        ];

        return $levels[$this->role] ?? 0;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isAgentAdmin(): bool
    {
        return $this->role === self::ROLE_AGENT_ADMIN;
    }

    public function isOwerAdmin(): bool
    {
        return $this->role === self::ROLE_OWNER_ADMIN;
    }

    public function isOWNER(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isTenant(): bool
    {
        return $this->role === self::ROLE_TENANT;
    }

    // --- 关联关系 ---

    public function owner()
    {
        return $this->hasOne(Owners::class);
    }

    public function tenant()
    {
        return $this->hasOne(Tenants::class);
    }

    public function user_management() {
        return $this->hasOne(UserManagement::class, 'user_id');
    }

    public function companies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_user')
            ->using(CompanyUser::class)
            ->withTimestamps();
    }

    public function companyUsers(): HasMany
    {
        return $this->hasMany(CompanyUser::class, 'user_id');
    }

    public function bankDetails(): BelongsToMany
    {
        return $this->belongsToMany(BankDetail::class, 'bank_user')
            ->using(BankUser::class)
            ->withPivot('is_default')
            ->withTimestamps();
    }

    public function bankUsers(): HasMany
    {
        return $this->hasMany(BankUser::class, 'user_id');
    }

    public function hasRole($role) 
    {
        return $this->role === $role;
    }

    public function notificationRecipients()
    {
        return $this->hasMany(NotificationRecipient::class);
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class, 'user_id');
    }

    public function settings()
    {
        return $this->hasMany(Setting::class); 
    }

    public function unreadNotifications()
    {
        return $this->hasManyThrough(
            Notification::class,  
            NotificationRecipient::class, 
            'user_id',    
            'id',        
            'id',         
            'notification_id' 
        )->whereNull('notification_recipients.read_at');
    }
}
