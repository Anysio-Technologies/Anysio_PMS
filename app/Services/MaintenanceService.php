<?php
namespace App\Services;

use App\Models\{FeeType, Invoice, Lease, Maintenance, MaintenanceAttachment, MaintenanceEvent, Staff, Ticket, TicketMsg, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Gate, Schema, Storage};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

class MaintenanceService
{
    public function __construct(private TenantCustomerService $chat) {}

    public function ready(): bool
    {
        return Schema::hasColumn('maintenance', 'source_type') && Schema::hasColumn('maintenance', 'qty')
            && Schema::hasColumn('maintenance', 'assigned_staff_id') && Schema::hasColumn('maintenance', 'leasable_id')
            && Schema::hasColumn('maintenance', 'customer_type') && Schema::hasColumn('maintenance', 'charge_cents')
            && Schema::hasColumn('invoice_items', 'unit_price');
    }

    public function authorizeTicket(Ticket $ticket, string $action): void
    {
        Gate::authorize('maintenance.'.$action);
        abort_if(Gate::allows('is-tenant'), 403);
        abort_unless($this->chat->canAccess($ticket, Auth::user(), 'maintenance.tab'), 403);
    }

    public function authorize(Maintenance $order, string $action = 'view'): void
    {
        // The system admin can check any account's jobs; every other action stays with the account itself.
        if ($action === 'view' && Gate::allows('super-admin')) {
            Gate::authorize('maintenance.view');
            abort_unless(in_array($order->source_type, ['manual', 'refund'], true) || $order->ticket, 404);
            return;
        }
        if (in_array($order->source_type, ['manual', 'refund'], true)) {
            Gate::authorize('maintenance.'.$action);
            abort_unless(!$order->ticket_id && $order->management_user_id === $this->managementAccount()->id, 403);
            return;
        }
        abort_unless($order->source_type === 'customer_service' && $order->ticket, 404);
        $this->authorizeTicket($order->ticket, $action);
    }

    public function location(Ticket $ticket): string
    {
        return $this->leaseLocation($ticket->lease);
    }

    private function leaseLocation(?Lease $lease): string
    {
        return $lease?->leasable ? app(MaintenanceLeasableService::class)->location($lease->leasable) : '';
    }

    public function creationReason(Ticket $ticket): ?string
    {
        if ($this->chat->isClosed($ticket)) {
            return 'This conversation is completed or closed and is read-only.';
        }
        if ($this->ready() && $ticket->maintenanceOrder()->exists()) {
            return 'This conversation already has a maintenance work order. Manage the existing work order.';
        }
        if (!$ticket->lease_id || !$ticket->lease || $ticket->lease->tenant?->user_id !== $ticket->sender_id
            || !$ticket->lease->leasable || !app(LeaseManagementResolver::class)->resolve($ticket->lease)) {
            return 'This conversation has no unambiguous recorded lease/management source. Confirm the historical source before creating maintenance.';
        }
        return null;
    }

    public function capabilities(Ticket $ticket): array
    {
        if (Gate::allows('is-tenant') || !Gate::allows('maintenance.tab') || !Gate::allows('maintenance.create') || !$this->ready() || $this->chat->isClosed($ticket)) return [];
        if ($ticket->maintenanceOrder()->exists()) return [];
        return ['create_url' => route('admin.maintenance.work-orders.store', $ticket),
            'context_url' => route('admin.maintenance.work-orders.context', $ticket),
            'reason' => $this->creationReason($ticket)];
    }

    /** The jobs of the signed-in account, or of the management account the system admin chose to check. */
    public function visibleOrders(?User $account = null)
    {
        Gate::authorize('maintenance.view');
        if ($account) Gate::authorize('super-admin');
        $manager = $account ?? $this->managementAccount();
        $tickets = ($account ? $this->chat->ticketsManagedBy($account) : $this->chat->visibleTickets(Auth::user(), 'maintenance.tab'))->select('tickets.id');
        return Maintenance::where(fn ($query) => $query
            ->where(fn ($query) => $query->where('source_type', 'customer_service')->whereIn('ticket_id', $tickets))
            ->orWhere(fn ($query) => $query->whereIn('source_type', ['manual', 'refund'])->where('management_user_id', $manager->id)));
    }

    /** Management accounts the system admin can check. Empty for everyone else. */
    public function reviewableAccounts(): \Illuminate\Support\Collection
    {
        return Gate::allows('super-admin') ? $this->managementAccounts()->orderBy('name')->get(['id', 'name', 'email']) : collect();
    }

    /** The account the system admin chose to check; null means the signed-in account. Other users can't choose one. */
    public function reviewedAccount(Request $request): ?User
    {
        if (!Gate::allows('super-admin')) return null;
        $id = $request->validate(['management_user_id' => ['nullable', 'ulid']])['management_user_id'] ?? null;

        return $id ? $this->managementAccounts()->findOrFail($id) : null;
    }

    /** The system admin is looking at another account's job, so it can only be viewed. */
    public function isReviewing(Maintenance $order): bool
    {
        if (!Gate::allows('super-admin')) return false;

        return $order->source_type === 'customer_service'
            ? !$order->ticket || !$this->chat->canAccess($order->ticket, Auth::user(), 'maintenance.tab')
            : $order->management_user_id !== $this->managementAccount()->id;
    }

    /** The management account a job belongs to, when it can be chosen on the Maintenance page. */
    public function accountOf(Maintenance $order): ?User
    {
        return $this->managementAccounts()->find($order->management_user_id);
    }

    private function managementAccounts(): \Illuminate\Database\Eloquent\Builder
    {
        return User::whereIn('role', [User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN]);
    }

    private function managementAccount(): User
    {
        $manager = get_effective_user();
        abort_unless($manager instanceof User && in_array($manager->role, [User::ROLE_ADMIN, User::ROLE_AGENT_ADMIN, User::ROLE_OWNER_ADMIN], true), 403);

        return $manager;
    }

    /**
     * Leases that can pay for a job: the job's own lease, otherwise every lease on the same place, a parent
     * or a child of it that was running on the day the job was reported. Cancelled leases never pay.
     */
    public function chargeableLeases(Maintenance $order): \Illuminate\Support\Collection
    {
        if ($order->isOutsider()) return collect();
        $query = Lease::query()->with(['tenant.user', 'leasable'])->whereRaw('LOWER(status) != ?', ['cancelled']);
        if ($order->lease_id) {
            $leases = $query->whereKey($order->lease_id)->get();
        } else {
            $places = $this->relatedPlaces($order->leasable);
            if (!$places) return collect();
            $day = ($order->created_at ?? now())->timezone('Asia/Kuala_Lumpur')->toDateString();
            $leases = $query->where(function ($query) use ($places) {
                foreach ($places as $type => $ids) $query->orWhere(fn ($query) => $query->where('leasable_type', $type)->whereIn('leasable_id', $ids));
            })->whereDate('start_date', '<=', $day)
                ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', $day))
                ->orderBy('start_date')->get();
        }
        $resolver = app(LeaseManagementResolver::class);

        return $leases->filter(fn (Lease $lease) => $resolver->resolve($lease)?->id === $order->management_user_id)->values();
    }

