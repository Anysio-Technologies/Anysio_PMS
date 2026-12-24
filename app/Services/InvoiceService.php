<?php

namespace App\Services;

use App\Models\{Invoice, Lease, FeeType, User, DocumentTemplate, Tenants, Wallet, LeaseCharge, Property, Unit, Room};
use Carbon\Carbon;
use Illuminate\Support\Facades\{DB, Log, Auth};
use Illuminate\Support\HtmlString;
use App\Support\Money;

class InvoiceService
{
    /** Who issues subscription and other platform invoices; the Anysio hub prints the same (HubDocumentTemplates). */
    public const PLATFORM_ISSUER = [
        'name' => 'Anysio Technologies',
        'phone' => '01110880912',
        'email' => 'kaifengchoong@gmai.com',
        'registration_no' => '202603205756',
    ];

    public function __construct(
        private readonly PaymentProcessor $paymentProcessor,
        private readonly WalletService $walletService,
        private readonly DocumentSequenceService $documentSequenceService,
        private readonly SettingService $settingService,
    ) {}

    public static function statementFilterRules(): array
    {
        return [
            'statement_from' => ['nullable', 'date_format:Y-m-d'],
            'statement_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:statement_from'],
            'statement_kind' => ['nullable', 'in:invoice,payment,wallet_credit,wallet_payment,wallet_other'],
            'statement_invoice' => ['nullable', 'string', 'max:100'],
            'statement_page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function getIndexInvoices(?string $actualId, ?string $effectiveId, bool $superAdmin, int $page = 1)
    {
        $invoices = Invoice::indexPage($actualId, $effectiveId, $superAdmin, $page);
        $invoices->setCollection($invoices->getCollection()->map(fn ($invoice) => (object) $this->transformInvoice($invoice)));
        return $invoices;
    }

    public function getStatementSummary(?string $actualId, ?string $effectiveId, bool $superAdmin, ?string $leaseId): array
    {
        return Invoice::statementSummary($actualId, $effectiveId, $superAdmin, $leaseId);
    }

    public function getStatement(?string $actualId, ?string $effectiveId, bool $superAdmin, array $filters = [], ?string $leaseId = null)
    {
        $page = Invoice::statementPage($actualId, $effectiveId, $superAdmin, $filters, $leaseId);
        [$payments, $movements] = Invoice::statementPaymentDetails(
            $page->getCollection()->where('event_kind', 'payment')->pluck('event_id')->all(),
            $actualId, $effectiveId, $superAdmin, $leaseId,
        );
        [$invoices, $walletUsers] = Invoice::statementDetails(
            $page->getCollection()->pluck('invoice_id')->filter()->unique()->all(),
            $page->getCollection()->pluck('wallet_user_id')->filter()->unique()->all(),
        );
        $page->setCollection($page->getCollection()->map(function ($event) use ($invoices, $walletUsers, $payments, $movements) {
            $invoice = $invoices->get($event->invoice_id);
            $walletEvent = str_starts_with($event->event_kind, 'wallet_');
            $person = $walletEvent ? $walletUsers->get($event->wallet_user_id) : ($invoice?->lease?->tenant?->user ?? $invoice?->user);
            $asset = $invoice?->lease?->leasable;
            $payee = $asset instanceof Room ? $asset->unit?->owner : $asset?->owner;
            $labels = ['invoice' => 'Invoice issued', 'payment' => 'Invoice payment applied', 'wallet_credit' => 'Wallet credit', 'wallet_payment' => 'Wallet debit', 'wallet_other' => 'Wallet entry'];
            $displayAmount = $event->amount === null ? null : (int) $event->amount;
            $payment = $payments->get($event->event_id);
            $children = $event->event_kind === 'payment' ? $movements->get($event->event_id, collect()) : collect();
            $verb = match ($event->event_kind) {
                'invoice' => 'Charged', 'payment' => 'Applied', 'wallet_credit' => 'Wallet credited',
                'wallet_payment' => $event->source_type === 'invoice_payment' ? 'Wallet used' : 'Wallet debited', default => 'Wallet movement',
            };
            $label = $labels[$event->event_kind];
            if ($event->event_kind === 'payment' && strtolower($event->payment_method ?? '') === 'wallet') $label = 'Wallet payment';
            if ($event->event_kind === 'wallet_payment' && $event->source_type === 'invoice_payment') $label = 'Wallet payment';
            return [
                'id' => $event->event_kind.':'.$event->event_id,
                'kind' => $event->event_kind,
                'label' => $label,
                'lease_id' => $invoice?->lease_id,
                'lease_label' => $asset?->display_name,
                'billing_period' => $invoice?->period?->format('M Y'),
                'due_date' => $invoice?->due_date?->format('d/m/Y'),
                'invoice_paid' => $invoice?->amount_paid,
                'invoice_balance' => $invoice?->amount_balance,
                'status' => $event->event_kind === 'invoice' ? ucfirst($event->source_type ?? 'Not recorded') : 'Recorded',
                'linked_wallet' => $children->all(),
                'stored_paid' => $payment?->amount_paid,
                'stored_excess' => $payment?->amount_excess,
                'date' => $event->recorded_at ? Carbon::parse($event->recorded_at)->format('d/m/Y') : 'Not recorded',
                'payment_date' => $event->event_kind === 'payment' && $payment?->payment_date ? Carbon::parse($payment->payment_date)->format('d/m/Y') : null,
                'recorded_at' => $event->recorded_at ? Carbon::parse($event->recorded_at)->format('d/m/Y H:i:s') : null,
                'date_only' => (bool) $event->date_only,
                'party_label' => $walletEvent ? 'Wallet holder' : 'Billed to',
                'party' => $person?->name ?? 'Not recorded',
                'payee' => $invoice?->lease ? ($payee?->name ?? 'Not recorded') : null,
                'issuer' => $invoice?->documentTemplate?->user?->name,
                'invoice_no' => $event->invoice_no,
                'receipt_no' => $event->receipt_no,
                'reference' => $event->reference,
                'source_type' => $walletEvent
                    ? ucfirst(str_replace('_', ' ', $event->source_type ?? ''))
                    : 'Current invoice status: '.($event->source_type ?? 'Not recorded'),
                'payment_method' => $event->payment_method,
                'amount_cents' => $event->amount === null ? null : (int) $event->amount,
                'amount' => $displayAmount === null ? 'Not recorded' : $verb.' RM'.Money::amount($walletEvent ? abs($displayAmount) : $displayAmount),
                'amount_class' => 'text-slate-800',
                'description' => filled($event->description) ? $event->description : null,
                'invoice_remarks' => $event->event_kind !== 'invoice' && filled($invoice?->remarks) ? $invoice->remarks : null,
                // Fee lines are invoice context, not a guessed allocation of partial payments.
                'fees' => $invoice?->items->map(fn ($item) => [
                    'name' => $item->feeType?->name ?? 'Not recorded',
                    'amount' => $item->amount,
                    'description' => filled($item->description) ? $item->description : null,
                ])->all() ?? [],
            ];
        }));
        return $page->appends(array_filter($filters, fn ($v, $k) => $k !== 'statement_page' && $v !== null && $v !== '', ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Owner manually creates an invoice containing multiple items after the lease exists.
     */
    public function createManualInvoice(Lease $lease, array $data, ?User $issuer = null): Invoice
    {
        return DB::transaction(function () use ($lease, $data, $issuer) {
            $refundService = app(RefundService::class);
            $adjustment = filter_var($data['post_refund_adjustment'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $isPenalty = !empty($data['parent_id']) && ($data['type'] ?? '') === 'penalty';
            $refunds = $isPenalty ? collect() : $refundService->assertInvoiceCreationAllowed($lease, $adjustment);
            $completedRefund = $refunds->where('status', \App\Enums\RefundStatus::PAID)->sortByDesc('created_at')->first();
            if ($adjustment && (!$completedRefund || trim($data['adjustment_reason'] ?? '') === '')) {
                throw \Illuminate\Validation\ValidationException::withMessages(['refund' => 'A post-refund adjustment requires a completed refund and a correction reason.']);
            }
            // Serialize manual creation with checkout approval and recheck current state.
            $lease = Lease::whereKey($lease->id)->lockForUpdate()->firstOrFail();
            if (!$isPenalty) $refunds = $refundService->assertInvoiceCreationAllowed($lease, $adjustment);
            if (empty($data['items'])) {
                throw new \InvalidArgumentException('Invoice must contain at least one item.');
            }

            $currentUser = $issuer ?? get_effective_user();
            if (!$currentUser) {
                throw new \RuntimeException('Authenticated user required to generate invoices.');
            }

            // Maintenance keeps its own format after checkout too, when the type becomes an adjustment.
            $template = ($data['type'] ?? null) === 'maintenance'
                ? DocumentTemplate::forMaintenanceInvoice($currentUser->id)
                : DocumentTemplate::where('category', 'invoice')
                    ->where('status', 'active')
                    ->where(function($query) use ($currentUser) {
                        $query->where('user_id', $currentUser->id)
                            ->orWhereNull('user_id'); 
                    })
                    ->first() ?? DocumentTemplate::where('category', 'invoice')->where('status', 'active')->first();

            ['validated_items' => $items, 'total_cents' => $totalCents] = $this->processAndValidateItems($currentUser, $data['items']);

            $invoiceNo = $this->documentSequenceService->generateInvoiceNumber($currentUser);

            $invoice = Invoice::create([
                'parent_id'            => $data['parent_id'] ?? null,  
                'billable_type'        => Tenants::class,  
                'billable_id'          => $lease->tenant_id,
                'lease_id'             => $lease->id,
                'document_template_id' => $template?->id,
                'invoice_no'           => $invoiceNo,
                'type'                 => $adjustment ? 'adjustment' : ($data['type'] ?? 'manual'),
                'period'               => Carbon::parse($data['period'])->startOfMonth()->toDateString(),
                'due_date'             => $data['due_date'],
                'total_amount'         => $totalCents,
                'amount_paid'          => 0,
                'amount_balance'       => $totalCents,
                'status'               => 'unpaid',
                'remarks'              => $data['remarks'] ?? null,
                ...(filled($data['prepared_by'] ?? null) ? ['prepared_by' => $data['prepared_by']] : []),
                ...($adjustment ? ['settlement_refund_id' => $completedRefund->id, 'adjustment_reason' => trim($data['adjustment_reason'])] : []),
            ]);

            $this->saveInvoiceItems($invoice, $items);
            $this->applyWalletToNewInvoice($invoice, $currentUser);
            foreach ($refunds as $refund) $refundService->refreshSettlement($refund);

            return $invoice->load('items.feeType');
        });
    }

    public function generateRecurringInvoices(Lease $lease, bool $throughEnd = false): int
    {
        $currentUser = get_effective_user();
        if (!$currentUser) {
            throw new \RuntimeException('Authenticated user required to generate recurring invoices.');
        }
        $settings = $this->settingService->getEffectiveSettings($currentUser);
        if (data_get($settings, 'due_date_config.value.recurring_type', 'manual') === 'auto') {
            throw new \DomainException('Manual recurring invoice generation is disabled in Auto mode.');
        }

        return app(RecurringInvoiceService::class)->generate($lease, $currentUser, false, throughEnd: $throughEnd);
    }

    /** Called after the new invoice's fee items exist, inside its creation transaction. */
    public function applyWalletToNewInvoice(Invoice $invoice, User $issuer): ?array
    {
        // Check settings first: disabled accounts do not query wallets or invoices.
        if (!$this->settingService->allowsAutomaticWalletPayment($issuer)
            || $invoice->parent_id || in_array($invoice->type, ['penalty', Invoice::TYPE_SUBSCRIPTION])
            || $invoice->context === Invoice::CONTEXT_SUBSCRIPTION) return null;

        $summary = app(OverpaymentWalletService::class)->settle($invoice, Carbon::today(config('app.timezone'))->toDateString(),
            $this, newInvoice: true, issuer: $issuer);
        if (!$summary) return null;
        $invoice->refresh();
        if ($summary['wallet_used_cents'] > 0) {
            $refunds = app(RefundService::class)->lockActiveForInvoice($invoice);
            foreach ($refunds as $refund) app(RefundService::class)->refreshSettlement($refund);
        }

        // Publish only committed results, combining invoices generated in the same request.
        $request = request();
        if ($request->hasSession()) {
            DB::afterCommit(function () use ($request, $summary) {
                $combined = $this->mergeWalletPaymentSummary($request->attributes->get('generated_wallet_summary'), $summary);
                $request->attributes->set('generated_wallet_summary', $combined);
                $request->session()->flash('wallet_auto_payment_summary', $combined);
            });
        }
        return $summary;
    }

    /**
     * Settles a new invoice with nothing to collect. A total below zero (a water credit) goes to the payer's wallet,
     * and the invoice is Paid with that credit as its paid amount, so it is never chased, penalised or paid.
     */
    public function settleCreditInvoice(Invoice $invoice): bool
    {
        if ($invoice->total_amount > 0) return false;
        return DB::transaction(function () use ($invoice) {
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            // Settled once only: running this again must not credit the wallet twice.
            if ($invoice->status === Invoice::STATUS_PAID && $invoice->amount_paid === $invoice->total_amount && $invoice->amount_balance === 0) return true;
            if ($invoice->total_amount < 0) {
                $payerId = $invoice->payerUserId();
                if (!$payerId) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['invoices' => 'The credit on '.$invoice->invoice_no.' has no tenant or owner wallet to go to.']);
                }
                $this->walletService->credit($payerId, -$invoice->total_amount, 'invoice_credit', $invoice->id, 'Credit from invoice '.$invoice->invoice_no);
            }
            $invoice->update(['amount_paid' => $invoice->total_amount, 'amount_balance' => 0, 'status' => Invoice::STATUS_PAID]);
            return true;
        });
    }

    public function mergeWalletPaymentSummary(?array $combined, array $summary): array
    {
        $wallets = $combined['wallet_balances'] ?? [];
        if (isset($summary['wallet_id'])) {
            $id = $summary['wallet_id'];
            $wallets[$id] = ['remaining_cents' => $summary['wallet_remaining_cents'],
                'available_cents' => $wallets[$id]['available_cents'] ?? ($summary['wallet_available_cents'] ?? 0),
                'reserved_cents' => $wallets[$id]['reserved_cents'] ?? ($summary['wallet_reserved_cents'] ?? 0)];
        }
        if (!$combined) $combined = $summary;
        else {
            $combined['wallet_used_cents'] += $summary['wallet_used_cents'];
            $combined['wallet_remaining_cents'] = $summary['wallet_remaining_cents'];
            foreach (['payments', 'skipped', 'notes'] as $key) $combined[$key] = array_merge($combined[$key], $summary[$key]);
            $combined['source_invoice_no'] .= ', '.$summary['source_invoice_no'];
        }
        if ($wallets) {
            $combined['wallet_balances'] = $wallets;
            $combined['wallet_count'] = count($wallets);
            $combined['wallet_remaining_cents'] = array_sum(array_column($wallets, 'remaining_cents'));
            $combined['wallet_available_cents'] = array_sum(array_column($wallets, 'available_cents'));
            $combined['wallet_reserved_cents'] = array_sum(array_column($wallets, 'reserved_cents'));
        }
        return $combined;
    }
    /**
     * Record a payment against an invoice.
     */
    public function recordPayment(Invoice $invoice, array $data, bool $refreshRefund = true): ?array
    {
        return DB::transaction(function () use ($invoice, $data, $refreshRefund) {
            $refundService = app(RefundService::class);
            $refunds = $refreshRefund ? $refundService->assertInvoicePaymentAllowed($invoice) : collect();
            $overpaymentCents = 0;
            $this->paymentProcessor->process($invoice, $data, $this, $overpaymentCents, settlement: !$refreshRefund);
            $summary = null;
            if ($refreshRefund && $overpaymentCents > 0
                && $this->settingService->allowsAutomaticWalletPayment(get_effective_user())) {
                $summary = app(OverpaymentWalletService::class)->settle($invoice->fresh(), $data['payment_date'], $this);
            }
            foreach ($refunds as $refund) {
                $refundService->refreshSettlement($refund);
            }

            return $summary;
        }, 3);
    }

    /**
     * Apply a collected deposit to outstanding lease invoices in chronological order.
     *
     * @return int The amount of deposit applied, in cents.
     */
    public function settleOutstandingInvoicesFromDeposit(
        Lease $lease,
        int $depositCents,
        string $paymentDate,
        string $transactionReference,
        int $walletCents = 0
    ): int {
        if ($depositCents + $walletCents <= 0) {
            return 0;
        }

        $remainingCents = $depositCents + $walletCents;
        $appliedCents = 0;

        $invoices = $lease->invoices()
            ->whereIn('status', [
                Invoice::STATUS_UNPAID,
                Invoice::STATUS_PARTIAL,
                Invoice::STATUS_OVERDUE,
            ])
            ->where('amount_balance', '>', 0)
            ->orderBy('period')
            ->orderBy('created_at')
            ->lockForUpdate()
            ->get();

        foreach ($invoices as $invoice) {
            if ($remainingCents <= 0) {
                break;
            }

            $paymentCents = min($remainingCents, (int) $invoice->amount_balance);
            if ($paymentCents <= 0) {
                continue;
            }

            $this->recordPayment($invoice, [
                'amount_paid' => $paymentCents / 100,
                'payment_method' => $walletCents > 0 ? 'checkout_settlement' : 'deposit',
                'payment_date' => $paymentDate,
                'transaction_ref' => $transactionReference,
                'use_wallet' => false,
                'remarks' => ($walletCents > 0 ? 'Used checkout deposit and wallet funds' : 'Used deposit').' to pay outstanding invoice '.$invoice->invoice_no,
            ], false); // Keep the approved settlement snapshot while applying its deposit.

            $remainingCents -= $paymentCents;
            $appliedCents += $paymentCents;
        }

        return $appliedCents;
    }

    /**
     * Soft-cancel an invoice while preserving the audit trail.
     */
    public function voidInvoice(Invoice $invoice, string $reason): void
    {
        DB::transaction(function () use ($invoice, $reason) {
            $refundService = app(RefundService::class);
            $refunds = $refundService->assertInvoiceVoidAllowed($invoice);
            $invoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (!in_array(strtolower($invoice->status), ['unpaid', 'partial', 'paid', 'overdue'], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => 'This invoice is already void or cannot be voided.']);
            }
            if (trim($reason) === '') {
                throw \Illuminate\Validation\ValidationException::withMessages(['reason' => 'Enter a reason for voiding the invoice.']);
            }
            // 1. If the invoice was paid or partial, refund the actual amount paid into the user's wallet
            $amountPaid = $invoice->amount_paid ?? 0;
            $amountInCents = (int) round($amountPaid); // Ensure you are working with cents consistently

            if ($amountInCents > 0) {
                // The payer's wallet: the lease tenant, or the owner of an owner invoice.
                $userId = $invoice->payerUserId();

                if ($userId) {
                    $this->walletService->credit($userId, $amountInCents, 'refund', $invoice->id,
                        "Refund from voided invoice #{$invoice->invoice_no}: {$reason}");
                }
            }

            // A credit invoice put money into the wallet, so voiding takes it back out.
            if ($amountInCents < 0 && ($userId = $invoice->payerUserId())) {
                if ((int) $this->walletService->getBalance($userId) < -$amountInCents) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => 'The RM '.number_format(-$amountInCents / 100, 2)
                        .' credit from this invoice is no longer in the wallet, so it cannot be voided. Create a manual invoice for the difference instead.']);
                }
                $this->walletService->debit($userId, -$amountInCents, 'invoice_credit_reversal', $invoice->id,
                    "Credit taken back from voided invoice #{$invoice->invoice_no}: {$reason}");
            }

            // 2. Void the invoice
            $remarks = $invoice->remarks ? $invoice->remarks . "\n" : '';
            $remarks .= '[VOIDED ' . now()->format('Y-m-d H:i') . '] ' . $reason;

            $invoice->update([
                'status'  => 'void',
                'remarks' => $remarks,
                'voided_at' => now(),
            ]);
            foreach ($refunds as $refund) $refundService->refreshSettlement($refund);
        }, 3);
    }

