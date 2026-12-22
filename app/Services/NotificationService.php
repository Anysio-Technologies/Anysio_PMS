<?php
namespace App\Services;

use App\Models\Notification;
use App\Models\NotificationRecipient;
use App\Models\User;
use App\Models\{Invoice, Lease, Room, Ticket, Unit};
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationService
{
    /**
     * Extend notifications without changing delivery code:
     * 1. Add a type to config/notification-messages.php with in_app.title,
     *    in_app.details, title (push), and body (push). In-app templates support
     *    scalar :data_key placeholders; push supports :name, :status, :subject, :message.
     * 2. Call sendType() from the authorized workflow, or add a domain method
     *    here when recipient resolution is shared. Resolve recipients from the
     *    saved account/record relationships, never from request recipient IDs.
     * 3. Pass data.id, name, status, and an authorized destination URL. Supply
     *    the actor ID, or null for a system action. Financial details stay in-app.
     *    Include data.management_user_id from the record for account-specific portal preferences.
     *
     * Example: $this->sendType('payment_approved', $data, [$payerId], $actorId);
     * The existing send() API remains available for older/custom callers.
     */
    public function sendType(string $type, array $data, array $recipientIds, int|string|null $senderId = null): ?Notification
    {
        $template = config('notification-messages.types.'.$type.'.in_app');
        if (!is_array($template)) {
            throw new \InvalidArgumentException("Missing in-app notification template: {$type}");
        }
        $values = [];
        foreach ($data as $key => $value) {
            if (is_scalar($value)) $values[':'.$key] = (string) $value;
        }
        $data['details'] = strtr($template['details'], $values);

        return $this->send($senderId, $type, strtr($template['title'], $values), $data, $recipientIds);
    }

    public function leaseCreated(Lease $lease): void
    {
        $senderId = Auth::id();
        $tenantId = $lease->tenant?->user_id;
        $data = $this->leaseData($lease);
        $this->sendType('lease_created', [...$data, 'url' => route('tenants.leases.show', $lease)], [$tenantId], $senderId);
        $this->sendType('lease_created', $data, array_diff($this->leaseManagers($lease, $data['management_user_id']), [$senderId, $tenantId]), $senderId);
    }

    public function leasePendingRenewal(Lease $lease): void
    {
        $data = $this->leaseData($lease);
        $tenantId = $lease->tenant?->user_id;
        $this->sendType('lease_pending_renewal',
            [...$data, 'url' => route('tenants.leases.show', $lease)], [$tenantId], Auth::id());
        $this->sendType('lease_pending_renewal_notice', $data,
            array_diff($this->leaseManagers($lease, $data['management_user_id']), [$tenantId]), Auth::id());
    }

    public function invoiceCreated(Invoice $invoice, int|string|null $senderId = null): void
    {
        $subscription = $invoice->context === Invoice::CONTEXT_SUBSCRIPTION || $invoice->type === Invoice::TYPE_SUBSCRIPTION;
        // For tenant invoices, user_id can identify the issuer, not the person being billed.
        $recipientId = $subscription ? $invoice->user_id : $invoice->lease?->tenant?->user_id;
        $data = [
            'id' => $invoice->id, 'name' => $invoice->invoice_no,
            'amount' => \App\Support\Money::amount($invoice->total_amount),
            'status' => ucfirst($invoice->status),
            'url' => $subscription ? route('admin.invoices.show', $invoice) : route('tenants.invoices.index'),
            'management_user_id' => !$subscription && $invoice->lease ? app(LeaseManagementResolver::class)->resolve($invoice->lease)?->id : null,
        ];
        $this->sendType('invoice_received', $data, [$recipientId], $senderId);
        if (!$subscription && $invoice->lease) {
            $managerId = $data['management_user_id'];
            $this->sendType('invoice_generated', [...$data, 'url' => route('admin.invoices.show', $invoice)],
                array_diff([$managerId], [$senderId, $recipientId]), $senderId);
        }
    }

    public function ticketMessageSent(Ticket $ticket, User $sender, bool $newTicket = false, array $items = [], array $messageIds = []): void
    {
        $audience = app(TenantCustomerService::class)->notificationAudience($ticket, $sender);
        $tenantReceives = $sender->id !== $ticket->sender_id;
        $files = collect($items)->where('type', 'file');
        $attachmentTypes = $files->map(fn ($item) => strtoupper($item['extension'] ?? $item['file']->getClientOriginalExtension()))->unique()->values()->all();
        $attachmentSummary = $files->isEmpty() ? '' : $files->count().' '.Str::plural('attachment', $files->count()).' ('.implode(', ', $attachmentTypes).')';
        // Reserve room for the attachment summary so long captions cannot hide it in phone banners.
        $suffix = $attachmentSummary === '' ? '' : ' · '.$attachmentSummary;
        $preview = $this->cleanPushText(collect($items)->where('type', 'text')->pluck('text')->implode(' '), 240 - mb_strlen($suffix));
        $preview = $preview === '' ? ($attachmentSummary ?: 'You have a new message.') : $preview.$suffix;
        $this->sendType($newTicket ? 'ticket_received' : 'ticket_reply', [
            'id' => $ticket->id, 'name' => $ticket->subject, 'status' => ucfirst($ticket->status),
            'message_preview' => $preview,
            'message_ids' => $messageIds,
            'attachment_count' => $files->count(), 'attachment_types' => $attachmentTypes,
            'management_user_id' => $audience['management_user_id'],
            'url' => route(($tenantReceives ? 'tenants.customerService' : 'admin.maintenance').'.index', ['ticket' => $ticket->id]),
        ], array_diff($audience['recipient_ids'], [$sender->id]), $sender->id);
    }

    /** Called only after authorized conversation read receipts, inside the ticket transaction. */
    public function ticketMessagesRead(Ticket $ticket, User $reader, array $messageIds): void
    {
        if (!$messageIds) return;

        $recipients = NotificationRecipient::where('user_id', $reader->id)->whereNull('read_at')
            ->whereHas('notification', fn ($query) => $query
                ->whereIn('type', Notification::CUSTOMER_SERVICE_TYPES)->where('data->id', $ticket->id))
            ->with('notification')->get();
        if ($recipients->isEmpty()) return;

        $service = app(TenantCustomerService::class);
        $messages = $ticket->messages()->select(['id', 'ticket_id', 'sender_type', 'status', 'created_at'])
            ->with('creationAudits:id,auditable_id,user_id')->get();
        $messages->each(fn ($message) => $message->setRelation('ticket', $ticket));
        $messages = $messages->whereIn('id', $service->incomingIds($messages, $ticket, $reader));
        $readRecipients = [];
        foreach ($recipients as $recipient) {
            $notification = $recipient->notification;
            $linkedIds = $notification->data['message_ids'] ?? [];
            if ($linkedIds) {
                $related = $messages->whereIn('id', $linkedIds);
                if ($related->count() !== count(array_unique($linkedIds))) continue;
            } else {
                // Older alerts predate message IDs. Only acknowledge incoming messages
                // that existed when that alert was created; later arrivals stay unread.
                $related = $messages->filter(fn ($message) => $message->created_at && $message->created_at->lte($notification->created_at));
            }
            if ($related->whereIn('id', $messageIds)->isNotEmpty()
                && $related->every(fn ($message) => $message->status === 'read')) {
                $readRecipients[] = $recipient->id;
            }
        }

        if ($readRecipients) {
            NotificationRecipient::where('user_id', $reader->id)->whereIn('id', $readRecipients)
                ->whereNull('read_at')->update(['read_at' => now()]);
        }
    }

    private function leaseData(Lease $lease): array
    {
        return ['id' => $lease->id, 'name' => $lease->leasableName, 'management_user_id' => app(LeaseManagementResolver::class)->resolve($lease)?->id,
            'status' => ucfirst($lease->status), 'url' => route('admin.leases.show', $lease)];
    }

    private function leaseManagers(Lease $lease, ?string $managerId): array
    {
        $asset = $lease->leasable instanceof Room ? $lease->leasable->unit : $lease->leasable;
        $ownerId = $asset?->owner_id ?: ($asset instanceof Unit ? $asset->property?->owner_id : null);
        return array_values(array_unique(array_filter([
            $managerId, $ownerId,
        ])));
    }

    private function cleanPushText(mixed $value, int $limit): string
    {
        return Str::limit(trim(preg_replace('/[\p{C}\s]+/u', ' ',
            strip_tags(is_scalar($value) ? (string) $value : '')) ?? ''), $limit, '');
    }

    public function pushMessage(?Notification $notification = null): array
    {
        $fallback = config('notification-messages.default');
        $messages = config('notification-messages.types', []);
        $template = $notification
            ? ($messages[$notification->type] ?? $fallback)
            : config('notification-messages.test');
        $clean = fn ($value, int $limit) => $this->cleanPushText($value, $limit);
        $values = [
            ':name' => $clean(data_get($notification?->data, 'name', ''), 80),
            ':status' => $clean(data_get($notification?->data, 'status', ''), 40),
            ':subject' => $clean(data_get($notification?->data, 'name', ''), 100),
            ':message' => $clean(data_get($notification?->data, 'message_preview', ''), 240),
        ];
        foreach ($values as $placeholder => $value) {
            if ($value === '' && (str_contains($template['title'] ?? '', $placeholder)
                || str_contains($template['body'] ?? '', $placeholder))) {
                $template = $fallback;
                break;
            }
        }

        return [
            'title' => $clean(strtr($template['title'] ?? $fallback['title'], $values), 100) ?: $fallback['title'],
            'body' => $clean(strtr($template['body'] ?? $fallback['body'], $values), 240) ?: $fallback['body'],
        ];
    }

    /**
     * @param int|string $senderId  执行动作的用户ID
     * @param string $type          通知类型 (如: 'lease_created')
     * @param string $title         通知标题
     * @param array $data           JSON 数据
     * @param array $recipientIds   接收者ID数组
     */
    public function send($senderId, $type, $title, $data, array $recipientIds)
    {
        // Null represents a system action; never attribute it to an unrelated admin.

        // Callers resolve authorized recipients from the business record. This
        // delivery layer removes missing users and duplicate recipient IDs.
        $users = User::query()
            ->whereIn('id', array_values(array_unique(array_filter($recipientIds))))
            ->get(['id', 'role']);
        $validRecipientIds = app(PortalNotificationSettings::class)->filterRecipients($users, $data['management_user_id'] ?? null)->pluck('id')->all();

        if (empty($validRecipientIds)) return;

        return DB::transaction(function () use ($senderId, $type, $title, $data, $validRecipientIds) {
            $notification = Notification::create([
                'id'         => Str::ulid(),
                'created_by' => $senderId, // null = System
                'type'       => $type,
                'title'      => $title,
                'data'       => $data,
            ]);

            $recipients = collect($validRecipientIds)->map(fn ($userId) => [
                'id'              => Str::ulid(),
                'notification_id' => $notification->id,
                'user_id'         => $userId,
                'created_at'      => now(),
                'updated_at'      => now(),
            ])->toArray();

            NotificationRecipient::insert($recipients);
            if (app(WebPushService::class)->configured()) {
                DB::afterCommit(function () use ($notification) {
                    try {
                        app(WebPushService::class)->queueNotification((string) $notification->id);
                    } catch (\Throwable $exception) {
                        // Optional device delivery must never fail a committed business operation.
                        \Illuminate\Support\Facades\Log::warning('Unable to queue notification push.', [
                            'notification_id' => $notification->id,
                            'exception' => get_class($exception),
                        ]);
                    }
                });
            }
            return $notification;
        });
    }
}
