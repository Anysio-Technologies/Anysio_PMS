<?php

namespace App\Services;

use App\Enums\RefundStatus;
use App\Models\{Invoice, Lease, Notification, Payment, PaymentReminder, Property, Refund, Room, Setting, Unit, User};
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Pagination\{LengthAwarePaginator, Paginator};
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who is behind on payment, and the reminders a manager reviews and sends. Nothing here sends by itself:
 * send() only runs from the manager's own Send button, and re-checks every tenant at that moment. For WhatsApp the
 * system only opens a chat with the reviewed words filled in: the manager presses send there.
 */
class PaymentReminderService
{
    public const TEMPLATE_KEY = 'payment_reminder_templates';
    public const PER_PAGE = 25;

    public function __construct(
        private LeaseManagementResolver $management,
        private NotificationService $notifications,
        private PortalNotificationSettings $portalSettings,
    ) {}

    /**
     * Unpaid lease invoices past their due date, within the viewer's invoice visibility. The due date decides, not the
     * stored "overdue" status, which is not updated every day. Check-out charges come off the deposit, so nobody is chased for them.
     */
    public function overdueInvoices(?string $actualId, ?string $effectiveId, bool $superAdmin): Builder
    {
        return Invoice::query()->visibleTo($actualId, $effectiveId, $superAdmin)
            ->whereNotNull('invoices.lease_id')->unpaid()
            ->where('invoices.amount_balance', '>', 0)
            ->where('invoices.due_date', '<', $this->today()->toDateString())
            ->where(fn ($q) => $q->whereNull('invoices.type')->orWhere('invoices.type', '!=', Invoice::TYPE_CHECKOUT));
    }

    /** One row per lease, longest overdue first, with totals for each stage. */
    public function page(?string $actualId, ?string $effectiveId, bool $superAdmin, array $filters, int $page = 1): array
    {
        $overdue = $this->overdueInvoices($actualId, $effectiveId, $superAdmin);
        $search = trim($filters['search'] ?? '');
        $leases = (clone $overdue)
            // Search picks the tenant or place; the amounts still cover everything that lease owes.
            ->when($search !== '', fn ($q) => $q->whereIn('invoices.lease_id', (clone $overdue)->search($search)->select('invoices.lease_id')))
            ->groupBy('invoices.lease_id')
            ->selectRaw('invoices.lease_id, MIN(invoices.due_date) as oldest_due, SUM(invoices.amount_balance) as balance')
            ->toBase()->get()
            ->map(function ($row) {
                $row->days = $this->daysOverdue($row->oldest_due);
                $row->stage = $this->stage($row->days);
                $row->balance = (int) $row->balance;
                return $row;
            })->sortBy([['days', 'desc'], ['balance', 'desc'], ['lease_id', 'asc']])->values();

        $summary = ['all' => ['tenants' => $leases->count(), 'balance' => $leases->sum('balance')]];
        foreach (array_keys(config('payment-reminders.stages')) as $stage) {
            $inStage = $leases->where('stage', $stage);
            $summary[$stage] = ['tenants' => $inStage->count(), 'balance' => $inStage->sum('balance')];
        }

        $matching = filled($filters['stage'] ?? null) ? $leases->where('stage', $filters['stage'])->values() : $leases;
        $visible = $matching->forPage($page, self::PER_PAGE)->pluck('lease_id')->all();
        $rows = new LengthAwarePaginator($this->rows($visible, clone $overdue), $matching->count(), self::PER_PAGE, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => array_filter($filters)]);