    /**
     * Mark all overdue invoices.
     */
    public function markOverdueInvoices(): int
    {
        return Invoice::query()
            ->whereIn('status', ['unpaid', 'partial'])
            ->where('due_date', '<', now()->toDateString())
            ->update(['status' => 'overdue']);
    }

    // =========================================================================
    // Private Helper Methods
    // =========================================================================
    /**
     * Validate raw charge/item arrays and map them into cents and active fee types.
     */
    private function processAndValidateItems(User $owner, array $rawItems): array
    {
        $totalCents = 0;
        $validatedItems = [];
        $feeSettings = $this->settingService->getEffectiveSettings($owner);

        foreach ($rawItems as $item) {
            if (empty($item['fee_type_id']) || !isset($item['amount'])) {
                throw new \InvalidArgumentException('Each invoice item must contain fee_type_id and amount.');
            }

            $amountCents = (int) round(((float) $item['amount']) * 100);

            if ($amountCents <= 0) {
                throw new \InvalidArgumentException('Invoice item amount must be greater than zero.');
            }

            $feeType = FeeType::query()
                ->where('id', $item['fee_type_id'])
                ->where(function ($query) use ($owner) {
                    $query->where('user_id', $owner->id)
                        ->orWhere('is_system', true); // Allow system-wide fee types if applicable
                })
                ->where('is_active', true)
                ->firstOrFail();

            if (!$this->settingService->isFeeTypeActive($feeType, $feeSettings)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'This fee type is inactive for your account.']);
            }