    /** The place itself, its parents and its children, grouped by morph class. */
    private function relatedPlaces(?\Illuminate\Database\Eloquent\Model $place): array
    {
        $places = match (true) {
            $place instanceof \App\Models\Room => [$place, $place->unit, $place->unit?->property],
            $place instanceof \App\Models\Unit => [$place, $place->property, ...$place->rooms],
            $place instanceof \App\Models\Property => [$place, ...$place->units, ...$place->rooms],
            default => [],
        };
        $grouped = [];
        foreach (array_filter($places) as $item) $grouped[$item->getMorphClass()][] = $item->id;

        return $grouped;
    }

    /** What the Complete window needs to charge a tenant. */
    public function chargeOptions(Maintenance $order): array
    {
        $leases = $order->source_type === 'refund' ? collect() : $this->chargeableLeases($order);

        return [
            'leases' => $leases->map(fn (Lease $lease) => ['value' => $lease->id, 'label' => $this->leaseLabel($lease)])->all(),
            'checked_out' => $leases->filter(fn (Lease $lease) => app(RefundService::class)->hasCompletedRefund($lease))->pluck('id')->all(),
            // Starts at the job's cost; jobs saved before cost was recorded fall back to the item's sale price x quantity.
            'amount' => $this->money((int) $order->cost > 0 ? (int) $order->cost
                : (int) ($order->fee_type_id ? FeeType::whereKey($order->fee_type_id)->value('sell_price') : 0) * (int) ($order->qty ?? 1)),
            'can_invoice' => Gate::allows('super-admin') || Gate::allows('leases.add manual invoice'),
            'owner' => $this->ownerChargeInfo($order),
            'reported_on' => ($order->created_at ?? now())->timezone('Asia/Kuala_Lumpur')->format('d/m/Y'),
        ];
    }

    private function leaseLabel(Lease $lease): string
    {
        return ($lease->tenant?->user?->name ?? 'Tenant').' · '.($lease->leasable?->display_name ?? 'Not recorded')
            .' · '.($lease->start_date?->format('d/m/Y') ?? 'Not recorded').' to '.($lease->end_date?->format('d/m/Y') ?? 'Not recorded');
    }

    /** Who an Owner charge bills: the place's owner, or why there is none to bill. */
    private function ownerChargeInfo(Maintenance $order): array
    {
        $owner = $order->leasable ? app(OwnerBillingService::class)->payerFor($order->leasable) : null;
        $error = match (true) {
            !$owner => 'This property, unit or room has no owner recorded, so no owner invoice can be created. Add the owner first, or enter 0.',
            $owner->id === $this->managementAccount()->id => 'This place is owned by your own account, so there is no owner to bill. Enter 0.',
            default => null,
        };

        return ['user' => $error ? null : $owner, 'name' => $owner?->name, 'error' => $error];
    }

    /** Creating an invoice needs the invoice permission and an item from the account's own fee types. */
    private function assertCanInvoice(Maintenance $order, string $field = 'charge_amount'): void
    {
        if (!Gate::allows('super-admin') && !Gate::allows('leases.add manual invoice')) {
            throw ValidationException::withMessages([$field => 'You have no permission to create invoices. Ask a manager to create the invoice.']);
        }
        $this->assertBillableItem($order, $field);
    }

    /** Only items from the account's own fee types can be put on an invoice. */
    private function assertBillableItem(Maintenance $order, string $field = 'charge_amount'): void
    {
        $manager = $this->managementAccount();
        $billable = $order->fee_type_id && FeeType::whereKey($order->fee_type_id)
            ->where(fn ($query) => $query->where('user_id', $manager->id)->orWhere('is_system', true))->exists();
        if (!$billable) {
            throw ValidationException::withMessages([$field => 'Job '.$order->maintenance_number.' has no item from your own Fee Types, so it cannot be invoiced. Enter 0.']);
        }
    }

    /** Checks an owner charge before anything is saved, so a refused charge changes nothing. */
    private function ownerCharge(Maintenance $order, array $data, bool $invoicing): array
    {
        $cents = $this->cents((string) ($data['charge_amount'] ?? '0'));
        $info = $this->ownerChargeInfo($order);
        if ($cents > 0) {
            if ($info['error']) throw ValidationException::withMessages(['charge_amount' => $info['error']]);
            $invoicing ? $this->assertCanInvoice($order) : $this->assertBillableItem($order);
        }

        return ['payer' => 'owner', 'owner' => $info['user'], 'lease' => null, 'cents' => $cents];
    }

    /** Checks a tenant charge before anything is saved, so a refused charge leaves the job maintaining. */
    private function tenantCharge(Maintenance $order, array $data, bool $invoicing): array
    {
        $leases = $this->chargeableLeases($order);
        if ($leases->isEmpty()) {
            throw ValidationException::withMessages(['paid_by' => 'No lease was running on this property, unit or room on '
                .($order->created_at ?? now())->timezone('Asia/Kuala_Lumpur')->format('d/m/Y').', the day this job was reported. Choose Owner instead.']);
        }
        $lease = filled($data['charged_lease_id'] ?? null) ? $leases->firstWhere('id', $data['charged_lease_id'])
            : ($leases->count() === 1 ? $leases->first() : null);
        if (!$lease) throw ValidationException::withMessages(['charged_lease_id' => 'Select the lease that pays for this job.']);
        $cents = $this->cents((string) $data['charge_amount']);
        if ($cents > 0) {
            $invoicing ? $this->assertCanInvoice($order) : $this->assertBillableItem($order);
            if ($invoicing) $this->assertCanBillLease($lease);
        }

        return ['payer' => 'tenant', 'lease' => $lease, 'cents' => $cents];
    }

    /** A checked-out tenant can only be billed with a post-refund adjustment, which needs its own permission. */
    private function assertCanBillLease(Lease $lease, string $field = 'charge_amount'): void
    {
        if (app(RefundService::class)->hasCompletedRefund($lease) && !Gate::allows('super-admin') && !Gate::allows('leases.create refund adjustment')) {
            throw ValidationException::withMessages([$field => 'This tenant has already checked out. You have no permission to create a post-refund adjustment.']);
        }
    }

