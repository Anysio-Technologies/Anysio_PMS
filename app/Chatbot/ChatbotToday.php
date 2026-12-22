<?php

namespace App\Chatbot;

use Anysio\Chatbot\Contracts\ShowsToday;
use App\Chatbot\Tools\{EndingLeasesTool, UnpaidInvoicesTool};
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What staff see when they open the chat, before asking: late invoices, leases that have ended and leases that end soon.
 * It runs the same lookups as the chat's answers, so the numbers and the user's access are the same. The AI is not used
 * and it does not count as a lookup. Only on the Agent plan; tenants and owners have their reminders on their own dashboard.
 */
class ChatbotToday implements ShowsToday
{
    private const CARDS = 10;

    public function __construct(private ChatbotTools $tools, private ChatbotAllowance $allowance) {}

    public function today(int|string|null $userId): array
    {
        $user = $userId === null ? null : User::find($userId);
        if (!$user || in_array($user->role, [User::ROLE_TENANT, User::ROLE_OWNER], true)) return [];
        if (!$this->tools->isOn(ChatbotTools::TODAY) || $this->allowance->planFor($user) !== ChatbotAllowance::AGENT) return [];

        return array_values(array_filter([$this->lateInvoices(), $this->endedLeases(), $this->endingLeases()]));
    }

    private function lateInvoices(): ?array
    {
        $found = $this->look(UnpaidInvoicesTool::class, ['late_only' => true]);
        if (!$found) return null;

        $count = $found['open_invoices'];

        return [
            'title' => $count === 1 ? '1 invoice is late' : number_format($count).' invoices are late',
            'note' => self::note('Longest: '.self::days($found['shown'][0]['days_late']), $count),
            'value' => $found['total_owed'],
            'alert' => true,
            'cards' => app(UnpaidInvoicesTool::class)->cards($found),
        ];
    }

    private function endedLeases(): ?array
    {
        $found = $this->look(EndingLeasesTool::class, ['overdue_only' => true]);
        if (!$found || $found['shown'] === []) return null;

        $count = $found['end_date_passed_but_not_renewed_or_checked_out'];

        return [
            'title' => $count === 1 ? '1 lease has ended' : number_format($count).' leases have ended',
            'note' => self::note('Not renewed or checked out yet', $count),
            'alert' => true,
            'cards' => app(EndingLeasesTool::class)->cards($found),
        ];
    }

    private function endingLeases(): ?array
    {
        $found = $this->look(EndingLeasesTool::class);
        if (!$found || $found['shown'] === []) return null;

        $count = $found['leases_ending'];

        return [
            'title' => ($count === 1 ? '1 lease ends' : number_format($count).' leases end').' in the next '.EndingLeasesTool::DAYS.' days',
            'note' => self::note('First: '.CarbonImmutable::parse($found['shown'][0]['end_date'])->format('j M Y'), $count),
            'cards' => app(EndingLeasesTool::class)->cards($found),
        ];
    }

    /** The lookup's result; null when it is switched off, the user may not see it or there is nothing. */
    private function look(string $tool, array $input = []): ?array
    {
        $found = in_array($tool, $this->tools->enabled(), true) ? app($tool)->run($input, []) : null;

        return is_array($found) ? $found : null;
    }

    private static function days(int $days): string
    {
        return $days.' '.str('day')->plural($days);
    }

    private static function note(string $text, int $count): string
    {
        return $text.($count > self::CARDS ? '. The first '.self::CARDS.' are listed.' : '');
    }
}