            $validatedItems[] = [
                'fee_type'     => $feeType,
                'amount_cents' => $amountCents,
                'description'  => filled($item['description'] ?? null) ? $item['description'] : '',
                'maintenance_id' => $item['maintenance_id'] ?? null,
                'qty' => $item['qty'] ?? null,
                'unit_price' => $item['unit_price'] ?? null,
            ];

            $totalCents += $amountCents;
        }

        if ($totalCents <= 0) {
            throw new \InvalidArgumentException('Invoice total must be greater than zero.');
        }

        return [
            'validated_items' => $validatedItems,
            'total_cents'     => $totalCents,
        ];
    }

    /**
     * 自動為新租約 (New/Renew) 產生第一期帳單，並自動關聯 Active 的 Invoice Template
     */
    public function regenerateChargeInvoice(Lease $lease, string $chargeId, User $issuer): Invoice
    {
        return DB::transaction(function () use ($lease, $chargeId, $issuer) {
            $lease = Lease::whereKey($lease->id)->lockForUpdate()->firstOrFail();
            $refundService = app(RefundService::class);
            $refunds = $refundService->assertInvoiceCreationAllowed($lease);
            $charge = $lease->charges()->with('feeType')->whereKey($chargeId)->lockForUpdate()->first();
            if (!$charge || !$charge->feeType || (int) $charge->amount <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => 'This charge is missing, has no fee type, or has no positive amount to invoice.']);
            }
            // A charge added or changed later (Modify Lease) has no first-period invoice:
            // recurring invoices bill it from its Effective From date.
            if ($charge->effective_from || !$charge->is_active) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => 'This charge was added or changed after the lease started, or is no longer active, so it has no first invoice to generate.']);
            }

            // Later recurring invoices share the same charge, but must not block
            // replacing its initial invoice. Support both historical month-start
            // periods and recurring invoices anchored to the lease start date.
            $initialDates = $lease->start_date ? [
                $lease->start_date->toDateString(),
                $lease->start_date->copy()->startOfMonth()->toDateString(),
            ] : [];
            $initialInvoice = fn ($q) => $q->where('lease_id', $lease->id)
                ->where('status', '!=', Invoice::STATUS_VOID)
                ->when($charge->charge_type === LeaseCharge::TYPE_RECURRING, fn ($q) => $q->where(function ($dates) use ($initialDates) {
                    foreach (array_unique($initialDates) as $date) $dates->orWhereDate('period', $date);
                }));

            $existing = \App\Models\InvoiceItem::query()
                ->where('lease_charge_id', $charge->id)
                ->whereHas('invoice', $initialInvoice);
            if ($existing->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => 'This charge already has a valid invoice. Pay the existing invoice or void it before regenerating.']);
            }

            // Missing historical links must not silently create a duplicate bill.
            $legacy = \App\Models\InvoiceItem::query()->whereNull('lease_charge_id')
                ->where('amount', $charge->amount)
                ->whereHas('invoice', $initialInvoice)
                ->where(function ($q) use ($charge) {
                    $q->where('fee_type_id', $charge->fee_type_id)
                        ->orWhereHas('feeType', fn ($fee) => $fee->where('name', $charge->feeType->name));
                    if (filled($charge->description)) $q->orWhere('description', $charge->description);
                })->exists();
            if ($legacy) {
                throw \Illuminate\Validation\ValidationException::withMessages(['invoice' => 'A possible existing invoice has no charge link. Review or backfill it, or void the incorrect invoice before regenerating.']);
            }

            $invoice = $this->createInitialInvoiceForLease($lease, $issuer, $charge->id)->first();
            foreach ($refunds as $refund) $refundService->refreshSettlement($refund);
            return $invoice;
        }, 3);
    }

    /** @param Carbon|null $billFrom bill a charge added later from this date instead of the lease start. */
    public function createInitialInvoiceForLease(Lease $lease, User $currentUser, ?string $onlyChargeId = null, ?Carbon $billFrom = null): \Illuminate\Support\Collection
    {
        return DB::transaction(function () use ($lease, $currentUser, $onlyChargeId, $billFrom) {
            $charges = $lease->charges()->with('feeType')
                ->when($onlyChargeId !== null, fn ($q) => $q->whereKey($onlyChargeId))->get();
            
            if ($charges->isEmpty()) {
                return collect();
            }

            $ownerId = $currentUser->id;
            if ($lease->leasable) {
                if ($lease->leasable instanceof Room) {
                    $ownerId = $lease->leasable->unit->owner_id ?? $currentUser->id;
                } else {
                    $ownerId = $lease->leasable->owner_id ?? $currentUser->id;
                }
            }

            $template = DocumentTemplate::where('category', 'invoice')
                ->where('status', 'active')
                ->where(function($query) use ($ownerId, $currentUser) {
                    $query->whereIn('user_id', [$ownerId, $currentUser->id])
                        ->orWhereNull('user_id'); 
                })
                ->first() ?? DocumentTemplate::where('category', 'invoice')
                    ->where('status', 'active')
                    ->first();

            // The account that manages the lease decides the payment terms, not the signed-in user.
            $manager = app(LeaseManagementResolver::class)->resolve($lease) ?? $currentUser;
            $dueDateDays = SettingService::dueDateDays($this->settingService->getEffectiveSettings($manager));

            $invoices = collect();

            // Safely parse start_date into a Carbon instance
            $startDate = $billFrom ? $billFrom->copy() : Carbon::parse($lease->start_date);

            $dueDate = $startDate->copy()->addDays($dueDateDays)->toDateString();
            $periodDate = $startDate->copy()->startOfMonth()->toDateString();

            // Log the due date to the 'testing' channel
            Log::channel('testing')->info('Calculated lease due date', [
                'lease_id' => $lease->id ?? null,
                'start_date' => $startDate->toDateString(),
                'due_date_days' => $dueDateDays,
                'calculated_due_date' => $dueDate,
            ]);

            foreach ($charges as $charge) {
                $amountCents = $charge->amount;

                if ($amountCents <= 0) {
                    continue;
                }

                // Generate a unique invoice number for each individual invoice item
                $invoiceNo = $this->documentSequenceService->generateInvoiceNumber($currentUser);

                $invoice = Invoice::create([
                    'billable_type'        => User::class,
                    'billable_id'          => $currentUser->id,
                    'lease_id'             => $lease->id,
                    'document_template_id' => $template?->id,
                    'invoice_no'           => $invoiceNo,
                    'type'                 => Invoice::typeForLeaseCharge($charge),
                    'period'               => $periodDate,
                    'due_date'             => $dueDate,
                    'total_amount'         => $amountCents,
                    'amount_paid'          => 0,
                    'amount_balance'       => $amountCents,
                    'status'               => 'unpaid',
                    'remarks'              => $charge->description ? "Invoice for: {$charge->description}" : 'Initial Lease Charge Invoice',
                ]);

                // Save the single charge item to this specific invoice
                $this->saveInvoiceItems($invoice, [
                    [
                        'fee_type'     => $charge->feeType,
                        'amount_cents' => $amountCents,
                        'description'  => $charge->description,
                        'lease_charge_id' => $charge->id,
                    ]
                ]);

                $this->applyWalletToNewInvoice($invoice, $currentUser);

                $invoices->push($invoice->load('items.feeType', 'documentTemplate'));
            }

            return $invoices;
        });
    }

    private function saveInvoiceItems(Invoice $invoice, array $items): void
    {
        foreach ($items as $item) {
            $feeType = $item['fee_type'];

            $invoice->items()->create([
                'fee_type_id' => $feeType->id,
                'lease_charge_id' => $item['lease_charge_id'] ?? null,
                'description' => filled($item['description'] ?? null) ? $item['description'] : '',
                'amount'      => $item['amount_cents'],
                // A maintenance line keeps its job, so one invoice can bill several jobs.
                ...(filled($item['maintenance_id'] ?? null) ? ['maintenance_id' => $item['maintenance_id']] : []),
                // Quantity and price as billed, so later changes to the job never change the invoice.
                ...(isset($item['qty'], $item['unit_price']) ? ['qty' => $item['qty'], 'unit_price' => $item['unit_price']] : []),
            ]);
        }
    }

    // =========================================================================
    // 🌟 修復點 2：補回被遺漏的「通用相容版」變數打包機
    // =========================================================================
    // =========================================================================
    // 🌟 通用相容版預覽/PDF 渲染專用的「變數打包機」 
    // =========================================================================
    // =========================================================================
    // 🌟 通用相容版預覽/PDF 渲染專用的「變數打包機」 
    // =========================================================================
    public function getInvoiceVariables(Invoice $invoice): array
    {
        // 1. 安全載入關聯
        $invoice->loadMissing([
            'user',
            'billable',
            'lease.tenant.user',
            'items',
            'lease.leasable' => function ($morphTo) {
                $morphTo->morphWith([
                    Room::class => ['unit.owner', 'owner'],
                    Unit::class => ['owner'],
                    Property::class => ['owner'],
                ]);
            }
        ]);

        $getPhone = fn($m) => $m?->phone ?? $m?->phone_number ?? $m?->contact_no ?? 'N/A';
        $getEmail = fn($m) => $m?->email ?? 'N/A';
        $getCompanyNo = fn($m) => $m?->company_no ?? $m?->ssm_no ?? 'N/A';

        $isMaintenanceFormat = $invoice->documentTemplate?->category === DocumentTemplate::CATEGORY_MAINTENANCE_INVOICE;
        $dateFormat  = $isMaintenanceFormat ? 'd/m/Y' : 'Y-m-d';
        $invoiceDate = $invoice->created_at ? $invoice->created_at->format($dateFormat) : 'N/A';
        $dueDate     = $invoice->due_date ? Carbon::parse($invoice->due_date)->format($dateFormat) : 'N/A';

        $isLeaseInvoice = !empty($invoice->lease_id);

        // 2. 處理 Billed To (付款人/租客/客戶)
        // 🌟 修正點 1：如果是租約發票，絕對優先抓取 Lease 裡面的真實 Tenant！
        $billedUser = null;
        if ($isLeaseInvoice && $invoice->lease?->tenant?->user) {
            $billedUser = $invoice->lease->tenant->user;
        } elseif ($invoice->billable instanceof User) {
            $billedUser = $invoice->billable;
        } else {
            $billedUser = $invoice->user;
        }

        // Owner invoices print the owner as recorded on the invoice date.
        $snapshot = $invoice->isOwnerInvoice() ? (array) ($invoice->billed_to ?? []) : [];

        $tenantName  = $snapshot['name'] ?? $billedUser?->name ?? 'N/A';
        $tenantPhone = $getPhone($billedUser);
        if ($tenantPhone === 'N/A' && $isLeaseInvoice) {
            $tenantPhone = $getPhone($invoice->lease?->tenant);
        }
        if (!empty($snapshot['phone'])) $tenantPhone = $snapshot['phone'];
        $tenantEmail = $snapshot['email'] ?? $getEmail($billedUser);
        if ($tenantEmail === 'N/A' && $isLeaseInvoice) {
            $tenantEmail = $getEmail($invoice->lease?->tenant);
        }

        // 3. 處理 Pay To (收款方/房東/平台)
        if ($isLeaseInvoice) {
            $leasable = $invoice->lease?->leasable;
            $ownerModel = null;
            if ($leasable instanceof \App\Models\Room) {
                $ownerModel = $leasable->unit?->owner;
            } elseif ($leasable) {
                $ownerModel = $leasable->owner;
            }
            
            // 🌟 修正點 2：拔除 $invoice->user 頂替房東的退路！
            $payeeUser = $ownerModel?->user ?? $ownerModel;

            if ($payeeUser) {
                $ownerName  = $payeeUser->name ?? 'N/A';
                $ownerPhone = $getPhone($payeeUser);
                $ownerEmail = $getEmail($payeeUser);
                $companyNo  = $getCompanyNo($payeeUser);
            } else {
                // 如果找不到 Owner (No Owner 狀態)，就顯示空值，絕不讓 Agent 頂替
                $ownerName  = 'N/A (No Owner)';
                $ownerPhone = 'N/A';
                $ownerEmail = 'N/A';
                $companyNo  = 'N/A';
            }
        } elseif ($invoice->isOwnerInvoice()) {
            // Owner invoices are payable to the management account that manages the place.
            $manager = $invoice->billable instanceof \App\Models\Property || $invoice->billable instanceof \App\Models\Unit || $invoice->billable instanceof \App\Models\Room
                ? app(LeaseManagementResolver::class)->resolveLeasable($invoice->billable) : null;
            $ownerName  = $manager?->name ?? 'N/A';
            $ownerPhone = $getPhone($manager);
            $ownerEmail = $getEmail($manager);
            $companyNo  = $getCompanyNo($manager);
        } else {
            // 平台發票 (買 Package 等無租約的情境)
            ['name' => $ownerName, 'phone' => $ownerPhone, 'email' => $ownerEmail, 'registration_no' => $companyNo] = self::PLATFORM_ISSUER;
        }

        // 4. 處理 Property 詳情
        $propertyDetails = 'N/A';
        if ($isLeaseInvoice && $invoice->lease?->leasable) {
            $leasable = $invoice->lease->leasable;
            if ($leasable instanceof \App\Models\Property) {
                $propertyDetails = $leasable->display_name;
            } elseif ($leasable instanceof \App\Models\Unit) {
                $propertyDetails = $leasable->display_name;
            } elseif ($leasable instanceof \App\Models\Room) {
                $propertyDetails = "Room {$leasable->display_name}" . ($leasable->unit ? " ({$leasable->unit->display_name})" : "");
            }
        }

        if ($invoice->isOwnerInvoice()) {
            $propertyDetails = $snapshot['place'] ?? ($invoice->billable instanceof \Illuminate\Database\Eloquent\Model
                ? app(OwnerBillingService::class)->placeLabel($invoice->billable) : 'N/A');
            if (!empty($snapshot['co_owners'])) $tenantName .= ' & '.implode(', ', $snapshot['co_owners']);
        }

        return [
            'invoice_no'      => $invoice->invoice_no,
            'invoice_type'    => ucfirst($invoice->type), 
            'billing_period'  => $invoice->period ? Carbon::parse($invoice->period)->format('F Y') : 'N/A',
            'invoice_date'    => $invoiceDate,
            'invoice_duedate' => $dueDate,
            'invoice_status'  => strtoupper($invoice->status),
            'remarks'         => $invoice->remarks ?? '—',
            'total_amount'    => Money::amount($invoice->total_amount),
            'amount_paid'     => Money::amount($invoice->amount_paid),
            'amount_balance'  => Money::amount($invoice->amount_balance),

            'tenant_name'           => $tenantName,
            'user_name'             => $tenantName,
            'tenant_phone'          => $tenantPhone,
            'user_phone'            => $tenantPhone,
            'tenant_email'          => $tenantEmail,
            'user_email'            => $tenantEmail,
            'property_unit_details' => $propertyDetails,
            'package_name'          => $invoice->context ?? $propertyDetails ?? 'N/A',

            'owner_name'              => $ownerName,
            'owner_phone'             => $ownerPhone,
            'company_phone'           => $ownerPhone,
            'owner_email'             => $ownerEmail,
            'company_email'           => $ownerEmail,
            'company_registration_no' => $companyNo, 
        ] + ($isMaintenanceFormat ? $this->maintenanceVariables($invoice) : [])
            + $this->letterheadVariables($invoice, $manager ?? null, $getPhone, $getEmail);
    }

    /** Details only the maintenance invoice prints: the place split into road and unit, and who made it. */
    private function maintenanceVariables(Invoice $invoice): array
    {
        $place = $invoice->isOwnerInvoice() ? $invoice->billable : $invoice->lease?->leasable;
        $isPlace = $place instanceof Property || $place instanceof Unit || $place instanceof Room;
        $unit = $isPlace ? LeasableDisplayService::baseName($place) : '—';
        if ($place instanceof Room && $place->unit) {
            $unit = LeasableDisplayService::baseName($place->unit).', Room '.$unit;
        }

        return [
            'road_number' => ($isPlace ? LeasableDisplayService::roadOf($place) : null) ?: '—',
            'unit_number' => $unit,
            'prepared_by' => $invoice->prepared_by ?: '—',
        ];
    }

    /** The lines a printed invoice or receipt shows. Quantity and price are only known for maintenance jobs. */
    public function documentItems(Invoice $invoice): \Illuminate\Support\Collection
    {
        $invoice->loadMissing('items.feeType');
        if ($invoice->items->contains(fn ($item) => $item->qty !== null)) {
            $invoice->loadMissing('items.maintenance');
        }

        return $invoice->items->map(fn ($item) => [
            'name' => $item->feeType?->name ?? 'Item',
            'description' => $item->description,
            'amount' => Money::amount($item->amount),
        ] + ($item->qty === null ? [] : [
            'job' => $this->jobName($item),
            'qty' => (int) $item->qty,
            'unit_price' => Money::amount($item->unit_price),
        ]));
    }

    /** The job's title. A charge that does not divide evenly is billed as one, so its quantity goes in the name. */
    private function jobName(\App\Models\InvoiceItem $item): string
    {
        $name = $item->maintenance?->title ?? $item->feeType?->name ?? 'Item';
        $billedAsOne = (int) $item->qty === 1 && preg_match('/ x (\d+)$/', (string) $item->description, $quantity) && (int) $quantity[1] > 1;

        return $billedAsOne ? $name.' x '.$quantity[1] : $name;
    }

    /** Company letterhead fields (user_company_*) of the account that issues the invoice. */
    private const LETTERHEAD_VARIABLES = [
        'user_company_logo',
        'user_company_name',
        'user_old_ssm_number',
        'user_new_ssm_number',
        'user_company_address',
        'user_company_phone_number',
        'user_company_email',
    ];

    /**
     * Lease invoices use the management account of the lease, owner invoices the
     * account that manages the place. Platform invoices have no letterhead.
     */
    private function letterheadVariables(Invoice $invoice, ?User $ownerInvoiceManager, callable $getPhone, callable $getEmail): array
    {
        $issuer = match (true) {
            $invoice->lease !== null => app(LeaseManagementResolver::class)->letterheadIssuer($invoice->lease),
            $invoice->isOwnerInvoice() => $ownerInvoiceManager,
            default => null,
        };

        if (!$issuer) {
            return array_fill_keys(self::LETTERHEAD_VARIABLES, 'N/A');
        }

        $letterhead = app(DocumentTemplateService::class)->userVariables($issuer, 'user', self::LETTERHEAD_VARIABLES);

        // No company profile yet: show the account's own name and contact details.
        $fallbacks = [
            'user_company_name' => $issuer->name,
            'user_company_phone_number' => $getPhone($issuer),
            'user_company_email' => $getEmail($issuer),
        ];
        foreach ($fallbacks as $variable => $fallback) {
            if (($letterhead[$variable] ?? 'N/A') === 'N/A' && filled($fallback)) {
                $letterhead[$variable] = $fallback;
            }
        }

        return $letterhead;
    }

    public function transformInvoice($invoice)
    {
        $rawPeriod = $invoice->period_display ?? $invoice->period;

        $formattedPeriod = '—';
        if ($rawPeriod) {
            try {
                $formattedPeriod = \Carbon\Carbon::parse($rawPeriod)->format('m/Y');
            } catch (\Exception $e) {
                $formattedPeriod = $rawPeriod;
            }
        }

        $invoiceItems = $invoice->items->map(function ($subItem) {
            return [
                'name' => $subItem->feeType?->name ?? 'Item',
                'description' => $subItem->description,
                'amount' => Money::amount($subItem->amount),
                'category' => $subItem->feeType?->category ?? '—',
            ];
        });

        if ($invoiceItems->isEmpty() && $invoice->description) {
            $invoiceItems->push([
                'description' => $invoice->feeType?->name ?? 'Invoice Charge',
                'amount' => Money::amount($invoice->total_amount),
                'category' => '—',
            ]);
        }

        $latestPayment = $invoice->payments?->first();

        $receipts = $invoice->transactions ? $invoice->transactions->map(function ($transaction) {
            return [
                'id' => $transaction->id,
                'receipt_no' => $transaction->receipt_no ?? 'Receipt-' . $transaction->id,
                'amount' => $transaction->amount_paid,
                'created_at' => $transaction->payment_date ?? $transaction->created_at,
                'variables' => array_merge(
                    method_exists($transaction, 'variables') ? ($transaction->variables ?? []) : [],
                    [
                        'issued_by_name'  => $transaction->approver?->name ?? 'N/A',
                        'issued_by_phone' => $transaction->approver?->phone ?? $transaction->approver?->phone_number ?? 'N/A',
                        'issued_by_email' => $transaction->approver?->email ?? 'N/A',
                    ]
                ),
                'documentTemplate' => $transaction->documentTemplate ? [
                    'title' => $transaction->documentTemplate->title,
                    'html_template' => $transaction->documentTemplate->html_template,
                    'html_content' => $transaction->documentTemplate->html_content,
                ] : null,
            ];
        })->toArray() : [];

        $tenantUserId = $invoice->isTenantInvoice() ? $invoice->lease?->tenant?->user_id : null;
        $walletBalanceCents = $tenantUserId ? $this->walletService->getBalance((string) $tenantUserId) : 0;
        $walletBalanceFormatted = number_format($walletBalanceCents / 100, 2, '.', '');

        return [
            'id' => $invoice->id,
            'invoice_no' => $invoice->invoice_no ?? $invoice->serial_number,
            'total_amount' => $invoice->total_amount,
            'amount_due' => $invoice->amount_due ?? $invoice->total_amount,
            'amount_balance' => $invoice->amount_balance,
            'amount_paid' => $invoice->amount_paid,
            'status' => $invoice->status,
            'invoice_items' => $invoiceItems,
            'actionUrl' => route('admin.invoices.payment', $invoice->id),
            'context' => $invoice->context,
            'created_at' => $invoice->created_at,
            'period' => $formattedPeriod,
            'due_date' => $invoice->due_date?->format('Y-m-d') ?? '',
            'due_date_formatted' => $invoice->due_date?->format('d/m/Y') ?? '—',
            'remarks' => $invoice->remarks,
            'document_template_id' => $invoice->document_template_id ?? '—',
            'documentTemplate' => $invoice->documentTemplate,
            'receipt_path' => $invoice->receipt_path ?? $latestPayment?->receipt_path,
            'latestPayment' => $latestPayment,
            'user' => $invoice->lease?->user ?? null,
            'template_title' => $invoice->documentTemplate?->title,
            'template_html' => $invoice->documentTemplate?->html_content ?? $invoice->documentTemplate?->html_template,
            'wallet_balance' => $walletBalanceFormatted,
            'variables' => $this->getInvoiceVariables($invoice),
            'receipts' => $receipts,
            'recipient_name' => $invoice->isTenantInvoice()
                ? ($invoice->lease?->tenant?->user?->name ?? 'N/A')
                : ($invoice->user?->name ?? 'N/A'),
            'tenant_id' => $invoice->lease?->tenant?->id,
            'payments' => $invoice->payments?->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'status' => $payment->status,
                    'receipt_path' => $payment->receipt_path,
                    'receipt_url' => $payment->receipt_path ? route('admin.payments.view-receipt', $payment->id) : null,
                ];
            }),
            'context_label' => (function () use ($invoice) {
                if (!$invoice->isTenantInvoice()) {
                    return new HtmlString('<span class="text-gray-500">Subscription</span>');
                }

                $lease = $invoice->lease;
                if (!$lease || !$lease->leasable) {
                    return new HtmlString('<span class="text-gray-500">Tenant Lease</span>');
                }

                $model = $lease->leasable;
                $linkClass = 'font-semibold text-indigo-600 hover:text-indigo-900 hover:underline';

                if ($model instanceof Property) {
                    $url = route('admin.properties.show', $model->id);
                    $propertyName = e($model->display_name);
                    return new HtmlString("Property: <a href=\"{$url}\" class=\"{$linkClass}\">{$propertyName}</a>");
                }

                if ($model instanceof Unit) {
                    $url = route('admin.units.show', $model->id);
                    $unitName = e($model->display_name);
                    
                    $propertyText = '';
                    if ($model->property) {
                        $propertyUrl = route('admin.properties.show', $model->property->id);
                        $propertyName = e($model->property->display_name);
                        $propertyText = " <span class=\"text-gray-400\">(<a href=\"{$propertyUrl}\" class=\"{$linkClass}\">{$propertyName}</a>)</span>";
                    }

                    return new HtmlString("Unit: <a href=\"{$url}\" class=\"{$linkClass}\">{$unitName}</a>{$propertyText}");
                }

                if ($model instanceof Room) {
                    $url = route('admin.rooms.show', $model->id);
                    $roomNo = e($model->display_name);
                    return new HtmlString("Room: <a href=\"{$url}\" class=\"{$linkClass}\">{$roomNo}</a>");
                }

                return new HtmlString('<span class="text-gray-500">Tenant Lease</span>');
            })(),
        ];
    }
}