    /**
     * Bills one or more jobs of the same payer on one invoice, one line per job (each line keeps its job's link).
     * Tenants get a normal manual lease invoice (numbering, wallet use, checkout rules); owners an owner invoice for the place.
     */
    private function raiseInvoice(\Illuminate\Support\Collection $orders, string $payer, ?Lease $lease = null, ?User $owner = null, ?string $remarks = null): Invoice
    {
        $manager = $this->managementAccount();
        $numbers = $orders->pluck('maintenance_number')->implode(', ');
        $line = fn (Maintenance $order) => ['fee_type_id' => $order->fee_type_id, 'maintenance_id' => $order->id,
            'description' => $order->maintenance_number.' '.$order->title.' x '.($order->qty ?? 1)] + $this->billedQuantity($order);
        $remarks = trim((string) $remarks);
        $preparedBy = Auth::user()?->name;
        if ($payer === 'owner') {
            $billing = app(OwnerBillingService::class);
            $place = $orders->first()->leasable;

            return $billing->createInvoice($manager, $place, $owner,
                $orders->map(fn (Maintenance $order) => $line($order) + ['amount' => (int) $order->charge_cents])->values()->all(),
                'maintenance', today(), $remarks !== '' ? $remarks : 'Maintenance '.$numbers.' for '.$billing->placeLabel($place),
                extra: ['prepared_by' => $preparedBy]);
        }
        $afterCheckout = app(RefundService::class)->hasCompletedRefund($lease);
        $dueDays = SettingService::dueDateDays(app(SettingService::class)->getEffectiveSettings($manager));

        return app(InvoiceService::class)->createManualInvoice($lease, [
            'items' => $orders->map(fn (Maintenance $order) => $line($order) + ['amount' => $order->charge_cents / 100])->values()->all(),
            'period' => today()->toDateString(),
            'due_date' => today()->addDays($dueDays)->toDateString(),
            'type' => 'maintenance',
            'remarks' => $remarks !== '' ? $remarks : 'Maintenance '.$numbers,
            'prepared_by' => $preparedBy,
            'post_refund_adjustment' => $afterCheckout,
            'adjustment_reason' => $afterCheckout ? 'Maintenance '.$numbers.' completed after checkout' : null,
        ], $manager);
    }

    /**
     * Quantity and unit price of a job's invoice line. A charge that does not divide evenly
     * is billed as one, so quantity x price always equals the amount.
     *
     * @return array{qty: int, unit_price: int}
     */
    private function billedQuantity(Maintenance $order): array
    {
        $cents = (int) $order->charge_cents;
        $qty = max(1, (int) ($order->qty ?? 1));

        return $cents % $qty === 0 ? ['qty' => $qty, 'unit_price' => intdiv($cents, $qty)] : ['qty' => 1, 'unit_price' => $cents];
    }

    /** The remark printed on the invoice; left empty, the invoice prints the job numbers. */
    private function remarkRules(): array
    {
        return ['invoice_remarks' => ['nullable', 'string', 'max:255']];
    }

    /**
     * Create Invoice on the list: one invoice for the ticked completed jobs, which must all bill the same payer
     * (one tenant lease, or one place's owner). Each job records the invoice in its activity.
     */
    public function invoiceJobs(Request $request): Invoice
    {
        abort_unless($this->ready(), 503, 'Maintenance database upgrade is required.');
        Gate::authorize('maintenance.complete');
        $data = $request->validate([
            'request_key' => ['required', 'uuid'],
            'maintenance_ids' => ['required', 'array', 'min:1', 'max:50'],
            'maintenance_ids.*' => ['required', 'string', 'size:26', 'distinct'],
        ] + $this->remarkRules(), ['maintenance_ids.required' => 'Tick at least one job to invoice.', 'maintenance_ids.max' => 'Invoice at most 50 jobs at a time.']);
        $manager = $this->managementAccount();
        $ids = array_values($data['maintenance_ids']);
        $remarks = $data['invoice_remarks'] ?? null;
        $hash = hash('sha256', json_encode(['invoice', collect($ids)->sort()->values()->all(), ...(filled($remarks) ? [$remarks] : [])]));

        return DB::transaction(function () use ($ids, $data, $hash, $manager, $remarks) {
            User::whereKey($manager->id)->lockForUpdate()->firstOrFail();
            // A retried click returns the invoice it already created.
            $previous = MaintenanceEvent::where('request_key', $data['request_key'])->where('action', 'invoice')->first();
            if ($previous) {
                abort_unless($previous->payload_hash === $hash && $previous->actor_id === Auth::id(), 409, 'This request key was used for different input. Refresh and try again.');
                return Maintenance::findOrFail($previous->maintenance_id)->invoice;
            }
            $orders = $this->visibleOrders()->whereKey($ids)->lockForUpdate()->orderBy('maintenance_number')->get();
            abort_unless($orders->count() === count($ids), 404, 'Some of the ticked jobs were not found. Refresh the list and try again.');
            foreach ($orders as $order) {
                $this->authorize($order, 'complete');
                if (!$order->canBeInvoiced()) {
                    throw ValidationException::withMessages(['maintenance_ids' => 'Job '.$order->maintenance_number
                        .' cannot be invoiced: it must be completed, have a charge more than RM 0 for the tenant or owner, and have no invoice (or only voided ones). Use Create Invoice on the job to set who pays and the amount.']);
                }
                $this->assertCanInvoice($order, 'maintenance_ids');
            }
            if ($orders->map->billKey()->unique()->count() > 1) {
                throw ValidationException::withMessages(['maintenance_ids' => 'The ticked jobs are paid by different people. One invoice can only bill one tenant lease, or the owner of one place.']);
            }
            $first = $orders->first();
            $lease = null; $owner = null;
            if ($first->paid_by === 'tenant') {
                $lease = Lease::findOrFail($first->charged_lease_id);
                if (!$this->chargeableLeases($first)->contains('id', $lease->id)) {
                    throw ValidationException::withMessages(['maintenance_ids' => 'The lease chosen for job '.$first->maintenance_number.' can no longer pay for it. Use Create Invoice on the job to choose again.']);
                }
                $this->assertCanBillLease($lease, 'maintenance_ids');
            } else {
                $info = $this->ownerChargeInfo($first);
                if ($info['error']) throw ValidationException::withMessages(['maintenance_ids' => $info['error']]);
                $owner = $info['user'];
            }
            $invoice = $this->raiseInvoice($orders, $first->paid_by, $lease, $owner, $remarks);
            foreach ($orders as $order) {
                $order->version++;
                $order->save();
                MaintenanceEvent::create(['maintenance_id' => $order->id, 'ticket_id' => $order->ticket_id,
                    'request_key' => $data['request_key'], 'payload_hash' => $hash, 'action' => 'invoice', 'actor_id' => Auth::id(),
                    'changes' => ['invoice' => ['from' => null, 'to' => $invoice->invoice_no]]]);
            }

            return $invoice;
        });
    }