        return compact('rows', 'summary');
    }

    /** Full details for these leases, in the given order. Leases with nothing overdue are left out. */
    public function rows(array $leaseIds, Builder $overdue): Collection
    {
        if (!$leaseIds) return collect();

        $invoices = $overdue->whereIn('invoices.lease_id', $leaseIds)->orderBy('due_date')->orderBy('invoice_no')->get()->groupBy('lease_id');
        $leases = Lease::with(['tenant.user', 'leasable' => fn (MorphTo $place) => $place->morphWith([
            Room::class => ['unit.property'], Unit::class => ['property'], Property::class => [],
        ])])->whereKey($invoices->keys())->get()->keyBy('id');
        app(LeasableDisplayService::class)->prime($leases->pluck('leasable')->filter());

        $managers = $this->management->resolveMany($leases);
        $managerNames = User::whereIn('id', array_filter($managers))->pluck('name', 'id');
        $pendingInvoiceIds = Payment::whereIn('invoice_id', $invoices->flatten()->pluck('id'))->where('status', 'pending')->pluck('invoice_id')->flip();
        $openRefunds = Refund::whereIn('lease_id', $leases->keys())->whereIn('status', array_map(fn ($status) => $status->value,
            [RefundStatus::DRAFT, RefundStatus::PENDING, RefundStatus::APPROVED, RefundStatus::PROCESSING]))->pluck('lease_id')->flip();
        $lastIds = PaymentReminder::whereIn('lease_id', $leases->keys())->groupBy('lease_id')->selectRaw('MAX(id) as id')->pluck('id');
        $last = PaymentReminder::with('sender:id,name')->whereKey($lastIds)->get()->keyBy('lease_id');
        $reachable = $this->reachableUsers($leases, $managers);

        return collect($leaseIds)->filter(fn ($id) => $leases->has($id) && $invoices->has($id))->map(function ($id) use (
            $leases, $invoices, $managers, $managerNames, $pendingInvoiceIds, $openRefunds, $last, $reachable
        ) {
            $lease = $leases[$id];
            $user = $lease->tenant?->user;
            $days = $this->daysOverdue($invoices[$id]->first()->due_date);
            $reminder = $last->get($id);
            $row = (object) [
                'lease' => $lease,
                'lease_id' => $id,
                'tenant_user_id' => $user?->id,
                'tenant' => $user?->name ?? 'Tenant',
                'place' => $lease->leasable_name,
                'manager_id' => $managers[$id] ?? null,
                'manager_name' => $managerNames[$managers[$id] ?? ''] ?? null,
                'invoices' => $invoices[$id],
                'balance' => (int) $invoices[$id]->sum('amount_balance'),
                'days' => $days,
                'stage' => $this->stage($days),
                'last_reminder' => $reminder,
                'recently_reminded' => $reminder && $reminder->created_at->gt(now()->subDays((int) config('payment-reminders.recent_days'))),
                'payment_pending' => $invoices[$id]->contains(fn ($invoice) => $pendingInvoiceIds->has($invoice->id)),
                'refund_open' => $openRefunds->has($id),
                'app' => $user !== null && isset($reachable[$id]),
                'whatsapp' => $this->whatsApp($lease->tenant?->phone),
            ];
            $row->can_remind = $row->app || $row->whatsapp !== null;
            // Ticked for the manager only when nothing suggests waiting. They can still tick the others.
            $row->preselected = $row->can_remind && !$row->recently_reminded && !$row->payment_pending && !$row->refund_open;

            return $row;
        })->values();
    }

    /** Messages for the manager to review: one per tenant in each language, with every number filled in from the invoices. */
    public function drafts(array $leaseIds, ?string $actualId, User $account, bool $superAdmin): array
    {
        $templates = $this->templates($account);

        return $this->rows($leaseIds, $this->overdueInvoices($actualId, $account->id, $superAdmin))->filter->can_remind
            ->map(fn ($row) => [
                'lease_id' => $row->lease_id,
                'tenant' => $row->tenant,
                'place' => $row->place,
                'balance' => $row->balance,
                'amount' => $this->money($row->balance),
                'days' => $row->days,
                'app' => $row->app,
                'whatsapp' => $row->whatsapp,
                // Keep the language this tenant was last written to in.
                'language' => $this->language($row->last_reminder?->language) ?? $templates['default_language'],
                'messages' => collect(config('payment-reminders.languages'))->map(fn ($label, $language) => strtr($templates['templates'][$row->stage][$language], [
                    ':tenant' => $row->tenant,
                    ':place' => $row->place,
                    ':amount' => $this->money($row->balance),
                    ':days' => (string) $row->days,
                    ':invoices' => $row->invoices->map(fn ($invoice) => $invoice->invoice_no ?: $invoice->id)->implode(', '),
                    ':sender' => $row->manager_name ?? $account->name,
                ]))->all(),
            ])->values()->all();
    }

    /**
     * Send the reviewed messages. Each tenant is checked again on their own: one that paid, changed or can't be reached
     * is skipped with the reason and never stops the others.
     *
     * @param array<int, array{lease_id: string, language: string, balance: int, message: string}> $items
     * @return array{sent: int, skipped: array<int, array{tenant: string, reason: string}>}
     */
    public function send(array $items, string $batchId, User $sender, User $account, bool $superAdmin): array
    {
        $sent = 0;
        $skipped = [];
        foreach ($items as $item) {
            $tenant = 'A tenant';
            try {
                $reason = DB::transaction(function () use ($item, $batchId, $sender, $account, $superAdmin, &$tenant) {
                    [$row, $reason] = $this->recheck($item, $sender, $account, $superAdmin);
                    $tenant = $row?->tenant ?? $tenant;
                    if ($row && PaymentReminder::where('batch_id', $batchId)->where('lease_id', $row->lease_id)->exists()) return null;
                    if ($reason) return $reason;
                    $notification = $row->app ? $this->notify($row, $item['message'], $sender) : null;
                    if (!$notification) return 'notifications are turned off or there is no app account';

                    $this->record($row, $item, $batchId, $sender, PaymentReminder::CHANNEL_APP, (string) $notification->id);

                    return null;
                });
            } catch (\Throwable $exception) {
                report($exception);
                $reason = 'something went wrong, please try again';
            }
            if ($reason === null) $sent++;
            else $skipped[] = compact('tenant', 'reason');
        }

        return compact('sent', 'skipped');
    }

    /**
     * The WhatsApp chat with this tenant, with the reviewed message filled in. Kept in the history as opened: only the
     * manager knows whether they pressed send in WhatsApp.
     *
     * @return array{url: ?string, reason: ?string}
     */
    public function openWhatsApp(array $item, string $batchId, User $sender, User $account, bool $superAdmin): array
    {
        return DB::transaction(function () use ($item, $batchId, $sender, $account, $superAdmin) {
            [$row, $reason] = $this->recheck($item, $sender, $account, $superAdmin);
            if (!$reason && $row->whatsapp === null) $reason = 'there is no phone number on the tenant\'s record';
            if ($reason) return ['url' => null, 'reason' => $reason];

            // Opened again in the same review: one reminder, with the words that were opened last.
            $reminder = PaymentReminder::where('batch_id', $batchId)->where('lease_id', $row->lease_id)->first();
            if ($reminder?->channel === PaymentReminder::CHANNEL_APP) return ['url' => null, 'reason' => 'this reminder was already sent in the app'];
            if ($reminder) $reminder->update(['language' => $item['language'], 'message' => $item['message']]);
            else $this->record($row, $item, $batchId, $sender, PaymentReminder::CHANNEL_WHATSAPP);

            return ['url' => 'https://wa.me/'.$row->whatsapp['number'].'?text='.rawurlencode($item['message']), 'reason' => null];
        });
    }

    /**
     * Look at the tenant again at the moment of sending: [row, reason not to send]. Holds the lease, so two presses at
     * the same time wait here and the second one finds the first one's reminder.
     */
    private function recheck(array $item, User $sender, User $account, bool $superAdmin): array
    {
        Lease::whereKey($item['lease_id'])->lockForUpdate()->first();
        $row = $this->rows([$item['lease_id']], $this->overdueInvoices($sender->id, $account->id, $superAdmin))->first();

        return [$row, match (true) {
            !$row => 'nothing is overdue any more',
            $row->balance !== (int) $item['balance'] => 'the amount owed changed, please review it again',
            default => null,
        }];
    }

    private function record(object $row, array $item, string $batchId, User $sender, string $channel, ?string $notificationId = null): void
    {
        PaymentReminder::create([
            'batch_id' => $batchId,
            'lease_id' => $row->lease_id,
            'tenant_user_id' => $row->tenant_user_id,
            'sent_by' => $sender->id,
            'notification_id' => $notificationId,
            'channel' => $channel,
            'stage' => $row->stage,
            'language' => $item['language'],
            'days_overdue' => $row->days,
            'amount' => $row->balance,
            'invoice_ids' => $row->invoices->pluck('id')->all(),
            'message' => $item['message'],
        ]);
    }

    /** Reminders sent for one lease, newest first, with what is still owed on the invoices each one covered. */
    public function history(Lease $lease): array
    {
        $reminders = PaymentReminder::with('sender:id,name')->where('lease_id', $lease->id)->latest('id')->limit(50)->get();
        $open = Invoice::whereIn('id', $reminders->pluck('invoice_ids')->flatten()->unique())->unpaid()
            ->where('amount_balance', '>', 0)->pluck('amount_balance', 'id');

        return $reminders->map(function (PaymentReminder $reminder) use ($open) {
            $owing = (int) collect($reminder->invoice_ids)->sum(fn ($id) => $open[$id] ?? 0);

            return [
                'id' => $reminder->id,
                'sent_at' => $reminder->created_at->format('d/m/Y H:i'),
                'sent_by' => $reminder->sender?->name ?? 'Deleted user',
                'amount' => $this->money($reminder->amount),
                'days' => $reminder->days_overdue,
                'channel' => $reminder->channel_label,
                'message' => $reminder->message,
                'owing' => $owing ? $this->money($owing) : null,
            ];
        })->all();
    }

    /** The account's own wording over the standard wording. */
    public function templates(User $account): array
    {
        $saved = Setting::where('user_id', $account->id)->where('key', self::TEMPLATE_KEY)->first()?->value ?? [];
        $templates = config('payment-reminders.templates');
        foreach ($templates as $stage => $languages) {
            foreach (array_keys($languages) as $language) {
                $text = $saved['templates'][$stage][$language] ?? null;
                if (filled($text)) $templates[$stage][$language] = $text;
            }
        }

        return [
            'default_language' => $this->language($saved['default_language'] ?? null) ?? config('payment-reminders.default_language'),
            'templates' => $templates,
        ];
    }

    /** What is wrong with the placeholders in an account's own wording, or null when they are fine. */
    public function placeholderProblem(string $text): ?string
    {
        $known = config('payment-reminders.placeholders');
        // Case matters, and ":tenants" is not ":tenant". A full-width colon (typed on a Chinese keyboard) is not filled in either.
        preg_match_all('/:[A-Za-z_]+/', $text, $found);
        preg_match_all('/：(?:'.implode('|', array_map(fn ($word) => substr($word, 1), $known)).')(?![A-Za-z_])/u', $text, $fullWidth);
        $unknown = array_unique([...array_diff($found[0], $known), ...$fullWidth[0]]);
        if ($unknown) return implode(', ', $unknown).' can\'t be filled in. Use only '.implode(', ', $known).'.';
        $missing = array_diff(config('payment-reminders.required_placeholders'), $found[0]);

        return $missing ? implode(' and ', $missing).' must stay in the message, so the tenant knows what they owe.' : null;
    }

    public function saveTemplates(User $account, array $data): void
    {
        DB::transaction(function () use ($account, $data) {
            User::whereKey($account->id)->lockForUpdate()->firstOrFail();
            Setting::updateOrCreate(['user_id' => $account->id, 'key' => self::TEMPLATE_KEY], [
                'value' => ['default_language' => $data['default_language'], 'templates' => $data['templates']],
                'is_active' => true,
            ]);
        }, 3);
    }

    public function stage(int $days): string
    {
        foreach (config('payment-reminders.stages') as $stage => $range) {
            if ($days <= ($range['to'] ?? PHP_INT_MAX)) return $stage;
        }

        return array_key_last(config('payment-reminders.stages'));
    }

    public function money(int $cents): string
    {
        return 'RM '.number_format($cents / 100, 2);
    }

    private function notify(object $row, string $message, User $sender): ?Notification
    {
        return $this->notifications->sendType('payment_reminder', [
            'id' => $row->lease_id,
            'name' => $row->place,
            'status' => 'Overdue',
            'message' => $message,
            'url' => route('tenants.invoices.index'),
            'management_user_id' => $row->manager_id,
        ], [$row->tenant_user_id], $sender->id);
    }

    /** Lease IDs whose tenant accepts notifications, by the same rule the delivery uses. */
    private function reachableUsers(Collection $leases, array $managers): array
    {
        $reachable = [];
        foreach ($leases->filter(fn ($lease) => $lease->tenant?->user)->groupBy(fn ($lease) => $managers[$lease->id] ?? '') as $managerId => $group) {
            $allowed = $this->portalSettings->filterRecipients($group->map(fn ($lease) => $lease->tenant->user)->unique('id')->values(), $managerId ?: null)
                ->pluck('id')->flip();
            foreach ($group as $lease) {
                if ($allowed->has($lease->tenant->user->id)) $reachable[$lease->id] = true;
            }
        }

        return $reachable;
    }

    /**
     * The tenant's phone number for WhatsApp, or null when there is none. Records hold digits only, so a country code can
     * only be told from the number itself. When it can't, "number" is null: WhatsApp then asks the manager to choose the
     * contact, because a guess could show the debt to a stranger.
     *
     * @return array{number: ?string, shown: string}|null
     */
    public function whatsApp(?string $phone): ?array
    {
        $phone = trim((string) $phone);
        $digits = preg_replace('/\D/', '', $phone);
        if (strlen($digits) < 8) return null;
        $international = str_starts_with($phone, '+') || str_starts_with($digits, '00');
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);

        $number = match (true) {
            $international => $digits,
            // Malaysian, as the tenant form asks for it: 0123456789.
            (bool) preg_match('/^0[1-9]\d{7,9}$/', $digits) => '6'.$digits,
            // Malaysian numbers have 10 digits at most without the 0, so a longer one has its country code.
            (bool) preg_match('/^[1-9]\d{10,14}$/', $digits) => $digits,
            // Singapore: 65 and 8 digits.
            (bool) preg_match('/^65[3689]\d{7}$/', $digits) => $digits,
            default => null,
        };

        return ['number' => $number, 'shown' => $number ? '+'.$number : $phone];
    }

    private function language(?string $language): ?string
    {
        return array_key_exists((string) $language, config('payment-reminders.languages')) ? $language : null;
    }

    private function daysOverdue($dueDate): int
    {
        $due = CarbonImmutable::parse(substr((string) $dueDate, 0, 10), config('app.timezone'))->startOfDay();

        return (int) $due->diffInDays($this->today());
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::today(config('app.timezone'));
    }
}
