<?php

namespace App\Chatbot;

use Anysio\Chatbot\Contracts\{ReportsToolUsage, ToolAllowance};
use Anysio\Chatbot\Events\QuestionAnswered;
use App\Models\{Owners, Setting, Tenants, User};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each company gets of the chatbot: nothing (off), the handbook only (Basic, part of every subscription), or
 * also lookups, form fills and photos (Agent, paid). The platform admin sets it; a company nobody set has Basic.
 *
 * Also how many lookups and form fills an Agent company has per month. One question that used a tool or read
 * a photo counts as one, however many tools it needed. When they are used up the chatbot still answers from the handbook.
 *
 * A company is an agent admin or owner admin account: their staff, owners and tenants share its allowance.
 * Platform admins and their staff have everything, without a limit.
 */
class ChatbotAllowance implements ReportsToolUsage, ToolAllowance
{
    public const DEFAULT = 300;

    public const MAX = 100000;

    public const OFF = 'off';

    public const BASIC = 'basic';

    public const AGENT = 'agent';

    public const PLANS = [self::OFF => 'Off', self::BASIC => 'Basic', self::AGENT => 'Agent'];

    private const SETTING = 'chatbot_allowance';

    public function refusal(int|string|null $userId, string $system): ?string
    {
        // A problem with the count must not stop the chatbot.
        return rescue(function () use ($userId) {
            $user = $userId === null ? null : User::find($userId);
            $company = $user ? $this->companyOf($user) : null;
            if ($company === null) return null;

            $customer = in_array($user->role, [User::ROLE_TENANT, User::ROLE_OWNER], true);
            if ($this->planOf($company) !== self::AGENT) {
                return $customer
                    ? 'The assistant explains how to use the system. It cannot look up records, fill in forms or read photos here.'
                    : 'Looking up records, filling in forms and reading photos are part of the Agent plan, which this company does not have. Anysio can add it.';
            }

            $limit = $this->limitOf($company);
            if ($this->used($company) < $limit) return null;

            $again = now()->startOfMonth()->addMonth()->format('j F Y');

            return $customer
                ? "Looking up records and reading photos in the chat is used up for this month. It works again from {$again}."
                : "This company's {$limit} lookups, photos and form fills for this month are used up. They start again on {$again}. The Anysio platform admin can raise the number.";
        });
    }

    /**
     * The ring in the chat: how many the company used this month. For an Agent company and its staff; tenants and
     * owners use the same number but do not see it, it is the company's subscription.
     */
    public function usage(int|string|null $userId): ?array
    {
        $user = $userId === null ? null : User::find($userId);
        if (!$user || in_array($user->role, [User::ROLE_TENANT, User::ROLE_OWNER], true)) return null;

        $company = $this->companyOf($user);
        if ($company === null || $this->planOf($company) !== self::AGENT) return null;

        return [
            'used' => $this->used($company),
            'limit' => $this->limitOf($company),
            'resets' => now()->startOfMonth()->addMonth()->toDateString(),
        ];
    }

    /** Counts a question that used a tool or read a photo. */
    public function questionAnswered(QuestionAnswered $event): void
    {
        if (($event->tools === [] && !$event->readImage) || $event->userId === null) return;

        rescue(function () use ($event) {
            $user = User::find($event->userId);
            $company = $user ? $this->companyOf($user) : null;
            if ($company === null) return;

            DB::table('chatbot_usages')->upsert(
                [['company_id' => $company, 'month' => self::month(), 'used' => 1]],
                ['company_id', 'month'],
                ['used' => DB::raw('chatbot_usages.used + 1')],
            );
        });
    }

    /** The account whose allowance this user shares; null when there is no limit (platform admin). */
    public function companyOf(User $user): ?string
    {
        if ($user->role === User::ROLE_STAFF) {
            $user = $user->staffManager() ?? $user;
        }
        if ($user->role === User::ROLE_ADMIN) return null;

        if ($user->role === User::ROLE_TENANT) {
            $manager = Tenants::where('user_id', $user->id)->value('created_by');
        } elseif ($user->role === User::ROLE_OWNER) {
            $manager = Owners::where('user_id', $user->id)->value('agent_id');
        }

        return (string) ($manager ?? $user->id);
    }

