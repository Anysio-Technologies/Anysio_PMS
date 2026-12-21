<?php

namespace App\Chatbot;

use Anysio\Chatbot\Contracts\ToolAllowance;
use Anysio\Chatbot\Events\QuestionAnswered;
use App\Models\{Owners, Setting, Tenants, User};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * How many lookups and form fills a company has per month. One question that used a tool or read
 * a photo counts as one, however many tools it needed. When they are used up the chatbot still answers from the handbook.
 *
 * A company is an agent admin or owner admin account: their staff, owners and tenants share its allowance.
 * Platform admins and their staff have no limit.
 *
 * A company can also be switched off: then its people do not see the chatbot at all.
 */
class ChatbotAllowance implements ToolAllowance
{
    public const DEFAULT = 300;

    public const MAX = 100000;

    private const SETTING = 'chatbot_allowance';

    public function refusal(int|string|null $userId, string $system): ?string
    {
        // A problem with the count must not stop the chatbot.
        return rescue(function () use ($userId) {
            $user = $userId === null ? null : User::find($userId);
            $company = $user ? $this->companyOf($user) : null;
            if ($company === null) return null;

            $limit = $this->limitOf($company);
            if ($this->used($company) < $limit) return null;

            $again = now()->startOfMonth()->addMonth()->format('j F Y');

            return in_array($user->role, [User::ROLE_TENANT, User::ROLE_OWNER], true)
                ? "Looking up records and reading photos in the chat is used up for this month. It works again from {$again}."
                : "This company's {$limit} lookups, photos and form fills for this month are used up. They start again on {$again}. The Anysio platform admin can raise the number.";
        });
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

    /** Whether this user gets the chatbot: yes, unless the platform admin switched their company off. */
    public function isOnFor(?User $user): bool
    {
        $off = $this->settings()['off'] ?? [];

        return $off === [] || $user === null || !in_array($this->companyOf($user), $off, true);
    }

    public function switchCompany(string $company, bool $on): void
    {
        $settings = $this->settings();
        $off = array_values(array_diff($settings['off'] ?? [], [$company]));
        if (!$on) $off[] = $company;
        $this->save(['off' => $off] + $settings);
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
     * Companies that used the chatbot's tools this month, have their own number or are switched off, and the
     * given accounts; most used first.
     *
     * @param  iterable<string>  $accounts  ids
     * @return Collection<int, array{id: string, name: string, used: int, limit: int, own: bool, on: bool}>
     */
    public function companies(iterable $accounts = []): Collection
    {
        $settings = $this->settings();
        $own = $settings['companies'] ?? [];
        $used = DB::table('chatbot_usages')->where('month', self::month())->pluck('used', 'company_id')->all();
        $off = $settings['off'] ?? [];
        $ids = array_values(array_unique(array_map('strval', [...array_keys($used + $own), ...$off, ...$accounts])));
        $names = User::whereIn('id', $ids)->pluck('name', 'id');

        return collect($ids)->map(fn (string $id) => [
            'id' => $id,
            'name' => $names[$id] ?? 'Deleted account',
            'used' => (int) ($used[$id] ?? 0),
            'limit' => (int) ($own[$id] ?? $settings['monthly'] ?? self::DEFAULT),
            'own' => isset($own[$id]),
            'on' => !in_array($id, $off, true),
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
