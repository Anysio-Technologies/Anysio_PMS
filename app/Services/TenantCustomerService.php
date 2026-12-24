<?php

namespace App\Services;

use App\Models\{Lease, Owners, Property, Room, Staff, Ticket, TicketMsg, Unit, User, UserManagement};
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Gate};
use Illuminate\Validation\ValidationException;

class TenantCustomerService
{
    public function attachmentManagerId(User $tenant, ?Lease $lease = null, ?Ticket $ticket = null): string
    {
        // TenantsController records get_effective_user()->id in tenants.created_by.
        // Cross-check only the saved lease; replies must never choose a new lease.
        $creatorId = $tenant->tenant?->created_by;
        $ids = collect();
        if ($creatorId) {
            $ids->push(User::whereKey($creatorId)->whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN])->value('id'));
        }
        if ($lease) {
            if ($lease->tenant?->user_id !== $tenant->id) {
                throw ValidationException::withMessages(['attachments' => 'The ticket lease does not belong to this tenant.']);
            }
            $ids->push(app(LeaseManagementResolver::class)->resolve($lease)?->id);
        }
        if ($ids->isEmpty()) $ids->push(null);
        if ($ticket) {
            if ($ticket->lease_id && !$lease) $ids->push(null);
            foreach ($ticket->messages()->get() as $message) {
                if ($this->attachmentPath($message) && preg_match('~^uploads/user_([A-Za-z0-9-]+)/~', $message->message, $match)) {
                    $ids->push($match[1]);
                }
            }
        }
        if ($ids->isEmpty() || $ids->contains(null) || $ids->unique()->count() !== 1) {
            throw ValidationException::withMessages(['attachments' => 'The tenant management account is unavailable or ambiguous. Please contact your property manager.']);
        }
        return $ids->first();
    }

    public function validLeases(User $user)
    {
        $today = Carbon::now(config('app.timezone'))->toDateString();
        return Lease::query()->whereHas('tenant', fn ($q) => $q->where('user_id', $user->id))
            ->where('is_current', true)->whereIn('status', ['New', 'Renew', 'active'])
            ->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)
            ->whereNull('checked_out_at')->whereNull('agreement_ended_at');
    }

    public function ownerId(Lease $lease): ?string
    {
        $id = $this->recordedOwnerId($lease);
        return $id && User::whereKey($id)->exists() ? $id : null;
    }

    private function recordedOwnerId(Lease $lease): ?string
    {
        $model = $lease->leasable;
        return match (true) {
            $model instanceof Property, $model instanceof Unit => $model->owner_id,
            $model instanceof Room => $model->unit?->owner_id,
            default => null,
        };
    }

    public function recipient($leases): array
    {
        if ($leases->isEmpty()) {
            return ['owner_id' => null, 'reason' => 'You cannot create a complaint because you have no valid lease. You can still reply to your open tickets.'];
        }
        if ($leases->count() > 1) return ['owner_id' => null, 'reason' => null];
        $owner = $this->ownerId($leases->sole());
        return ['owner_id' => $owner, 'reason' => $owner ? null : 'An owner is unavailable for one or more valid leases. Please contact your property manager.'];
    }
    public function selectLease(User $tenant, ?string $id): Lease
    {
        $leases = $this->validLeases($tenant)->lockForUpdate()->get();
        if ($leases->isEmpty()) {
            throw ValidationException::withMessages(['subject' => $this->recipient($leases)['reason']]);
        }
        $lease = $id ? $leases->firstWhere('id', $id) : ($leases->count() === 1 ? $leases->sole() : null);
        if (!$lease) {
            throw ValidationException::withMessages(['lease_id' => $id ? 'The selected lease is no longer available. Please select a valid lease.' : 'Please select a lease.']);
        }
        return $lease;
    }

    public function isClosed(Ticket $ticket): bool
    {
        return in_array(strtolower(trim($ticket->status)), config('customer_service.closed_statuses'), true);
    }

    public function canUseMaintenance(User $user): bool
    {
        return Gate::forUser($user)->allows('service-request-tickets');
    }

    public function canReply(Ticket $ticket, User $actor): bool
    {
        $canManageMaintenance = Gate::forUser($actor)->any(['is-tenant', 'owner-admin', 'is-owner'])
            || (Gate::forUser($actor)->allows('is-staff') && Gate::forUser($actor)->allows('service request.reply'));

        return $this->canAccess($ticket, $actor) && !$this->isClosed($ticket)
            && $canManageMaintenance;
    }

    private function typingKey(Ticket $ticket, bool $tenantSide): string
    {
        return 'ticket-typing:'.$ticket->id.':'.($tenantSide ? 'tenant' : 'management');
    }

    public function markTyping(Ticket $ticket, User $actor): void
    {
        \Illuminate\Support\Facades\Cache::put(
            $this->typingKey($ticket, $actor->id === $ticket->sender_id), $actor->id, now()->addSeconds(4)
        );
    }

    public function clearTyping(Ticket $ticket, User $actor): void
    {
        $key = $this->typingKey($ticket, $actor->id === $ticket->sender_id);
        if (\Illuminate\Support\Facades\Cache::get($key) === $actor->id) {
            \Illuminate\Support\Facades\Cache::forget($key);
        }
    }

    public function oppositeSideIsTyping(Ticket $ticket, User $viewer): bool
    {
        return !$this->isClosed($ticket) && \Illuminate\Support\Facades\Cache::has(
            $this->typingKey($ticket, $viewer->id !== $ticket->sender_id)
        );
    }

    private function managementUser(User $actor): ?User
    {
        // The helper maps the current login, never an arbitrary supplied user.
        if (Auth::id() !== $actor->id) return null;
        $effective = get_effective_user();
        if (!$effective instanceof User) return null;
        // The helper falls back to the staff account if its mapping is missing.
        if (Gate::forUser($actor)->allows('is-staff') && $effective->id === $actor->id) return null;
        return $effective;
    }

    public function canAccess(Ticket $ticket, User $user, string $moduleAbility = 'service-request-tickets'): bool
    {
        return $this->checkAccess($ticket, $user, moduleAbility: $moduleAbility);
    }

    private function checkAccess(Ticket $ticket, User $user, ?array $batch = null, string $moduleAbility = 'service-request-tickets'): bool
    {
        if ($batch === null && Gate::forUser($user)->allows('is-tenant')) return $ticket->sender_id === $user->id;
        $sender = $ticket->sender;
        if (($batch === null && Gate::forUser($user)->denies($moduleAbility)) || !$sender instanceof User
            || ($batch === null ? Gate::forUser($sender)->denies('is-tenant') : !($batch['senders'][$sender->id] ?? false))
            || !$ticket->receive_id) return false;
        $manager = $batch === null ? $this->managementUser($user) : $batch['manager'];
        if (!$manager) return false;
        if ($ticket->lease_id) {
            $lease = $ticket->lease;
            if (!$lease || $lease->tenant?->user_id !== $ticket->sender_id
                || ($batch === null ? $this->ownerId($lease) : ($batch['owners'][$lease->id] ?? null)) !== $ticket->receive_id) return false;
            if ($ticket->receive_id === $manager->id) return true;
            return ($batch === null ? app(LeaseManagementResolver::class)->resolve($lease)?->id : ($batch['managers'][$lease->id] ?? null)) === $manager->id;
        }
        // Legacy tickets: verify the recorded owner directly, never choose a current lease.
        if ($ticket->receive_id === $manager->id) return true;
        return $batch === null
            ? \App\Models\Owners::where('user_id', $ticket->receive_id)->where('agent_id', $manager->id)->exists()
            : isset($batch['legacyOwners'][$ticket->receive_id]);
    }

    public function visibleTickets(User $user, string $moduleAbility = 'service-request-tickets')
    {
        if (Gate::forUser($user)->allows('is-tenant')) return Ticket::where('sender_id', $user->id);
        abort_unless(Gate::forUser($user)->allows($moduleAbility) && ($manager = $this->managementUser($user)), 403);
        return $this->ticketsManagedBy($manager);
    }

    /** Tickets of one management account. Callers must first check that the actor may see that account. */
    public function ticketsManagedBy(User $manager)
    {
        // Apply precisely the same relationship checks as show/reply/download before pagination.
        $tickets = Ticket::whereHas('sender', fn ($q) => $q->where('role', User::ROLE_TENANT))
            ->with(['sender', 'lease.tenant', 'lease.leasable'])->get();
        $leases = new \Illuminate\Database\Eloquent\Collection($tickets->pluck('lease')->filter()->values()->all());
        $managers = app(LeaseManagementResolver::class)->resolveMany($leases);
        $recordedOwners = $leases->mapWithKeys(fn ($lease) => [$lease->id => $this->recordedOwnerId($lease)]);
        $existingOwners = $recordedOwners->isEmpty() ? collect() : User::whereIn('id', $recordedOwners->filter()->unique())->pluck('id', 'id');
        // This context exists only during this call, never across requests/users.
        // Gate and staff mapping are re-evaluated above before every batch.
        $batch = [
            'manager' => $manager,
            'senders' => $tickets->pluck('sender')->filter()->unique('id')->mapWithKeys(fn ($sender) => [$sender->id => Gate::forUser($sender)->allows('is-tenant')])->all(),
            'owners' => $recordedOwners->map(fn ($id) => $existingOwners->get($id))->all(),
            'managers' => $managers,
            'legacyOwners' => \App\Models\Owners::whereIn('user_id', $tickets->pluck('receive_id')->filter()->unique())
                ->where('agent_id', $manager->id)->pluck('user_id', 'user_id')->all(),
        ];
        $ids = $tickets->filter(fn ($ticket) => $this->checkAccess($ticket, $manager, $batch))->modelKeys();
        return Ticket::whereIn('id', $ids);
    }

    public function totalUnreadMessages(User $viewer): int
    {
        $unreadCount = 0;
        $tenantViewer = Gate::forUser($viewer)->allows('is-tenant');
        $this->visibleTickets($viewer)
            ->whereHas('messages', fn ($query) => $query->where('status', 'unread')
                ->when(!$tenantViewer, fn ($query) => $query->where('sender_type', User::ROLE_TENANT)))
            ->with('sender')->chunkById(100, function ($tickets) use ($viewer, &$unreadCount) {
                $this->loadUnreadCounts($tickets, $viewer);
                $unreadCount += (int) $tickets->sum('unread_count');
            });

        return $unreadCount;
    }

    public function authorize(Ticket $ticket, User $user): void
    {
        abort_unless($this->canAccess($ticket, $user), 403);
    }
    public function isIncoming(TicketMsg $message, Ticket $ticket, User $viewer): bool
    {
        return $this->incomingForSide($message, $ticket, Gate::forUser($viewer)->allows('is-tenant'));
    }

    public function incomingIds($messages, Ticket $ticket, User $viewer): array
    {
        if ($messages->isEmpty()) return [];
        $tenantViewer = Gate::forUser($viewer)->allows('is-tenant');
        return $messages->filter(fn ($message) => $this->incomingForSide($message, $ticket, $tenantViewer))->pluck('id')->all();
    }

    private function incomingForSide(TicketMsg $message, Ticket $ticket, bool $tenantViewer): bool
    {
        if ($message->sender_type === 'system') return $tenantViewer;
        $author = $message->authorId();
        if (!$author) return false;
        // A colleague reading a management message cannot stand in for the tenant.
        return $tenantViewer
            ? $author !== $ticket->sender_id && $message->sender_type !== User::ROLE_TENANT
            : $author === $ticket->sender_id && $message->sender_type === User::ROLE_TENANT;
    }

    public function unreadCount(Ticket $ticket, User $viewer): int
    {
        return $ticket->messages()->where('status', 'unread')->with('creationAudits')->get()
            ->filter(fn ($message) => $this->isIncoming($message, $ticket, $viewer))->count();
    }

    public function loadUnreadCounts($tickets, User $viewer): void
    {
        $tenantViewer = Gate::forUser($viewer)->allows('is-tenant');
        $messages = TicketMsg::whereIn('ticket_id', $tickets->modelKeys())->where('status', 'unread')
            ->select(['id', 'ticket_id', 'sender_type', 'status'])
            ->with('creationAudits:id,auditable_id,user_id')->get()->groupBy('ticket_id');
        foreach ($tickets as $ticket) {
            $count = ($messages[$ticket->id] ?? collect())->filter(function ($message) use ($ticket, $tenantViewer) {
                $message->setRelation('ticket', $ticket);
                return $this->incomingForSide($message, $ticket, $tenantViewer);
            })->count();
            $ticket->setAttribute('unread_count', $count);
        }
    }

    public function attachmentPath(TicketMsg $message): ?string
    {
        $prefix = 'ticket-attachments/'.$message->ticket_id.'/';
        if (preg_match('~^uploads/user_[A-Za-z0-9-]+/tenants/tickets/([a-f0-9-]{36}\.[a-zA-Z0-9]+)$~D', $message->message, $matches)) {
            return array_key_exists(strtolower(pathinfo($matches[1], PATHINFO_EXTENSION)), config('customer_service.types')) ? $message->message : null;
        }
        if (!str_starts_with($message->message, $prefix)) {
            return null;
        }
        $name = substr($message->message, strlen($prefix));
        return preg_match('/^[a-f0-9-]{36}\.[a-z0-9]+$/D', $name)
            && array_key_exists(pathinfo($name, PATHINFO_EXTENSION), config('customer_service.types'))
            ? $message->message : null;
    }

    public function validateBatch(Request $request): array
    {
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.config('customer_service.max_items')],
            'items.*' => ['required', 'array:type,text,file'],
            'items.*.type' => ['required', 'in:text,file'],
            'items.*.text' => ['nullable', 'string', 'max:'.config('customer_service.max_text_length')],
            'items.*.file' => ['nullable', 'file'],
        ]);
        return $this->validateItems($data['items']);
    }

    public function validateEvidence(Request $request): array
    {
        $data = $request->validate([
            'attachments' => ['nullable', 'array', 'max:'.config('customer_service.max_files')],
            'attachments.*' => ['required', 'file'],
        ]);
        return $this->validateItems(array_map(fn ($file) => ['type' => 'file', 'file' => $file], $data['attachments'] ?? []));
    }

    public function validateCreate(Request $request): array
    {
        $data = $request->validate([
            'details' => ['nullable', 'string', 'max:'.config('customer_service.max_text_length')],
            'attachments' => ['nullable', 'array', 'max:'.config('customer_service.max_files')],
            'attachments.*' => ['required', 'file'],
        ]);
        $items = [];
        if (trim($data['details'] ?? '') !== '') $items[] = ['type' => 'text', 'text' => $data['details']];
        foreach ($data['attachments'] ?? [] as $file) $items[] = ['type' => 'file', 'file' => $file];
        if (!$items) throw ValidationException::withMessages(['details' => 'Enter details or choose at least one attachment.']);
        return $this->validateItems($items);
    }

    private function validateItems(array $items): array
    {
        $count = 0;
        $total = 0;
        foreach ($items as $i => &$item) {
            if ($item['type'] === 'text') {
                if (trim($item['text'] ?? '') === '' || isset($item['file'])) {
                    throw ValidationException::withMessages(["items.$i" => 'Please enter a non-empty text message.']);
                }
                // Reserve the server attachment namespace; ordinary legacy text remains readable.
                if (str_starts_with($item['text'], 'ticket-attachments/') || str_starts_with($item['text'], 'uploads/')) {
                    throw ValidationException::withMessages(["items.$i" => 'This message starts with a reserved attachment path.']);
                }
            } else {
                $file = $item['file'] ?? null;
                if (!$file || !$file->isValid() || !empty($item['text'])) {
                    throw ValidationException::withMessages(["items.$i" => 'Please choose a valid uploaded file.']);
                }
                $extension = strtolower($file->getClientOriginalExtension());
                $type = config('customer_service.types')[$extension] ?? null;
                if (!$type || !in_array($this->actualMime($file->getRealPath(), $extension), $type['mimes'], true)) {
                    throw ValidationException::withMessages(["items.$i" => $file->getClientOriginalName().': the actual file type does not match an allowed format.']);
                }
                if ($file->getSize() > $type['max_kb'] * 1024) {
                    throw ValidationException::withMessages(["items.$i" => $file->getClientOriginalName().': maximum '.($type['max_kb'] / 1024).' MB per file.']);
                }
                $item['extension'] = $extension;
                $count++;
                $total += $file->getSize();
            }
        }
        unset($item);
        if ($count > config('customer_service.max_files') || $total > config('customer_service.max_total_kb') * 1024) {
            throw ValidationException::withMessages(['items' => 'The batch exceeds the file count or total size limit.']);
        }
        return $items;
    }

    private function actualMime(string $path, string $extension): string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        $office = [
            'docx' => ['word/document.xml', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml'],
            'xlsx' => ['xl/workbook.xml', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml'],
            'pptx' => ['ppt/presentation.xml', 'application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml'],
        ];
        if (!isset($office[$extension]) || !in_array($mime, ['application/zip', 'application/x-zip', 'application/x-zip-compressed'], true)) {
            return $mime;
        }
        // Inspect package metadata without extracting any archive entries.
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) return $mime;
        try {
            [$entry, $contentType] = $office[$extension];
            $stat = $zip->statName('[Content_Types].xml');
            if (!$stat || $stat['size'] > 1048576 || !$zip->statName($entry)) return $mime;
            $xml = $zip->getFromName('[Content_Types].xml');
            if (!$xml || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) return $mime;
            $previous = libxml_use_internal_errors(true);
            try {
                $document = new \DOMDocument();
                if (!$document->loadXML($xml, LIBXML_NONET)) return $mime;
                foreach ($document->getElementsByTagNameNS('http://schemas.openxmlformats.org/package/2006/content-types', 'Override') as $node) {
                    if ($node->getAttribute('PartName') === '/'.$entry && $node->getAttribute('ContentType') === $contentType) {
                        return config('customer_service.types')[$extension]['mimes'][0];
                    }
                }
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            return $mime;
        } finally {
            $zip->close();
        }
    }

    /** Reuse conversation visibility rules without changing the authenticated actor. */
    public function notificationAudience(Ticket $ticket, User $sender): array
    {
        $empty = ['recipient_ids' => [], 'management_user_id' => null];
        if (!$this->canReply($ticket, $sender) || $ticket->sender?->role !== User::ROLE_TENANT) return $empty;
        $manager = $ticket->lease
            ? app(LeaseManagementResolver::class)->resolve($ticket->lease)
            : (in_array($ticket->receiver?->role, [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true)
                ? $ticket->receiver : User::find(Owners::where('user_id', $ticket->receive_id)->value('agent_id')));
        if ($sender->id !== $ticket->sender_id) {
            return ['recipient_ids' => [$ticket->sender_id], 'management_user_id' => $manager?->id];
        }
        $staffIds = $manager ? Staff::whereIn('user_mgnt_id',
            UserManagement::where('user_id', $manager->id)->select('id'))->pluck('user_id')->all() : [];
        $candidates = User::whereIn('id', array_filter([$ticket->receive_id, $manager?->id, ...$staffIds]))->get();
        $context = [
            'senders' => [$ticket->sender_id => true],
            'owners' => $ticket->lease ? [$ticket->lease_id => $this->ownerId($ticket->lease)] : [],
            'managers' => [$ticket->lease_id => $manager?->id],
            'legacyOwners' => $manager && Owners::where('user_id', $ticket->receive_id)->where('agent_id', $manager->id)->exists()
                ? [$ticket->receive_id => true] : [],
        ];
        $ids = $candidates->filter(function ($candidate) use ($ticket, $context, $manager) {
            if (Gate::forUser($candidate)->denies('service-request-tickets')) return false;
            $effective = $candidate->role === User::ROLE_STAFF ? $manager : $candidate;
            return $effective && $this->checkAccess($ticket, $candidate, [...$context, 'manager' => $effective]);
        })->pluck('id')->all();
        return ['recipient_ids' => $ids, 'management_user_id' => $manager?->id];
    }

    public function replyExcerpt(TicketMsg $message, $group = null): string
    {
        if ($group && $group->count() > 1) {
            $caption = $group->first(fn ($part) => !$this->attachmentPath($part));
            $files = $group->filter(fn ($part) => $this->attachmentPath($part));
            $summary = $files->count().' attachment'.($files->count() === 1 ? '' : 's');
            return ($caption ? $this->replyExcerpt($caption) : '').($caption && $files->isNotEmpty() ? ' · ' : '')
                .($files->isNotEmpty() ? $summary : '');
        }
        $path = $this->attachmentPath($message);
        if ($path) return strtoupper(pathinfo($path, PATHINFO_EXTENSION)).' attachment';
        $text = preg_replace('/\s+/u', ' ', trim($message->message)) ?? '';
        return mb_strlen($text) > 180 ? mb_substr($text, 0, 180).'…' : $text;
    }

    public function append(Ticket $ticket, array $items, array &$uploaded, User $sender, bool $newTicket = false, ?string $replyToId = null): void
    {
        $groupId = (string) \Illuminate\Support\Str::uuid();
        $messageIds = [];
        $managerId = collect($items)->contains(fn ($item) => $item['type'] === 'file')
            ? $this->attachmentManagerId(User::findOrFail($ticket->sender_id), $ticket->lease, $ticket) : null;
        foreach ($items as $item) {
            $message = $item['text'] ?? '';
            if ($item['type'] === 'file') {
                $message = in_array($item['extension'], ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)
                    ? app(TicketImageProcessor::class)->upload($item['file'], $managerId)
                    : app(FileService::class)->upload($item['file'], $managerId, 'tenant_ticket');
                if (!$message) {
                    throw new \RuntimeException('Unable to store the attachment.');
                }
                $uploaded[] = $message;
            }
            $messageIds[] = $ticket->messages()->create(['sender_type' => $sender->role, 'message' => $message, 'group_id' => $groupId, 'reply_to_id' => $replyToId])->id;
        }
        if ($items) app(NotificationService::class)->ticketMessageSent($ticket, $sender, $newTicket, $items, $messageIds);
    }
}