    /** Invoices a check-out job's cost to the tenant straight away, so the refund deducts it from the deposit. */
    private function chargeCheckoutJob(Maintenance $order, Lease $lease, ?FeeType $feeType, ?string $remarks = null): array
    {
        $cents = (int) $order->cost;
        $order->forceFill(['paid_by' => 'tenant', 'charge_cents' => $cents, 'charged_lease_id' => $lease->id])->save();
        if ($cents <= 0) return ['charge' => ['from' => null, 'to' => 'RM 0.00']];
        if (!Gate::allows('super-admin') && !Gate::allows('leases.add manual invoice')) {
            throw ValidationException::withMessages(['unit_price' => 'You have no permission to create invoices. Enter a price of 0, or ask a manager to add this job.']);
        }
        $manager = $this->managementAccount();
        if (!$feeType || (!$feeType->is_system && (string) $feeType->user_id !== (string) $manager->id)) {
            throw ValidationException::withMessages(['fee_type_id' => 'Only items from your own Fee Types can be charged to the tenant. Choose another item.']);
        }

        $invoice = $this->raiseInvoice(collect([$order]), 'tenant', $lease, remarks: $remarks);

        return ['charge' => ['from' => null, 'to' => 'RM '.number_format($cents / 100, 2)], 'invoice' => ['from' => null, 'to' => $invoice->invoice_no]];
    }

    /** Jobs charged to this lease from the Check Out window, for the refund settlement. */
    public function checkoutJobs(Lease $lease): array
    {
        if (!$this->ready()) return [];

        return Maintenance::with('invoice')->where('source_type', 'refund')
            ->where(fn ($query) => $query->where('charged_lease_id', $lease->id)->orWhere('lease_id', $lease->id))
            ->latest('created_at')->get()
            ->map(fn (Maintenance $order) => [
                'id' => $order->id,
                'number' => $order->maintenance_number,
                'title' => $order->title,
                'qty' => (int) ($order->qty ?? 1),
                'charge' => $this->money((int) ($order->charge_cents ?? $order->cost)),
                'status' => ucfirst((string) $order->status),
                'invoice_no' => $order->invoice?->invoice_no,
                'invoice_id' => $order->invoice?->id,
                'invoice_status' => $order->invoice ? ucfirst((string) $order->invoice->status) : null,
                // What the refund still takes from the deposit for this job (its unpaid invoice balance).
                'deduction' => $this->money($order->invoice && !in_array(strtolower((string) $order->invoice->status), ['paid', 'void'], true)
                    ? (int) ($order->invoice->amount_balance ?? $order->invoice->total_amount ?? 0) : 0),
                'url' => route('admin.maintenance.work-orders.show', $order),
            ])->all();
    }

    private function outsiderRules(): array
    {
        return ['customer_name' => ['required', 'string', 'max:255'], 'customer_phone' => ['required', 'string', 'regex:/^[0-9]+$/', 'max:20'],
            'customer_address' => ['required', 'string', 'max:1000']];
    }

    public function itemOptions(): array
    {
        $manager = $this->managementAccount();
        return app(SettingService::class)->filterActiveFeeTypes($this->itemQuery($manager)->orderBy('name')->get(), $manager->id)
            ->map(fn ($item) => ['value' => $item->id, 'label' => $item->name, 'price' => $this->money($item->sell_price)])->values()->all();
    }

    /** Cents to the "0.00" text the price inputs use; null stays empty. */
    public function money(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    }

    /** "12.50" to 1250 without float rounding. */
    private function cents(string $amount): int
    {
        [$ringgit, $sen] = array_pad(explode('.', $amount, 2), 2, '0');
        return (int) $ringgit * 100 + (int) str_pad(substr($sen, 0, 2), 2, '0');
    }

    public function staffOptions(): array
    {
        Gate::authorize('maintenance.assign');

        return $this->assignableStaff($this->managementAccount())->with('user')->get()
            ->sortBy(fn ($staff) => $staff->user->name, SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn ($staff) => ['value' => $staff->id, 'label' => $this->staffLabel($staff->user->name, $staff->role, $staff->user->email)])->values()->all();
    }

    /** One label for the assignment list and newly added staff, so the role always shows beside the name. */
    public function staffLabel(string $name, ?string $role, string $email): string
    {
        return $name.(filled($role) ? ' ('.$role.')' : '').' - '.$email;
    }

    private function assignableStaff(User $manager)
    {
        return Staff::whereHas('user_management', fn ($query) => $query->where('user_id', $manager->id))
            ->whereIn('is_active', ['1', 'active'])
            ->whereHas('user', fn ($query) => $query->where('role', User::ROLE_STAFF)->where('status', 'active'));
    }

    private function itemQuery(User $manager)
    {
        // Match the lease refund catalog: shared items plus this management account's items.
        return FeeType::visibleToActor()->where('category', 'item')->active()->where(function ($query) use ($manager) {
            $query->where('is_system', true)->orWhere('user_id', $manager->id);
            if ($manager->role === User::ROLE_AGENT_ADMIN) {
                $query->orWhereIn('user_id', \App\Models\Owners::where('agent_id', $manager->id)->select('user_id'));
            }
        });
    }

    public function manualLeasables(): array
    {
        Gate::authorize('maintenance.create');
        return app(MaintenanceLeasableService::class)->options($this->managementAccount());
    }

