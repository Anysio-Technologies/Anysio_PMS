<?php

namespace App\Services\Hub;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\RefCodePackage;
use App\Models\User;
use App\Models\UserManagement;
use App\Services\AccountDefaultsService;
use App\Services\AccountPermissionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Keeps PMS's copies of hub data current. The hub owns accounts, companies and subscriptions;
 * PMS keeps `users`, `companies`, `company_user`, `user_management` and `ref_code_packages`
 * as synced copies so every existing page and report keeps working unchanged.
 */
class HubAccountSync
{
    private const ACCOUNT_HOLDER_ROLES = [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN];

    public function __construct(private readonly AccountDefaultsService $accountDefaults) {}

    /**
     * Find the PMS user for a person who signed in on the hub, creating a new management account
     * for a new hub customer with a PMS subscription. Returns null when they have no access to PMS.
     */
    public function resolveSignIn(array $me): ?User
    {
        return DB::transaction(function () use ($me) {
            $user = $this->syncUser($me['user']);
            $subscription = $me['subscription'] ?? null;

            if (! $user && $subscription && in_array($subscription['account_role'] ?? null, self::ACCOUNT_HOLDER_ROLES, true)) {
                $user = $this->createAccountHolder($me['user'], $subscription['account_role']);
            }
            if (! $user) {
                return null;
            }

            if ($subscription) {
                $this->syncSubscription($subscription);
            }
            if ($me['organisation'] ?? null) {
                $this->syncOrganisation($me['organisation']);
            }

            return $user->fresh();
        });
    }

    /** Update the linked PMS user, if there is one. */
    public function syncUser(array $hubUser): ?User
    {
        $user = $this->findLinkedUser($hubUser);
        if (! $user) {
            return null;
        }

        $changes = [
            'hub_user_id' => $hubUser['id'],
            'name' => $hubUser['name'],
            'email_verified_at' => $hubUser['email_verified_at'] ? Carbon::parse($hubUser['email_verified_at']) : $user->email_verified_at,
        ];
        // Never take an email that another PMS user already uses.
        if (! User::where('email', $hubUser['email'])->whereKeyNot($user->id)->exists()) {
            $changes['email'] = $hubUser['email'];
        }
        // An account switched off on the hub is switched off here too; reactivation stays a PMS decision.
        if (($hubUser['status'] ?? 'active') !== 'active') {
            $changes['status'] = 'inactive';
        }
        $user->forceFill($changes)->save();

        return $user;
    }

    public function syncSubscription(array $subscription): void
    {
        if (($subscription['product'] ?? null) !== 'pms') {
            return;
        }
        $user = User::where('hub_user_id', $subscription['user_id'])->first();
        if (! $user) {
            return; // created on the person's first sign-in
        }

        DB::transaction(function () use ($subscription, $user) {
            $package = $subscription['plan'] ? $this->syncPlan($subscription['plan']) : null;
            $management = UserManagement::withTrashed()->where('user_id', $user->id)->lockForUpdate()->first()
                ?? new UserManagement(['user_id' => $user->id, 'usage_count' => 0]);
            if ($management->trashed()) {
                $management->restore();
            }
            if (! $management->exists) {
                $management->id = $subscription['id'];
            }

            $management->fill([
                'package_id' => $package?->id,
                'role' => $subscription['account_role'] ?? $management->role ?? $user->role,
                'subscription_status' => match ($subscription['status']) {
                    'active' => 'active',
                    'pending' => 'pending',
                    default => 'inactive',
                },
                'start_date' => $subscription['start_date'],
                'end_date' => $subscription['end_date'],
                'extra_lease' => (int) ($subscription['extra_quantity'] ?? 0),
                'discount_rate' => (int) ($subscription['discount_rate'] ?? 0),
                'tot_price' => $package?->price ?? $management->tot_price,
            ])->save();
        });
    }

    public function syncOrganisation(array $organisation): void
    {
        DB::transaction(function () use ($organisation) {
            $company = Company::find($organisation['id']) ?? tap(new Company, fn ($c) => $c->id = $organisation['id']);
            // The logo file stays in PMS storage, so it is managed on the PMS company page.
            $company->fill([
                'name' => $organisation['name'],
                'ssm_old_number' => $organisation['ssm_old_number'],
                'ssm_new_number' => $organisation['ssm_new_number'],
                'address' => $organisation['address'],
                'phone' => $organisation['phone'],
                'email' => $organisation['email'],
            ])->save();

            $hubIds = collect($organisation['members'] ?? [])->pluck('user_id');
            $users = User::whereIn('hub_user_id', $hubIds)->pluck('id');
            foreach ($users as $userId) {
                CompanyUser::firstOrCreate(['company_id' => $company->id, 'user_id' => $userId]);
            }
        });
    }

    private function syncPlan(array $plan): RefCodePackage
    {
        $package = RefCodePackage::find($plan['id']) ?? tap(new RefCodePackage, fn ($p) => $p->id = $plan['id']);
        $limits = (array) ($plan['limits'] ?? []);
        $package->fill([
            'ref_code' => $plan['ref_code'],
            'name' => $plan['name'],
            'price_mode' => $plan['price_mode'],
            'price' => (int) $plan['price'],
            'commission_rate' => (int) $plan['commission_rate'],
            'base_lease' => (int) ($limits['base_lease'] ?? 0),
            'max_lease_limit' => (int) ($limits['max_lease_limit'] ?? 0),
            'extra_lease_price' => (int) ($limits['extra_lease_price'] ?? 0),
            'status' => $plan['status'] === 'active' ? 'active' : 'inactive',
        ])->save();

        return $package;
    }

    /** Linked by hub id; else the same id (copied by the import); else a verified email match. */
    private function findLinkedUser(array $hubUser): ?User
    {
        return User::where('hub_user_id', $hubUser['id'])->first()
            ?? User::whereKey($hubUser['id'])->whereNull('hub_user_id')->first()
            ?? ($hubUser['email_verified_at']
                ? User::where('email', $hubUser['email'])->whereNull('hub_user_id')->first()
                : null);
    }

    private function createAccountHolder(array $hubUser, string $role): User
    {
        $user = new User;
        $user->forceFill([
            'id' => $hubUser['id'],
            'hub_user_id' => $hubUser['id'],
            'name' => $hubUser['name'],
            'email' => $hubUser['email'],
            'email_verified_at' => $hubUser['email_verified_at'] ? Carbon::parse($hubUser['email_verified_at']) : null,
            // Sign-in happens on the hub; this password is never used.
            'password' => Hash::make(Str::random(40)),
            'role' => $role,
            'status' => 'active',
            'account_permissions' => AccountPermissionService::names(),
        ])->save();
        $this->accountDefaults->initialize($user);

        return $user;
    }
}
