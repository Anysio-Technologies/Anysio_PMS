<?php

namespace App\Services;

use App\FeeTypeCategory;
use App\Models\{DocumentTemplate, FeeType, Invoice, InvoiceItem, Lease, LeaseCharge, LeaseChargeChange, User};
use App\Traits\RoleBasedDataTrait;
use Carbon\Carbon;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\ValidationException;

/**
 * Lease page > Modify Lease (current term).
 *
 * Corrections and amendments to the lease dates, agreement and charges. Money already invoiced
 * or paid is never rewritten: a recurring amount or frequency change ends the old charge and
 * starts a new one from an Effective From date, invoiced charges cannot be removed, dates can only
 * change while the term has no live invoice, and every save keeps a reason with the before/after
 * values in lease_charge_changes.
 */
class LeaseChargeService
{
    use RoleBasedDataTrait;

    public const KIND_DEPOSIT = 'deposit';
    public const KIND_RECURRING = 'recurring';
    public const KIND_ONE_TIME = 'one_time';
    public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'yearly'];

    private const CHARGE_CATEGORIES = [FeeTypeCategory::RENT, FeeTypeCategory::SERVICE, FeeTypeCategory::MANAGEMENT];

    public function __construct(
        private readonly InvoiceService $invoices,
        private readonly RefundService $refunds,
        private readonly SettingService $settings,
        private readonly RecurringInvoicePeriod $periods,
    ) {}

    /** Why the current term cannot be modified, or null when it can. */
    public function lockReason(Lease $lease): ?string
    {
        if ($lease->cancelled_at || strtolower((string) $lease->status) === 'cancelled') {
            return 'This lease is cancelled.';
        }
        if (!$lease->is_current) {
            return 'Only the current term can be modified.';
        }
        if ($lease->isComplete()) {
            return 'This lease is complete: it is checked out and the refund is paid.';
        }

        return null;
    }

    /** Why the start/end dates cannot change, or null when they can. */
    public function dateLockReason(Lease $lease): ?string
    {
        if ($lease->stamping_status) {
            return 'The agreement is stamped with these dates. Use Renew to extend, or Check Out to end early.';
        }
        if ($lease->invoices()->where('status', '!=', Invoice::STATUS_VOID)->exists()) {
            return 'Dates can only be corrected while this term has no invoice. Void its invoices first.';
        }

        return null;
    }

    public function agreementLockReason(Lease $lease): ?string
    {
        return $lease->stamping_status ? 'The agreement is already stamped and cannot be replaced.' : null;
    }

    /** What the Modify Lease window shows for the current term. */
    public function editorData(Lease $lease, ?User $user = null): array
    {
        $charges = $lease->charges()->with('feeType')->where('is_active', true)->get();
        $invoiced = InvoiceItem::whereIn('lease_charge_id', $charges->pluck('id'))
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', Invoice::STATUS_VOID))
            ->distinct()->pluck('lease_charge_id')->flip();
        $today = Carbon::today(config('app.timezone'));
        $user ??= get_effective_user();

        return [
            'lease_id' => $lease->id,
            'locked' => $this->lockReason($lease),
            'start_date' => $lease->start_date?->toDateString(),
            'end_date' => $lease->end_date?->toDateString(),
            'document_id' => (string) $lease->document_id,
            'date_lock' => $this->dateLockReason($lease),
            'agreement_lock' => $this->agreementLockReason($lease),
            'agreements' => $user ? $this->agreementTemplates($user)->map(fn ($template) => [
                'value' => (string) $template->id, 'label' => $template->title,
            ])->values()->all() : [],
            'charges' => $charges->map(fn (LeaseCharge $charge) => [
                'id' => $charge->id,
                'name' => $charge->feeType?->name ?? 'Charge',
                'description' => (string) $charge->description,
                'charge_type' => $charge->charge_type,
                'frequency' => (string) $charge->frequency,
                'type_label' => match ($charge->charge_type) {
                    LeaseCharge::TYPE_REFUNDABLE => 'Deposit',
                    LeaseCharge::TYPE_RECURRING => 'Recurring',
                    default => 'One-time',
                },
                'amount' => number_format($charge->amount / 100, 2, '.', ''),
                'period' => trim(($charge->effective_from ? 'From '.$charge->effective_from->format('d/m/Y') : '')
                    .($charge->effective_to ? ' to '.$charge->effective_to->format('d/m/Y') : '')),
                'ended' => (bool) ($charge->effective_to && $charge->effective_to->lt($today)),
                'invoiced' => $invoiced->has($charge->id),
            ])->values()->all(),
            'history' => $lease->chargeChanges()->with('user:id,name')->limit(10)->get()->map(fn (LeaseChargeChange $change) => [
                'when' => $change->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
                'by' => $change->user?->name ?? 'System',
                'reason' => $change->reason,
                'changes' => $change->changes,
            ])->all(),
        ];
    }

    /**
     * @param  array  $details  [start_date?, end_date?, document_id?]
     * @param  array  $existing  [charge_id => [description?, amount?, frequency?, effective_from?, stop_after?, remove?]]
     * @param  array  $added  list of [kind, fee_type_id, amount, description?, frequency?, effective_from?]
     */
    public function modify(Lease $lease, User $issuer, array $details, array $existing, array $added, string $reason): LeaseChargeChange
    {
        return DB::transaction(function () use ($lease, $issuer, $details, $existing, $added, $reason) {
            $lease = Lease::whereKey($lease->id)->lockForUpdate()->firstOrFail();
            if ($message = $this->lockReason($lease)) {
                throw ValidationException::withMessages(['lease' => $message]);
            }
            // Same lock as manual invoices: no changes once the checkout refund is past Draft.
            $activeRefunds = $this->refunds->assertInvoiceCreationAllowed($lease);

            $changes = $this->modifyDetails($lease, $issuer, $details);
            $charges = $lease->charges()->with('feeType')->lockForUpdate()->get()->keyBy('id');
            foreach ($existing as $chargeId => $input) {
                $charge = $charges->get($chargeId);
                if (!$charge) {
                    throw ValidationException::withMessages(['charges' => 'A charge does not belong to this lease. Reload the page and try again.']);
                }
                array_push($changes, ...$this->modifyExisting($lease, $charge, (array) $input));
            }
            foreach (array_values($added) as $index => $input) {
                $changes[] = $this->addCharge($lease, $issuer, (array) $input, $index, $charges->max('sort_order') ?? 0);
            }

            if (!$changes) {
                throw ValidationException::withMessages(['lease' => 'There are no changes to save.']);
            }

            $record = LeaseChargeChange::create([
                'lease_id' => $lease->id,
                'user_id' => Auth::id(),
                'reason' => trim($reason),
                'changes' => $changes,
            ]);

            foreach ($activeRefunds as $refund) {
                $this->refunds->refreshSettlement($refund);
            }

            return $record;
        }, 3);
    }

    /** Start/end date corrections and the agreement template. */
    private function modifyDetails(Lease $lease, User $issuer, array $details): array
    {
        $changes = [];
        $start = filled($details['start_date'] ?? null) ? Carbon::parse($details['start_date'])->startOfDay() : $lease->start_date;
        $end = filled($details['end_date'] ?? null) ? Carbon::parse($details['end_date'])->startOfDay() : $lease->end_date;
        $startChanged = !$start->equalTo($lease->start_date);
        $endChanged = $end && (!$lease->end_date || !$end->equalTo($lease->end_date));

        if ($startChanged || $endChanged) {
            if ($message = $this->dateLockReason($lease)) {
                throw ValidationException::withMessages(['start_date' => $message]);
            }
            if ($end && $end->lt($start)) {
                throw ValidationException::withMessages(['end_date' => 'The end date must be on or after the start date.']);
            }
            $parentEnd = $lease->parent_lease_id ? Lease::whereKey($lease->parent_lease_id)->value('end_date') : null;
            if ($parentEnd && $start->lte(Carbon::parse($parentEnd))) {
                throw ValidationException::withMessages(['start_date' => 'The start date must be after the previous term ended ('.Carbon::parse($parentEnd)->format('d/m/Y').').']);
            }
            $outside = $lease->charges()->where(fn ($q) => $q->whereDate('effective_from', '<', $start->toDateString())
                ->when($end, fn ($q) => $q->orWhereDate('effective_from', '>', $end->toDateString())))->exists();
            if ($outside) {
                throw ValidationException::withMessages(['start_date' => 'A charge starts outside the new dates. Change or remove that charge first.']);
            }

            $before = $lease->start_date->format('d/m/Y').' to '.($lease->end_date?->format('d/m/Y') ?? '-');
            $updates = ['start_date' => $start->toDateString(), 'end_date' => $end?->toDateString()];
            // A corrected end date in the future reopens a term the daily job had marked End.
            if (strtolower((string) $lease->status) === 'end' && $end && $end->gte(Carbon::today(config('app.timezone')))) {
                $updates['status'] = $lease->parent_lease_id ? 'Renew' : 'New';
                $updates['is_pending_renewal'] = false;
            }
            $lease->update($updates);
            $changes[] = $this->change('dates', 'Lease', $before, $start->format('d/m/Y').' to '.($end?->format('d/m/Y') ?? '-'));
        }

        $documentId = (string) ($details['document_id'] ?? '');
        if ($documentId !== '' && $documentId !== (string) $lease->document_id) {
            if ($message = $this->agreementLockReason($lease)) {
                throw ValidationException::withMessages(['document_id' => $message]);
            }
            $template = $this->agreementTemplates($issuer)->firstWhere('id', $documentId);
            if (!$template) {
                throw ValidationException::withMessages(['document_id' => 'Choose an active agreement template of your account.']);
            }
            $before = DocumentTemplate::whereKey($lease->document_id)->value('title');
            $lease->update(['document_id' => $template->id]);
            $changes[] = $this->change('agreement', 'Lease', $before, $template->title);
        }

        return $changes;
    }

    private function agreementTemplates(User $user)
    {
        return $this->applyOwnershipFilter(
            DocumentTemplate::query()->where('category', 'agreement')->where('status', 'active'), $user, 'user_id'
        )->get(['id', 'title']);
    }

    private function modifyExisting(Lease $lease, LeaseCharge $charge, array $input): array
    {
        $name = $this->chargeName($charge);
        if (filter_var($input['remove'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            if ($this->invoicedQuery($charge)->exists()) {
                throw ValidationException::withMessages(['charges' => "{$name} is already on an invoice and cannot be removed. Void the invoice, or stop the charge with an end date."]);
            }
            $charge->delete();

            return [$this->change('removed', $name, $this->snapshot($charge), null)];
        }

        $changes = [];
        $description = trim((string) ($input['description'] ?? $charge->description));
        if ($description !== (string) $charge->description) {
            $before = $charge->description;
            $charge->update(['description' => $description]);
            $changes[] = $this->change('description', $name, $before, $description);
        }

        $newAmount = isset($input['amount']) && $input['amount'] !== '' ? $this->cents($input['amount']) : $charge->amount;
        $newFrequency = filled($input['frequency'] ?? null) ? $input['frequency'] : $charge->frequency;
        $stopAfter = filled($input['stop_after'] ?? null) ? Carbon::parse($input['stop_after'])->startOfDay() : null;
        $termsChanged = $newAmount !== $charge->amount || $newFrequency !== $charge->frequency;
        if (!$termsChanged && !$stopAfter) {
            return $changes;
        }
        if (!$charge->isRecurring()) {
            throw ValidationException::withMessages(['charges' => "Only recurring charges can change amount, frequency or stop. {$name} is billed once: void its invoice and add a new charge instead."]);
        }
        if (!in_array($newFrequency, self::FREQUENCIES, true)) {
            throw ValidationException::withMessages(['charges' => "Choose a valid frequency for {$name}."]);
        }

        if ($termsChanged) {
            $before = $this->money($charge->amount).' '.$charge->frequency;
            $after = $this->money($newAmount).' '.$newFrequency;
            if (!$this->invoicedQuery($charge)->exists()) {
                // Never billed: correct it in place.
                $charge->update(['amount' => $newAmount, 'frequency' => $newFrequency]);
                $changes[] = $this->change('changed', $name, $before, $after);
            } else {
                $from = filled($input['effective_from'] ?? null) ? Carbon::parse($input['effective_from'])->startOfDay() : null;
                $anchor = $charge->effective_from ?? $lease->start_date;
                if (!$from || $from->lte($anchor) || ($lease->end_date && $from->gt($lease->end_date))) {
                    throw ValidationException::withMessages(['charges' => "Choose an Effective From date for {$name} after ".$anchor->format('d/m/Y').($lease->end_date ? ' and on or before '.$lease->end_date->format('d/m/Y') : '').'.']);
                }
                // The new line must start exactly where an old billing period starts: no gap, no double billing.
                $period = $this->periods->containing($anchor, $from, $charge->frequency);
                if (!$period || !$period->equalTo($from)) {
                    $next = $period ? $this->periods->next($anchor, $period, $charge->frequency) : null;
                    throw ValidationException::withMessages(['charges' => "Effective From for {$name} must be the start of a billing period"
                        .($next ? ', for example '.$next->format('d/m/Y') : '').'.']);
                }
                $this->assertNotBilledFrom($charge, $from, $name);
                $successor = $charge->replicate(['next_billing_date']);
                $successor->fill([
                    'amount' => $newAmount, 'frequency' => $newFrequency,
                    'effective_from' => $from->toDateString(), 'effective_to' => $stopAfter?->toDateString(),
                ]);
                $successor->save();
                $charge->update(['effective_to' => $from->copy()->subDay()->toDateString()]);
                $changes[] = $this->change('changed', $name, $before, $after.' from '.$from->format('d/m/Y'));
                $stopAfter = null; // Applied to the new line.
            }
        }

        if ($stopAfter) {
            $start = $charge->effective_from ?? $lease->start_date;
            if ($stopAfter->lt($start)) {
                throw ValidationException::withMessages(['charges' => "The stop date for {$name} must be on or after ".$start->format('d/m/Y').'.']);
            }
            $this->assertNotBilledFrom($charge, $stopAfter->copy()->addDay(), $name);
            $before = $charge->effective_to?->format('d/m/Y');
            $charge->update(['effective_to' => $stopAfter->toDateString()]);
            $changes[] = $this->change('stopped', $name, $before, 'Last billing period starts on or before '.$stopAfter->format('d/m/Y'));
        }

        return $changes;
    }

    private function addCharge(Lease $lease, User $issuer, array $input, int $index, int $lastSort): array
    {
        $kind = $input['kind'] ?? null;
        $feeType = FeeType::forAccount($issuer->id)->active()->find($input['fee_type_id'] ?? null);
        $category = $feeType?->category instanceof \BackedEnum ? $feeType->category->value : $feeType?->category;
        $allowed = $kind === self::KIND_DEPOSIT
            ? [FeeTypeCategory::DEPOSIT->value]
            : array_map(fn ($case) => $case->value, self::CHARGE_CATEGORIES);
        if (!$feeType || !in_array($category, $allowed, true) || !in_array($category, FeeTypeService::allowedCategories(), true)
            || !$this->settings->isFeeTypeActive($feeType, null, $issuer->id)) {
            throw ValidationException::withMessages(["new_charges.$index.fee_type_id" => 'Choose an active fee type that matches the charge.']);
        }

        $amount = $this->cents($input['amount'] ?? 0);
        $description = trim((string) ($input['description'] ?? ''));
        $base = [
            'lease_id' => $lease->id,
            'fee_type_id' => $feeType->id,
            'description' => $description,
            'amount' => $amount,
            'is_active' => true,
            'sort_order' => $lastSort + $index + 1,
        ];

        if ($kind === self::KIND_RECURRING) {
            $from = Carbon::parse($input['effective_from'])->startOfDay();
            if ($from->lt($lease->start_date) || ($lease->end_date && $from->gt($lease->end_date))) {
                throw ValidationException::withMessages(["new_charges.$index.effective_from" => 'The start date must be within the lease dates.']);
            }
            $charge = LeaseCharge::create($base + [
                'charge_type' => LeaseCharge::TYPE_RECURRING,
                'frequency' => $input['frequency'],
                'effective_from' => $from->toDateString(),
            ]);

            return $this->change('added', $this->chargeName($charge), null,
                $this->money($amount).' '.$input['frequency'].' from '.$from->format('d/m/Y').' (billed by recurring invoices)');
        }

        $charge = LeaseCharge::create($base + [
            'charge_type' => $kind === self::KIND_DEPOSIT ? LeaseCharge::TYPE_REFUNDABLE : LeaseCharge::TYPE_ONE_TIME,
            'frequency' => 'one_time',
        ]);
        $name = $this->chargeName($charge);

        // Deposits and one-time charges are billed today. A deposit paid before the system was
        // used is then settled with Record Payment, using the date it was really received.
        $invoice = $this->invoices->createInitialInvoiceForLease($lease, $issuer, $charge->id, Carbon::today(config('app.timezone')))->first();

        return $this->change('added', $name, null, $this->money($amount).' billed on '.($invoice?->invoice_no ?? 'a new invoice'));
    }

    /** Invoices (not void) that already bill this charge. */
    private function invoicedQuery(LeaseCharge $charge)
    {
        return InvoiceItem::where('lease_charge_id', $charge->id)
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', Invoice::STATUS_VOID));
    }

    private function assertNotBilledFrom(LeaseCharge $charge, Carbon $from, string $name): void
    {
        if ($this->invoicedQuery($charge)->whereHas('invoice', fn ($q) => $q->whereDate('period', '>=', $from->toDateString()))->exists()) {
            throw ValidationException::withMessages(['charges' => "{$name} is already invoiced for a period from ".$from->format('d/m/Y').'. Void those invoices first, or choose a later date.']);
        }
    }

    private function chargeName(LeaseCharge $charge): string
    {
        $fee = $charge->feeType?->name ?? FeeType::find($charge->fee_type_id)?->name ?? 'Charge';

        return filled($charge->description) ? "{$fee} ({$charge->description})" : $fee;
    }

    private function snapshot(LeaseCharge $charge): string
    {
        return $this->money($charge->amount).' '.str_replace('_', ' ', (string) $charge->frequency);
    }

    private function change(string $action, string $charge, ?string $before, ?string $after): array
    {
        return compact('action', 'charge', 'before', 'after');
    }

    private function cents($amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function money(int $cents): string
    {
        return 'RM '.number_format($cents / 100, 2);
    }
}
