<?php

namespace App\Services\Hub;

use App\Models\Invoice;
use App\Models\User;
use App\Models\UserManagement;
use Illuminate\Support\Facades\Cache;

/**
 * The free demo plan (set up in the Anysio hub) lasts one period. When it ends the account must
 * choose a paid plan; from then on billing is the normal hub flow: an invoice, and paying it renews.
 */
class DemoPlanService
{
    public function __construct(private readonly HubClient $hub, private readonly HubAccountSync $sync) {}

    /** A free plan has run out and no invoice is waiting, so there is nothing to pay: a plan must be chosen. */
    public function hasEnded(?User $account, ?UserManagement $management, ?Invoice $openInvoice): bool
    {
        return HubMode::enabled()
            && $account !== null && filled($account->hub_user_id)
            && in_array($account->role, [User::ROLE_OWNER_ADMIN, User::ROLE_AGENT_ADMIN], true)
            && $openInvoice === null
            && $management?->end_date !== null && $management->end_date->lte(today())
            && $management->package !== null && $management->package->price <= 0;
    }

    /**
     * @return array{can_choose: bool, plans: list<array>, error?: string}
     */
    public function plans(User $account): array
    {
        try {
            return Cache::remember($this->cacheKey($account), now()->addMinutes(5), fn () => $this->hub->plans($account->hub_user_id));
        } catch (HubException $e) {
            return ['can_choose' => false, 'plans' => [], 'error' => $e->getMessage()];
        }
    }

    /** Switch to the chosen plan and keep PMS's copies current at once (the webhook follows too). */
    public function choose(User $account, string $planId): void
    {
        $result = $this->hub->choosePlan($account->hub_user_id, $planId);
        $this->sync->syncSubscription($result['subscription']);
        if (! empty($result['invoice'])) {
            $this->sync->syncInvoice($result['invoice']);
        }
        Cache::forget($this->cacheKey($account));
    }

    private function cacheKey(User $account): string
    {
        return 'hub.plans.'.$account->id;
    }
}