    /**
     * Sets up the chatbot for this user, before the chat is drawn and before a question is answered: photos are
     * there only on Agent. Returns whether the user gets the chatbot at all.
     */
    public function openFor(?User $user): bool
    {
        $plan = $this->planFor($user);
        app(ChatbotTools::class)->applyPhotoSwitch($plan === self::AGENT);

        return $plan !== self::OFF;
    }

    /** The plan of this user's company; platform admins have Agent. A problem here must not break the page: the user then gets Basic. */
    public function planFor(?User $user): string
    {
        return rescue(function () use ($user) {
            $company = $user ? $this->companyOf($user) : null;

            return $company === null ? self::AGENT : $this->planOf($company);
        }, self::BASIC);
    }

    public function planOf(string $company): string
    {
        return $this->settings()['plans'][$company] ?? self::BASIC;
    }

    /** @param  string  $plan  a key of PLANS */
    public function setPlan(string $company, string $plan): void
    {
        $settings = $this->settings();
        $settings['plans'][$company] = $plan;
        $this->save($settings);
    }

    public function used(string $company): int
    {
        return (int) DB::table('chatbot_usages')->where('company_id', $company)->where('month', self::month())->value('used');
    }

    public function monthly(): int
    {
        return (int) ($this->settings()['monthly'] ?? self::DEFAULT);
    }

    public function limitOf(string $company): int
    {
        $settings = $this->settings();

        return (int) ($settings['companies'][$company] ?? $settings['monthly'] ?? self::DEFAULT);
    }

    public function setMonthly(int $monthly): void
    {
        $this->save(['monthly' => $monthly] + $this->settings());
    }

    /** A company's own number; null puts it back on the number for everyone. */
    public function setCompany(string $company, ?int $monthly): void
    {
        $settings = $this->settings();
        unset($settings['companies'][$company]);
        if ($monthly !== null) $settings['companies'][$company] = $monthly;
        $this->save($settings);
    }

    /**
     * The given accounts, and companies that used the chatbot's tools this month or have their own number or plan;
     * most used first.
     *
     * @param  iterable<string>  $accounts  ids
     * @return Collection<int, array{id: string, name: string, used: int, limit: int, own: bool, plan: string}>
     */
    public function companies(iterable $accounts = []): Collection
    {
        $settings = $this->settings();
        $own = $settings['companies'] ?? [];
        $used = DB::table('chatbot_usages')->where('month', self::month())->pluck('used', 'company_id')->all();
        $ids = array_values(array_unique(array_map('strval', [...array_keys($used + $own + ($settings['plans'] ?? [])), ...$accounts])));
        $names = User::whereIn('id', $ids)->pluck('name', 'id');

        return collect($ids)->map(fn (string $id) => [
            'id' => $id,
            'name' => $names[$id] ?? 'Deleted account',
            'used' => (int) ($used[$id] ?? 0),
            'limit' => (int) ($own[$id] ?? $settings['monthly'] ?? self::DEFAULT),
            'own' => isset($own[$id]),
            'plan' => $settings['plans'][$id] ?? self::BASIC,
        ])->sortBy([['used', 'desc'], ['name', 'asc']])->values();
    }

    private static function month(): string
    {
        return now()->format('Y-m');
    }

    private function settings(): array
    {
        $owner = ChatbotTools::owner();

        return (array) ($owner ? Setting::where('user_id', $owner->id)->where('key', self::SETTING)->first()?->value : []);
    }

    private function save(array $settings): void
    {
        Setting::updateOrCreate(['user_id' => ChatbotTools::owner()->id, 'key' => self::SETTING], ['value' => $settings, 'is_active' => true]);
    }
}