    /**
     * $checkoutLease: a job raised from the Check Out window. It is for the lease's place, and its
     * cost is invoiced to the tenant at once, so the refund deducts it from the deposit.
     */
    public function execute(Request $request, ?Ticket $ticket, string $action, ?Maintenance $order = null, ?Lease $checkoutLease = null): Maintenance
    {
        abort_unless($this->ready(), 503, 'Maintenance database upgrade is required.');
        // Charging again after a void is part of completing the job, so it needs the same permission.
        $ability = $action === 'recharge' ? 'complete' : $action;
        if ($ticket) $this->authorizeTicket($ticket, $ability);
        elseif ($order) $this->authorize($order, $ability);
        else Gate::authorize('maintenance.'.$ability);
        $manager = $this->managementAccount();
        if ($checkoutLease) {
            abort_unless($action === 'create' && !$ticket, 404);
            abort_unless(app(LeaseManagementResolver::class)->resolve($checkoutLease)?->id === $manager->id, 403);
            app(RefundService::class)->assertCheckoutOpen($checkoutLease, 'maintenance', 'Add the job from Maintenance instead.');
        }
        $lockManagerId = $order?->management_user_id
            ?? ($ticket?->lease ? app(LeaseManagementResolver::class)->resolve($ticket->lease)?->id : null)
            ?? $manager->id;
        $rules = ['request_key' => ['required', 'uuid']];
        if (in_array($action, ['create', 'edit'], true)) {
            $rules += ['title' => ['required_without:fee_type_id', 'nullable', 'string', 'max:255'], 'desc' => ['required', 'string', 'max:20000'],
                'location_detail' => ['required', 'string', 'max:255'],
                'fee_type_id' => ['nullable', 'string', Rule::in($action === 'create' && $request->filled('fee_type_id') ? array_column($this->itemOptions(), 'value') : [])],
                'qty' => ['sometimes', 'integer', 'min:1', 'max:4294967295'],
                'unit_price' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/']];
        }
        $outsider = $action === 'create' ? !$ticket && !$checkoutLease && $request->input('customer_type') === Maintenance::CUSTOMER_OUTSIDER : (bool) $order?->isOutsider();
        if ($action === 'create') {
            $rules += ['source_message_ids' => [$ticket ? 'nullable' : 'prohibited', 'array', 'max:10'], 'source_message_ids.*' => ['string', 'size:26', 'distinct']];
            if ($ticket) $rules += ['customer_type' => ['prohibited']];
            elseif ($checkoutLease) {
                // The place comes from the lease; staff pick the item, quantity and price.
                $rules += ['customer_type' => ['prohibited'], 'lease_id' => ['prohibited'], 'ticket_id' => ['prohibited'],
                    'leasable_type' => ['prohibited'], 'leasable_id' => ['prohibited'],
                    'customer_name' => ['prohibited'], 'customer_phone' => ['prohibited'], 'customer_address' => ['prohibited']];
                $rules['fee_type_id'][0] = 'required'; $rules['qty'][0] = 'required';
                $rules['location_detail'] = ['nullable', 'string', 'max:255'];
            } else {
                $rules += ['customer_type' => ['nullable', Rule::in(array_keys(Maintenance::CUSTOMER_TYPES))],
                    'lease_id' => ['prohibited'], 'ticket_id' => ['prohibited']];
                // Outsider jobs are for places the account does not manage, so they carry the customer's contact and address instead.
                $rules += $outsider
                    ? ['leasable_type' => ['prohibited'], 'leasable_id' => ['prohibited']] + $this->outsiderRules()
                    : ['leasable_type' => ['required', Rule::in(array_keys(MaintenanceLeasableService::TYPES))], 'leasable_id' => ['required', 'ulid'],
                        'customer_name' => ['prohibited'], 'customer_phone' => ['prohibited'], 'customer_address' => ['prohibited']];
                $rules['fee_type_id'][0] = 'required'; $rules['qty'][0] = 'required';
            }
        }
        if ($action === 'edit') {
            $rules += ['remove_attachment_ids' => ['nullable', 'array', 'max:'.config('customer_service.max_files')],
                'remove_attachment_ids.*' => ['required', 'ulid', 'distinct']];
            $rules['title'] = ['sometimes', 'string', Rule::in([$order->title])];
            $rules['fee_type_id'] = ['sometimes', Rule::in([$order->fee_type_id])];
            if ($order->source_type === 'refund') $rules['location_detail'] = ['nullable', 'string', 'max:255'];
            if ($outsider) $rules += $this->outsiderRules();
        }
        if ($action !== 'create') $rules += ['version' => ['required', 'integer', 'min:0']];
        // Only the actions that create an invoice take its remark.
        if ($action === 'recharge' || $checkoutLease) $rules += $this->remarkRules();
        if ($action === 'assign') $rules += ['assigned_staff_id' => ['required', 'ulid']];
        $settlesPayer = in_array($action, ['complete', 'recharge'], true);
        // Tenant and Owner payers are invoiced; outsider jobs and check-out jobs are not charged here.
        $chargesPayer = $settlesPayer && in_array($request->input('paid_by'), ['tenant', 'owner'], true) && $order->source_type !== 'refund';
        if ($settlesPayer) $rules += ['paid_by' => ['required', Rule::in(array_keys($order->payerOptions()))]];
        // A tenant charge always states its amount; an owner charge left out means no owner invoice.
        if ($chargesPayer) $rules += ['charge_amount' => [$request->input('paid_by') === 'owner' ? 'nullable' : 'required', 'string', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'charged_lease_id' => ['nullable', 'string', 'size:26']];
        $data = $request->validate($rules);
        if ($checkoutLease && trim((string) ($data['location_detail'] ?? '')) === '') unset($data['location_detail']);
        foreach (['title', 'desc', 'location_detail', 'contractor_name', 'customer_name', 'customer_phone', 'customer_address'] as $field) {
            if (isset($data[$field]) && trim($data[$field]) === '') throw ValidationException::withMessages([$field => 'Enter a non-empty value.']);
        }
        // Complete only records who pays and the amount; Create Invoice (one job, or several ticked on the list) bills it.
        $invoicing = $action === 'recharge';
        $charge = !$chargesPayer ? null : ($data['paid_by'] === 'owner' ? $this->ownerCharge($order, $data, $invoicing) : $this->tenantCharge($order, $data, $invoicing));
        $items = in_array($action, ['assign', 'recharge'], true) ? [] : $this->chat->validateEvidence($request);
        if (count($items) + count($data['source_message_ids'] ?? []) > config('customer_service.max_files')) {
            throw ValidationException::withMessages(['attachments' => 'Select at most 10 evidence files in total.']);
        }
        $hash = hash('sha256', json_encode([$action, $order?->id, $data,
            array_map(fn ($i) => [$i['file']->getClientOriginalName(), hash_file('sha256', $i['file']->getRealPath())], $items)]));
        $uploaded = [];
        try {
            // Serialize availability updates for the owning account, including platform-admin actions.
            return DB::transaction(function () use ($ticket, $order, $action, $ability, $invoicing, $data, $hash, $items, $manager, $lockManagerId, $outsider, $charge, $checkoutLease, &$uploaded) {
                User::whereKey($lockManagerId)->lockForUpdate()->firstOrFail();
                if ($ticket) {
                    $ticket = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
                    $this->authorizeTicket($ticket, $ability);
                    $previous = MaintenanceEvent::where('ticket_id', $ticket->id)->where('request_key', $data['request_key'])->first();
                } else {
                    User::whereKey($manager->id)->lockForUpdate()->firstOrFail();
                    abort_unless($this->managementAccount()->id === $manager->id, 403);
                    if ($action === 'create') {
                        $previousOrder = Maintenance::where('management_user_id', $manager->id)->where('manual_request_key', $data['request_key'])->first();
                        if ($previousOrder) {
                            abort_unless($previousOrder->manual_payload_hash === $hash && $previousOrder->created_by === Auth::id(), 409, 'This request key was used for different input. Refresh and confirm again.');
                            return $previousOrder;
                        }
                        $previous = null;
                    } else {
                        $previous = MaintenanceEvent::where('maintenance_id', $order->id)->where('request_key', $data['request_key'])->first();
                    }
                }
                if ($previous) {
                    abort_unless($previous->payload_hash === $hash && $previous->actor_id === Auth::id(), 409, 'This request key was used for different input. Refresh and confirm again.');
                    return Maintenance::findOrFail($previous->maintenance_id);
                }
                $feeType = null;
                if ($action === 'create' && !empty($data['fee_type_id'])) {
                    $feeType = $this->itemQuery($manager)->whereKey($data['fee_type_id'])->lockForUpdate()->first();
                    if (!$feeType) throw ValidationException::withMessages(['fee_type_id' => 'The selected maintenance item is no longer available.']);
                    $data['title'] = $feeType->name;
                }
                if ($action === 'create') {
                    if ($ticket) {
                        if ($reason = $this->creationReason($ticket)) throw ValidationException::withMessages(['ticket' => $reason]);
                        $lease = $ticket->lease;
                        $orderManager = app(LeaseManagementResolver::class)->resolve($lease);
                        $leasable = $lease->leasable;
                    } elseif ($checkoutLease) {
                        $lease = Lease::whereKey($checkoutLease->id)->lockForUpdate()->firstOrFail();
                        app(RefundService::class)->assertCheckoutOpen($lease, 'maintenance', 'Add the job from Maintenance instead.');
                        $leasable = $lease->leasable;
                        abort_unless($leasable, 409, 'This lease has no property, unit or room.');
                        $orderManager = $manager;
                    } else {
                        $lease = null;
                        $leasable = $outsider ? null : app(MaintenanceLeasableService::class)->selected($data['leasable_type'], $data['leasable_id'], $manager);
                        $orderManager = $manager;
                    }
                    $id = (string) Str::ulid();
                    do {
                        $number = app(DocumentSequenceService::class)->generateMaintenanceNumber($orderManager);
                    } while (Maintenance::withTrashed()->where('management_user_id', $orderManager->id)->where('maintenance_number', $number)->exists());
                    $order = Maintenance::create([
                        'id' => $id, 'maintenance_number' => $number, 'source_type' => $ticket ? 'customer_service' : ($checkoutLease ? 'refund' : 'manual'),
                        'refund_id' => $checkoutLease ? $lease->openRefunds()->latest('created_at')->value('id') : null,
                        'ticket_id' => $ticket?->id, 'lease_id' => $lease?->id, 'management_user_id' => $orderManager->id,
                        'leasable_type' => $leasable?->getMorphClass(), 'leasable_id' => $leasable?->id,
                        'customer_type' => $outsider ? Maintenance::CUSTOMER_OUTSIDER : Maintenance::CUSTOMER_MANAGED,
                        'customer_name' => $outsider ? trim($data['customer_name']) : null,
                        'customer_phone' => $outsider ? trim($data['customer_phone']) : null,
                        'fee_type_id' => $feeType?->id, 'qty' => $data['qty'] ?? 1,
                        'manual_request_key' => $ticket ? null : $data['request_key'], 'manual_payload_hash' => $ticket ? null : $hash,
                        'location_snapshot' => $outsider ? trim($data['customer_address']) : app(MaintenanceLeasableService::class)->location($leasable),
                        'location_detail' => isset($data['location_detail']) ? trim($data['location_detail']) : null,
                        'title' => trim($data['title']), 'desc' => trim($data['desc']), 'status' => 'pending',
                        'created_by' => Auth::id(), 'version' => 1,
                        // cost = price x quantity; the price starts at the item's sale price when left empty.
                        'cost' => (filled($data['unit_price'] ?? null) ? $this->cents($data['unit_price']) : (int) $feeType?->sell_price) * (int) ($data['qty'] ?? 1),
                        'paid_by' => 'N/A',
                    ]);
                    if ($ticket) $ticket->update(['category' => 'maintenance']);
                    $changes = ['status' => ['from' => null, 'to' => 'pending']];
                    if ($checkoutLease) $changes += $this->chargeCheckoutJob($order, $lease, $feeType, $data['invoice_remarks'] ?? null);
                    $this->saveEvidence($order, $ticket, 'before', $items, $data['source_message_ids'] ?? [], $uploaded);
                } else {
                    $order = Maintenance::whereKey($order->id)->lockForUpdate()->firstOrFail();
                    $this->authorize($order, $ability);
                    abort_unless($order->ticket_id === $ticket?->id, 404);
                    abort_unless($order->version === (int) $data['version'], 409, 'This work order changed. Refresh its details before confirming.');
                    $from = $order->status;
                    if ($action === 'assign') {
                        abort_unless(in_array($from, ['pending', 'maintaining'], true), 409, 'Completed work orders cannot be reassigned.');
                        $staff = $this->assignableStaff($manager)->with('user')->whereKey($data['assigned_staff_id'])->lockForUpdate()->first();
                        if (!$staff) throw ValidationException::withMessages(['assigned_staff_id' => 'Select an active staff member under your management account.']);
                        $changes = ['assigned_staff_id' => ['from' => $order->assigned_staff_id, 'to' => $staff->id],
                            'contractor_name' => ['from' => $order->contractor_name, 'to' => $staff->user->name],
                            'contractor_phone' => ['from' => $order->contractor_phone, 'to' => $staff->phone]];
                        $order->fill(['assigned_staff_id' => $staff->id, 'contractor_name' => $staff->user->name, 'contractor_phone' => $staff->phone,
                            'status' => 'maintaining', 'assigned_by' => Auth::id(), 'assigned_at' => now()]);
                    } elseif ($action === 'edit') {
                        abort_if($from === 'completed' || ($ticket && $this->chat->isClosed($ticket)), 409, 'Completed or closed maintenance cannot be edited.');
                        $changes = [];
                        $fields = ['desc' => 'desc', 'location_detail' => 'location_detail'];
                        if ($outsider) $fields += ['customer_name' => 'customer_name', 'customer_phone' => 'customer_phone', 'customer_address' => 'location_snapshot'];
                        foreach ($fields as $input => $field) {
                            $value = trim((string) ($data[$input] ?? ''));
                            if ($order->$field !== $value) $changes[$field] = ['from' => $order->$field, 'to' => $value];
                            $order->$field = $value;
                        }
                        $price = filled($data['unit_price'] ?? null) ? $this->cents($data['unit_price']) : $order->unitPriceCents();
                        if (isset($data['qty']) && $order->qty !== (int) $data['qty']) {
                            $changes['qty'] = ['from' => $order->qty, 'to' => (int) $data['qty']];
                            $order->qty = $data['qty'];
                        }
                        $cost = $price * (int) ($order->qty ?? 1);
                        if ((int) $order->cost !== $cost) {
                            $changes['cost'] = ['from' => 'RM '.number_format((int) $order->cost / 100, 2), 'to' => 'RM '.number_format($cost / 100, 2)];
                            $order->cost = $cost;
                        }
                        $changes += $this->editEvidence($order, $ticket, $items, $data['remove_attachment_ids'] ?? [], $uploaded);
                    } elseif ($action === 'recharge') {
                        abort_unless($order->canChargeAgain(), 409, 'Only a completed job with no invoice, or whose invoice is void, can be charged.');
                        $changes = ['paid_by' => ['from' => Maintenance::PAYERS[$order->paid_by] ?? $order->paid_by, 'to' => Maintenance::PAYERS[$data['paid_by']]],
                            'charge' => ['from' => 'RM '.number_format((int) $order->charge_cents / 100, 2), 'to' => 'RM '.number_format((int) ($charge['cents'] ?? 0) / 100, 2)]];
                        $order->fill(['paid_by' => $data['paid_by'], 'charge_cents' => $charge['cents'] ?? null,
                            'charged_lease_id' => $charge['lease']->id ?? null]);
                    } else {
                        abort_unless($from === 'maintaining', 409, 'Only a maintaining work order can be completed.');
                        $this->saveEvidence($order, $ticket, 'completion', $items, [], $uploaded);
                        $changes = ['paid_by' => ['from' => null, 'to' => Maintenance::PAYERS[$data['paid_by']]]];
                        $order->fill(['status' => 'completed', 'paid_by' => $data['paid_by'], 'completed_by' => Auth::id(), 'completed_at' => now(),
                            // A check-out job was already charged when it was created.
                            'charge_cents' => $charge['cents'] ?? ($order->source_type === 'refund' ? $order->charge_cents : null),
                            'charged_lease_id' => $charge['lease']->id ?? ($data['paid_by'] === 'tenant' ? ($order->charged_lease_id ?? $order->lease_id) : null)]);
                        if ($charge) $changes['charge'] = ['from' => null, 'to' => 'RM '.number_format($charge['cents'] / 100, 2)];
                    }
                    if (!in_array($action, ['edit', 'recharge'], true)) $changes['status'] = ['from' => $from, 'to' => $order->status];
                    $order->version++;
                    $order->save();
                    if ($invoicing && ($charge['cents'] ?? 0) > 0) {
                        $invoice = $this->raiseInvoice(collect([$order]), $charge['payer'], $charge['lease'], $charge['owner'] ?? null, $data['invoice_remarks'] ?? null);
                        $changes['invoice'] = ['from' => null, 'to' => $invoice->invoice_no];
                    }
                }
                if (in_array($action, ['create', 'complete'], true) && $order->leasable) {
                    app(MaintenanceLeasableService::class)->sync($order->leasable);
                }
                if ($ticket) $this->syncConversationStatus($ticket);
                MaintenanceEvent::create(['maintenance_id' => $order->id, 'ticket_id' => $ticket?->id,
                    'request_key' => $data['request_key'], 'payload_hash' => $hash, 'action' => $action,
                    'actor_id' => Auth::id(), 'changes' => $changes]);
                // Reassignment is audited internally, without another public assignment notice.
                if ($ticket && (in_array($action, ['create', 'complete'], true) || ($action === 'assign' && ($changes['status']['from'] ?? null) === 'pending'))) {
                    $ticket->messages()->create(['sender_type' => 'system', 'maintenance_id' => $order->id,
                        'message' => $this->systemMessageText($order, $action)]);
                }
                return $order;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($uploaded);
            throw $e;
        }
    }

    private function systemMessageText(Maintenance $order, string $action): string
    {
        $heading = match ($action) {
            'create' => 'Maintenance created',
            'assign' => 'Maintenance assigned',
            'complete' => 'Maintenance completed',
        };
        $status = match ($action) { 'create' => 'Pending', 'assign' => 'Maintaining', 'complete' => 'Completed' };
        $details = [
            $heading,
            'Reference: '.$order->maintenance_number,
            'Issue: '.$order->title,
            'Quantity: '.($order->qty ?? 1),
            'Status: '.$status,
        ];
        if ($action === 'create') $details[] = 'Description: '.$order->desc;
        $details[] = match ($action) {
            'create' => 'Your reported issue has been recorded. Management will arrange the maintenance work and share updates in this conversation.',
            'assign' => 'A staff member has been assigned. Maintenance work is now in progress. Any further updates can be shared in this conversation.',
            'complete' => 'Management has marked the maintenance work as completed. This conversation is now read-only. Please create a new Help & Support request if you need further assistance.',
        };

        return implode("\n", $details);
    }

    public function conversationNotices(Ticket $ticket, $messages): array
    {
        $systemMessages = $messages->filter(fn ($message) => $message->sender_type === 'system' && $message->maintenance_id);
        if ($systemMessages->isEmpty() || !$this->ready()) return [];
        $orders = Maintenance::where('ticket_id', $ticket->id)->where('source_type', 'customer_service')
            ->whereIn('id', $systemMessages->pluck('maintenance_id')->unique())
            ->with(['attachments' => fn ($query) => $query->where('purpose', 'completion')])->get()->keyBy('id');

        return $systemMessages->mapWithKeys(function (TicketMsg $message) use ($orders) {
            $order = $orders->get($message->maintenance_id);
            $action = match (true) {
                str_starts_with($message->message, 'Maintenance created') => 'create',
                str_starts_with($message->message, 'Maintenance assigned') => 'assign',
                str_starts_with($message->message, 'Maintenance completed') => 'complete',
                default => null,
            };
            if (!$order || !$action) return [];

            $text = str_contains($message->message, "\n") ? $message->message : $this->systemMessageText($order, $action);
            $text = preg_replace('/^(?:Location|Lease):[^\r\n]*\r?\n(?=Status:)/m', '', $text, 1);

            return [$message->id => [
                // Keep saved detailed notices immutable; enrich older one-line notices at read time.
                'text' => $text,
                'status' => match ($action) { 'create' => 'pending', 'assign' => 'maintaining', 'complete' => 'completed' },
                'evidence' => $action === 'complete' && $order->status === 'completed'
                    ? $order->attachments->map(fn ($file) => ['filename' => $file->filename, 'url' => route('maintenance.evidence', $file)])->all() : [],
            ]];
        })->all();
    }

    public function syncConversationStatus(Ticket $ticket): void
    {
        // Call while holding the ticket lock shared by maintenance and chat submissions.
        if ($this->chat->isClosed($ticket)) return;
        $status = $ticket->maintenanceOrder()->value('status');
        if (in_array($status, ['pending', 'maintaining', 'completed'], true) && $ticket->status !== $status) {
            $ticket->update(['status' => $status]);
        }
    }

    private function editEvidence(Maintenance $order, ?Ticket $ticket, array $items, array $removeIds, array &$uploaded): array
    {
        $files = $order->attachments()->where('purpose', 'before')->lockForUpdate()->get();
        $removed = $files->whereIn('id', $removeIds);
        if ($removed->count() !== count($removeIds)) {
            throw ValidationException::withMessages(['remove_attachment_ids' => 'Select saved evidence belonging to this maintenance record.']);
        }
        $kept = $files->whereNotIn('id', $removeIds);
        if ($kept->count() + count($items) > config('customer_service.max_files')) {
            throw ValidationException::withMessages(['attachments' => 'Keep at most 10 evidence files, including saved files.']);
        }
        if ($kept->sum('size') + array_sum(array_map(fn ($item) => $item['file']->getSize(), $items)) > config('customer_service.max_total_kb') * 1024) {
            throw ValidationException::withMessages(['attachments' => 'The combined evidence exceeds 100 MB.']);
        }
        $this->saveEvidence($order, $ticket, 'before', $items, [], $uploaded);
        foreach ($removed as $file) $file->delete();
        if ($removed->isNotEmpty()) {
            $paths = $removed->pluck('path')->all();
            DB::afterCommit(function () use ($paths) {
                try {
                    if (!Storage::disk('local')->delete($paths)) report(new \RuntimeException('Unable to clean up removed maintenance evidence.'));
                } catch (\Throwable $exception) {
                    report($exception);
                }
            });
        }
        $changes = [];
        if ($removed->isNotEmpty()) $changes['evidence_removed'] = ['from' => $removed->pluck('filename')->implode(', '), 'to' => null];
        if ($items) $changes['evidence_added'] = ['from' => null, 'to' => implode(', ', array_map(fn ($item) => $item['file']->getClientOriginalName(), $items))];
        return $changes;
    }

    private function saveEvidence(Maintenance $order, ?Ticket $ticket, string $purpose, array $items, array $sourceIds, array &$uploaded): void
    {
        $disk = Storage::disk('local');
        $total = array_sum(array_map(fn ($i) => $i['file']->getSize(), $items));
        foreach ($sourceIds as $id) {
            $message = $ticket->messages()->whereKey($id)->firstOrFail();
            $source = $this->chat->attachmentPath($message);
            abort_unless($source && $disk->exists($source), 422, 'Selected chat evidence is unavailable.');
            $total += $disk->size($source);
            if ($total > config('customer_service.max_total_kb') * 1024) throw ValidationException::withMessages(['attachments' => 'The combined evidence exceeds 100 MB.']);
            $path = app(FileService::class)->getPath('maintenance', $order->management_user_id).'/'.Str::uuid().'.'.pathinfo($source, PATHINFO_EXTENSION);
            $uploaded[] = $path;
            if (!$disk->copy($source, $path)) throw new \RuntimeException('Unable to preserve chat evidence.');
            $this->recordAttachment($order, $purpose, $path, basename($source), $id);
        }
        foreach ($items as $item) {
            $path = in_array($item['extension'], ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)
                ? app(TicketImageProcessor::class)->upload($item['file'], $order->management_user_id, 'maintenance')
                : app(FileService::class)->upload($item['file'], $order->management_user_id, 'maintenance', 'Add the job from Maintenance instead.');
            if (!$path) throw new \RuntimeException('Unable to save evidence. No completion was recorded.');
            $uploaded[] = $path;
            $this->recordAttachment($order, $purpose, $path, $item['file']->getClientOriginalName());
        }
    }

    private function recordAttachment(Maintenance $order, string $purpose, string $path, string $filename, ?string $source = null): void
    {
        $disk = Storage::disk('local');
        $order->attachments()->create(['purpose' => $purpose, 'path' => $path, 'filename' => $filename,
            'mime' => $disk->mimeType($path), 'size' => $disk->size($path), 'sha256' => hash_file('sha256', $disk->path($path)),
            'source_ticket_msg_id' => $source, 'uploaded_by' => Auth::id()]);
    }

    public function cards(Ticket $ticket): array
    {
        if (!$this->ready()) return [];
        $this->chat->authorize($ticket, Auth::user());
        return Maintenance::where('ticket_id', $ticket->id)->where('source_type', 'customer_service')
            ->with(['attachments' => fn ($q) => $q->where('purpose', 'completion')])->orderBy('created_at')->orderBy('id')->get()
            ->map(fn ($order) => ['id' => $order->id, 'number' => $order->maintenance_number, 'title' => $order->title,
                'status' => $order->status, 'version' => $order->version,
                'attachments' => $order->status === 'completed' ? $order->attachments->map(fn ($file) => [
                    'id' => $file->id, 'filename' => $file->filename, 'mime' => $file->mime,
                    'url' => route('maintenance.evidence', $file),
                ])->all() : []])->all();
    }

    public function authorizeAttachment(MaintenanceAttachment $file): void
    {
        $order = $file->maintenance;
        if ($order && in_array($order->source_type, ['manual', 'refund'], true)) {
            $this->authorize($order);
            return;
        }
        abort_unless($order && $order->source_type === 'customer_service' && $order->ticket, 404);
        if (Gate::allows('is-tenant')) {
            $this->chat->authorize($order->ticket, Auth::user());
            abort_unless($file->purpose === 'completion' && $order->status === 'completed', 403);
        } else $this->authorize($order);
    }
}
