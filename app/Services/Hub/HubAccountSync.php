<?php

namespace App\Services\Hub;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\Payment;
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
            // A platform admin opened on the hub (Users > Add user) becomes the PMS super admin on first sign-in.
            if (! $user && ! empty($me['user']['is_platform_admin'])) {
                $user = $this->createPlatformAdmin($me['user']);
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
            ]);
            // Add-ons switched on in the hub. Without a list (older hub, or never set there) leave the flag alone.
            if (is_array($subscription['features'] ?? null)) {
                $management->smart_scan = in_array('smart_scan', (array) $subscription['features'], true);
            }
            $management->save();
        });
    }

    /**
     * Keep a copy of a hub subscription invoice, so PMS can show it, preview it and take a receipt for it.
     * The hub stays the record: payments are approved, rejected, recorded or voided there.
     */
    public function syncInvoice(array $hubInvoice): void
    {
        if (($hubInvoice['product'] ?? null) !== 'pms') {
            return;
        }
        $user = User::where('hub_user_id', $hubInvoice['user_id'])->first();
        if (! $user) {
            return; // the account holder has not signed in to PMS yet
        }

        DB::transaction(function () use ($hubInvoice, $user) {
            $invoice = Invoice::withTrashed()->whereKey($hubInvoice['id'])->lockForUpdate()->first();
            if ($invoice && $invoice->user_id !== $user->id) {
                return; // never move an invoice to another account
            }
            if (! $invoice) {
                $invoice = new Invoice;
                $invoice->id = $hubInvoice['id'];
                $invoice->document_template_id = DocumentTemplate::where('category', 'invoice')->where('status', 'active')
                    ->whereHas('user', fn ($query) => $query->where('email', 'admin@anysio.com'))->value('id');
            }
            $management = UserManagement::where('user_id', $user->id)->first();

            $invoice->fill([
                'context' => Invoice::CONTEXT_SUBSCRIPTION,
                'type' => Invoice::TYPE_SUBSCRIPTION,
                'billable_type' => UserManagement::class,
                'billable_id' => $management?->id ?? $invoice->billable_id,
                'user_id' => $user->id,
                'invoice_no' => $hubInvoice['invoice_no'],
                'period' => $hubInvoice['period'] ?? Carbon::parse($hubInvoice['created_at'] ?? now())->toDateString(),
                'due_date' => $hubInvoice['due_date'],
                'total_amount' => (int) $hubInvoice['total_amount'],
                'amount_paid' => (int) $hubInvoice['amount_paid'],
                'amount_balance' => (int) $hubInvoice['amount_balance'],
                'status' => match ($hubInvoice['status']) {
                    'paid' => Invoice::STATUS_PAID,
                    'partial' => Invoice::STATUS_PARTIAL,
                    'void' => Invoice::STATUS_VOID,
                    default => Invoice::STATUS_UNPAID,
                },
            ]);
            if ($invoice->trashed()) {
                $invoice->deleted_at = null;
            }
            $invoice->save();

            $item = $invoice->items()->oldest()->first();
            $itemData = ['description' => $hubInvoice['description'], 'amount' => (int) $hubInvoice['total_amount']];
            $item ? $item->update($itemData) : $invoice->items()->create($itemData + ['fee_type_id' => null]);

            // Receipts uploaded here carry the same id on the hub; show the admin's decision on them.
            foreach ($hubInvoice['payments'] ?? [] as $hubPayment) {
                if (! in_array($hubPayment['status'], ['approved', 'rejected'], true)) {
                    continue;
                }
                Payment::whereKey($hubPayment['id'])->where('invoice_id', $invoice->id)->where('status', 'pending')->update([
                    'status' => $hubPayment['status'],
                    'reviewed_at' => isset($hubPayment['reviewed_at']) ? Carbon::parse($hubPayment['reviewed_at']) : now(),
                    'rejection_reason' => $hubPayment['status'] === 'rejected' ? $hubPayment['remarks'] : null,
                ]);
            }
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

    private function createPlatformAdmin(array $hubUser): User
    {
        $user = new User;
        $user->forceFill([
            'id' => $hubUser['id'],
            'hub_user_id' => $hubUser['id'],
            'name' => $hubUser['name'],
            'email' => $hubUser['email'],
            'email_verified_at' => $hubUser['email_verified_at'] ? Carbon::parse($hubUser['email_verified_at']) : null,
            'password' => Hash::make(Str::random(40)),
            'role' => User::ROLE_ADMIN,
            'status' => 'active',
        ])->save();

        return $user;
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
