<?php

namespace App\Services;

use App\FeeTypeCategory;
use App\Models\{DocumentTemplate, FeeType, Invoice, Lease, Property, User, Utility, UtilityAllocation, UtilityCorrection, Unit, Room};
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class UtilityInvoiceService
{
    private function invoiceNumber(User $manager): string
    {
        do {
            $number = app(DocumentSequenceService::class)->generateInvoiceNumber($manager);
        } while (Invoice::withTrashed()->where('invoice_no', $number)->exists());
        return $number;
    }

    public function preview(User $manager, string $month): array
    {
        Validator::make(['month' => $month], ['month' => ['required', 'date_format:Y-m']])->validate();
        return DB::transaction(function () use ($manager, $month) {
            User::whereKey($manager->id)->lockForUpdate()->firstOrFail();
            return $this->prepare($manager, $month);
        });
    }

    private function eligibleLease(?Lease $lease, User $manager, string $from, string $to): bool
    {
        return $lease && !$lease->cancelled_at && in_array($lease->status, ['New', 'Renew', 'Check Out', 'End'])
            && $lease->tenant?->user && $lease->start_date && $lease->start_date->toDateString() <= $from
            && !collect([$lease->end_date, $lease->checked_out_at, $lease->agreement_ended_at])->filter()->contains(fn ($d) => $d->toDateString() < $to)
            && app(LeaseManagementResolver::class)->resolve($lease)?->id === $manager->id;
    }

    private function rateSignature(array $tariff): array
    {
        $method = $tariff['calculation'] ?? null;
        if (!in_array($method, ['blocks', 'flat', 'whole_usage'], true) || !is_array($tariff['tiers'] ?? null)) {
            throw ValidationException::withMessages(['tariff' => 'The legacy rate schedule is incomplete.']);
        }
        $signature = [$method, $tariff['minimum_policy'] ?? ($method === 'flat' ? 'none' : 'monthly')];
        foreach (['minimum_charge', 'capacity_rate', 'network_rate', 'fixed_charge'] as $field) {
            $signature[] = UtilityDecimal::scaled($tariff[$field] ?? '0', 6);
        }
        $signature[] = isset($tariff['fixed_waiver_up_to']) ? UtilityDecimal::scaled($tariff['fixed_waiver_up_to'], 3) : null;
        foreach ($tariff['tiers'] as $tier) {
            if (!is_array($tier) || !array_key_exists('limit', $tier) || !isset($tier['rate'])) {
                throw ValidationException::withMessages(['tariff' => 'The legacy rate blocks are incomplete.']);
            }
            $signature[] = [$tier['limit'] === null || $tier['limit'] === '' ? null : UtilityDecimal::scaled($tier['limit'], 3),
                UtilityDecimal::scaled($tier['rate'], 6)];
        }
        return $signature;
    }

    private function legacySnapshot(Utility $record, array $plan, ?string $from, ?string $to): ?array
    {
        $original = $record->calculation_details ?? [];
        $savedTariff = $original['tariff'] ?? null;
        $service = $record->utilityService;
        if (array_key_exists('schema_version', $original) || !is_array($savedTariff) || $record->status !== 'confirmed'
            || $record->utility_tariff_version_id || isset($savedTariff['tariff_version_id']) || array_key_exists('final_amount', $original)
            || $service->billing_scope !== 'individual' || $service->billing_method !== 'metered'
            || $record->allocations->isNotEmpty() || $record->invoice_item_id || $record->utility_meter_event_id
            || $record->applied_rate !== null || $record->amount === null || !empty($original['adjustments'])
            || !empty($original['review_reason']) || !$from || !$to || $from > $to || $to > today()->toDateString()
            || $record->prev_reading === null || $record->curr_reading === null) return null;

        // Older entry screens stored date-only measurements, including same-day readings.
        // Validate their existing figures and charge; never invent dates or change later readings.
        if ($service->meterEvents->contains(fn ($event) => $event->event_date->toDateString() >= $from
            && $event->event_date->toDateString() <= $to)) return null;
        $tariff = app(UtilityTariffManagementService::class)->resolveTimeline($plan, $service->id, $from, $to);
        if (!($tariff['billable'] ?? false)) return null;
        try {
            if ($this->rateSignature($savedTariff) !== $this->rateSignature($tariff)) return null;
            $calculator = app(UtilityCalculationService::class);
            $usage = $calculator->consumption($record->prev_reading, $record->curr_reading);
            if ($record->consumption !== null && $record->consumption !== $usage) return null;
            $calculation = $calculator->calculate($tariff, $usage);
        } catch (ValidationException $exception) {
            return null;
        }
        if ($calculation['amount'] !== $record->amount) return null;
        return $calculation + ['schema_version' => 2, 'tariff' => $tariff, 'tariff_id' => $tariff['tariff_id'],
            'tariff_version_id' => $tariff['tariff_version_id'], 'tariff_version' => $tariff['version'],
            'final_amount' => $record->amount, 'billing_period' => $record->period->toDateString(),
            'previous' => $record->prev_reading, 'current' => $record->curr_reading,
            'previous_date' => $from, 'current_date' => $to, 'billing_from' => $from, 'billing_to' => $to,
            'unit' => 'm3', 'calculation_origin' => 'validated_legacy_charge', 'legacy_original_snapshot' => $original];
    }

    private function prepare(User $manager, string $month, bool $lock = false): array
    {
        $settings = app(SettingService::class)->getEffectiveSettings($manager->fresh());
        $payerMode = data_get($settings, 'utility_payer_config.value.mode', 'tenant_period');
        $skipMasters = (bool) data_get($settings, 'utility_payer_config.value.skip_master_meters', true);
        $issueDate = today()->toDateString();
        $dueDate = today()->addDays(SettingService::dueDateDays($settings))->toDateString();
        $records = Utility::where('type', 'water')->whereDate('period', $month.'-01')
            ->whereHas('utilityService', fn ($q) => $q->forManagement($manager->id))
            ->with(['allocations' => fn ($q) => $q->orderBy('id'), 'allocations.invoiceItem.invoice:id,invoice_no,status',
                'invoiceItem.invoice:id,invoice_no,status', 'utilityService.meterEvents',
                'utilityService.location' => fn (MorphTo $morph) => $morph->morphWith([
                    Property::class => ['owner.owner'], Unit::class => ['property', 'owner.owner'], Room::class => ['unit.property', 'unit.owner.owner', 'owner.owner'],
                ])])->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $locationIds = $records->map(fn ($r) => $r->utilityService->location_id)->unique();
        $allocationLeaseIds = $records->flatMap(fn ($r) => $r->allocations->pluck('lease_id'))->filter()->unique();
        $leases = Lease::where(fn ($q) => $q->whereIn('leasable_id', $locationIds)->orWhereIn('id', $allocationLeaseIds))
            ->whereNull('cancelled_at')->with(['tenant.user', 'leasable'])->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $leaseMap = $leases->keyBy('id');
        $usedSubmeters = UtilityAllocation::where('management_user_id', $manager->id)->whereNull('superseded_at')->get()
            ->map(fn ($a) => data_get($a->snapshot, 'submeter_reading_id'))->filter()->all();
        $duplicates = $records->groupBy('utility_service_id')->filter(fn ($rows) => $rows->count() > 1)->keys();
        $issuedInvoices = $this->issuedInvoices($records);
        $masterIds = $skipMasters ? $this->masterMeterIds($manager, $records) : collect();
        $entries = []; $skipped = []; $generated = []; $fingerprints = []; $legacyPlan = null; $waiting = [];
        foreach ($records as $record) {
            $service = $record->utilityService;
            if (!$service->location || app(UtilitySetupService::class)->managerFor($service->location)?->id !== $manager->id) continue;
            [$from, $to] = UtilityAllocationService::interval($record);
            $matching = $leases->filter(fn ($lease) => $lease->leasable_type === $service->location_type
                && $lease->leasable_id === $service->location_id && $from && $to && $lease->start_date
                && $lease->start_date->toDateString() <= $to
                && !collect([$lease->end_date, $lease->checked_out_at, $lease->agreement_ended_at])->filter()->contains(fn ($d) => $d->toDateString() < $from));
            $reason = null; $candidates = []; $refundFingerprints = []; $ownerPayer = null;
            $snapshot = $record->calculation_details ?? []; $legacySnapshot = null;
            if (!array_key_exists('schema_version', $snapshot) && !$record->invoice_item_id && $record->amount !== null) {
                $legacyPlan ??= app(UtilityTariffManagementService::class)->timeline($manager);
                $legacySnapshot = $this->legacySnapshot($record, $legacyPlan, $from, $to);
                $snapshot = $legacySnapshot ?? $snapshot;
            }
            $consumption = $legacySnapshot['usage'] ?? $record->consumption;
            $method = $snapshot['method'] ?? data_get($snapshot, 'tariff.calculation');
            $unbilledShares = $record->allocations->contains(fn ($a) => $a->lease_id && $a->amount !== 0 && !$a->invoice_item_id);
            if ($issuedInvoices->has($record->id) && !$unbilledShares) {
                $generated[] = $this->locationFields($service->location) + ['reading_id' => $record->id, 'from' => $from, 'to' => $to,
                    'consumption' => $consumption, 'amount' => $record->amount, 'invoices' => $issuedInvoices->get($record->id)];
                continue;
            }
            if ($masterIds->has($service->id) && $service->billing_scope !== 'shared') continue;
            if ($record->isImportedHistory()) $reason = 'Imported history, already billed outside the system';
            elseif ($record->invoice_item_id) $reason = 'Invoice already generated';
            elseif ($service->trashed() || $service->status !== 'active' || !in_array($service->billing_method, ['metered', 'fixed'])) $reason = 'Meter is not active';
            elseif ($duplicates->contains($service->id)) $reason = 'Multiple readings for this meter and month need review';
            elseif (!empty($snapshot['review_reason'])) $reason = $snapshot['review_reason'];
            elseif ($record->status !== 'confirmed' || !$from || !$to || $record->amount === null) $reason = 'Save complete readings, dates and calculation first';
            elseif (($snapshot['schema_version'] ?? null) !== 2 || ($snapshot['final_amount'] ?? null) !== $record->amount) $reason = 'Saved charge snapshot needs provenance review';
            elseif (!data_get($snapshot, 'tariff.billable', false)) $reason = 'The applied official tariff needs verification or a contractual custom tariff';
            elseif (!in_array($method, ['fixed', 'actual_bill']) && ($record->prev_reading === null || $record->curr_reading === null
                || $consumption === null || $record->curr_reading_date?->gt(today()))) $reason = 'Complete valid physical meter readings before billing';
            elseif ($record->amount === 0) $reason = 'The amount is zero, so there is nothing to invoice';
            elseif (in_array($record->id, $usedSubmeters, true)) $reason = 'This submeter is already used by a shared-source allocation';
            elseif ($payerMode === 'owner_all') [$candidates, $reason] = $this->ownerShare($service, $manager, $from, $to, $snapshot['final_amount']);
            elseif ($service->billing_scope === 'shared') {
                $allocations = $record->allocations;
                if ($allocations->isEmpty()) $reason = 'Allocate this shared source charge to leases or vacancy shares first';
                elseif ($allocations->sum('amount') !== $record->amount || $allocations->contains(fn ($a) => $a->revision !== $record->allocation_revision
                    || !hash_equals(UtilityAllocationService::sourceHash($record), data_get($a->snapshot, 'source_hash', '')))) $reason = 'Allocation source changed; review and reallocate before billing';
                else foreach ($allocations as $allocation) {
                    if (!$allocation->lease_id || $allocation->amount === 0 || $allocation->invoice_item_id) continue;
                    $lease = $leaseMap->get($allocation->lease_id);
                    if (!$this->eligibleLease($lease, $manager, $allocation->from_date->toDateString(), $allocation->to_date->toDateString())) {
                        $reason = 'An allocated lease does not cover its approved interval'; break;
                    }
                    $candidates[] = ['allocation_id' => $allocation->id, 'lease' => $lease, 'amount' => $allocation->amount,
                        'from' => $allocation->from_date->toDateString(), 'to' => $allocation->to_date->toDateString(), 'allocation_method' => $allocation->method];
                }
                if (!$reason && !$candidates) $reason = 'Shared charge is invoiced, zero, or retained as a landlord vacancy share';
            } elseif ($method === 'actual_bill') $reason = 'Actual provider bills require an explicit shared allocation policy';
            elseif ($matching->isEmpty()) {
                // No lease on the metered place itself: the place (its owner) pays. Rooms or units inside
                // with their own meters are billed on those meters; shared meters use allocations instead.
                [$candidates, $reason] = $this->ownerShare($service, $manager, $from, $to, $snapshot['final_amount']);
            } else [$candidates, $reason] = $this->splitByLeaseDays($service, $matching, $manager, $from, $to, $snapshot['final_amount']);
            if (!$reason) foreach ($candidates as $index => $candidate) {
                if (!$candidate['lease']) continue;
                [$refunds, $reason] = $this->checkoutState($candidate['lease']);
                if ($reason) break;
                $refundFingerprints[] = $refunds->map->getAttributes()->all();
                $candidates[$index]['settlement_refund_id'] = $refunds->first(fn ($r) => $r->status === \App\Enums\RefundStatus::PAID)?->id;
            }
            $fingerprints[] = [$payerMode, $record->getAttributes(), $service->getAttributes(), $legacySnapshot,
                $matching->map(fn ($l) => [$l->getAttributes(), $l->tenant?->user?->name])->values()->all(),
                $record->allocations->map->getAttributes()->all(),
                array_map(fn ($c) => $c['lease'] ? [$c['lease']->getAttributes(), $c['lease']->tenant?->user?->name]
                    : ['owner', $c['owner']?->id, $c['owner']?->name, $c['amount']], $candidates), $refundFingerprints, $reason];
            if ($reason) {
                if ($this->canStillBeBilled($record, $manager, $usedSubmeters)) $waiting[$this->placeKey($service->location)] = true;
                $skipped[] = $this->locationFields($service->location) + ['location' => $service->location_label, 'reason' => $reason,
                    'reading_id' => $record->id, 'from' => $from, 'to' => $to, 'consumption' => $consumption, 'amount' => $record->amount];
                continue;
            }
            $allocationMap = $record->allocations->keyBy('id');
            $allocationWeight = $record->allocations->sum('weight');
            foreach ($candidates as $candidate) {
                $lease = $candidate['lease'];
                $owner = $candidate['owner'] ?? null;
                if (!$lease && !$owner) continue; // Unbilled owner days: kept as a landlord share only.
                $allocation = $candidate['allocation_id'] ? $allocationMap->get($candidate['allocation_id']) : null;
                $entries[] = ['reading_id' => $record->id, 'allocation_id' => $candidate['allocation_id'], 'service_id' => $service->id,
                    'payer_type' => $lease ? 'tenant' : 'owner', 'beneficiary_key' => $candidate['beneficiary_key'] ?? null,
                    'split' => $candidate['split'] ?? null, 'settlement_refund_id' => $candidate['settlement_refund_id'] ?? null,
                    // One invoice per payer per metered place; the place is the invoice's billable.
                    'group' => ($lease ? 'lease:'.$lease->id : 'owner:'.$owner->id).':'.$service->location_type.':'.$service->location_id,
                    'lease_id' => $lease?->id, 'tenant_id' => $lease?->tenant_id, 'owner_user_id' => $owner?->id, 'owner_id' => $owner?->owner?->id,
                    'tenant' => $lease ? $lease->tenant->user->name : $owner->name, 'location' => $service->location_label,
                ] + $this->locationFields($service->location) + [
                    'meter' => $service->meter_number ?: $service->id, 'from' => $candidate['from'], 'to' => $candidate['to'],
                    'previous' => $record->prev_reading, 'current' => $record->curr_reading, 'consumption' => $consumption,
                    'legacy_snapshot' => $legacySnapshot,
                    'tariff_method' => $method, 'tariff_kind' => data_get($snapshot, 'tariff.kind'),
                    'tariff_version' => data_get($snapshot, 'tariff.version'), 'allocation_method' => $candidate['allocation_method'],
                    'calculation_details' => $snapshot, 'source_amount' => $record->amount,
                    'allocation_weight' => $candidate['weight'] ?? $allocation?->weight,
                    'allocation_total_weight' => $candidate['total_weight'] ?? ($allocation ? $allocationWeight : null),
                    'amount' => $candidate['amount']];
            }
        }
        $charges = $this->ownerCharges($manager, $settings, $month, $entries, $records, $waiting, $skipMasters);
        $waitingCharges = array_values(array_filter($charges, fn ($charge) => $charge['waiting']));
        $charges = array_values(array_filter($charges, fn ($charge) => !$charge['waiting']));
        if ($charges) $fingerprints[] = ['owner_charges', $charges];
        $groups = collect($entries)->concat($charges)->groupBy('group');
        $wallet = app(SettingService::class)->allowsAutomaticWalletPayment($manager->fresh());
        return ['month' => $month, 'issue_date' => $issueDate, 'due_date' => $dueDate, 'entries' => $entries,
            'charges' => $charges, 'waiting_charges' => $waitingCharges,
            'skipped' => $skipped, 'generated' => $generated, 'lease_count' => $groups->count(), 'meter_count' => count(array_unique(array_column($entries, 'reading_id'))),
            'total' => array_sum(array_column($entries, 'amount')) + array_sum(array_column($charges, 'amount')), 'wallet_enabled' => $wallet,
            'digest' => hash('sha256', json_encode([$manager->id, $month, $issueDate, $dueDate, $wallet, $fingerprints]))];
    }

    public function generate(User $manager, string $month, string $digest, ?array &$walletSummary = null): int
    {
        $walletSummary = null;
        $result = DB::transaction(function () use ($manager, $month, $digest) {
            User::whereKey($manager->id)->lockForUpdate()->firstOrFail();
            $preview = $this->prepare($manager, $month, true);
            if (!hash_equals($digest, $preview['digest']) || (!$preview['entries'] && !$preview['charges'])) {
                throw ValidationException::withMessages(['invoices' => 'The readings or leases changed, or invoices were already generated. Open a fresh preview.']);
            }
            $fee = FeeType::where('category', FeeTypeCategory::UTILITY->value)->whereRaw('LOWER(name) = ?', ['water'])
                ->where(fn ($q) => $q->where('user_id', $manager->id)->orWhere('is_system', true))
                ->orderByRaw('CASE WHEN user_id = ? THEN 0 ELSE 1 END', [$manager->id])->first();
            if (!$fee && $preview['entries']) $fee = FeeType::create(['user_id' => $manager->id, 'category' => FeeTypeCategory::UTILITY,
                'name' => 'Water', 'original_price' => 0, 'sell_price' => 0, 'is_system' => false, 'is_active' => true]);
            if ($preview['entries'] && (!$fee->is_active || !app(SettingService::class)->isFeeTypeActive($fee, app(SettingService::class)->getEffectiveSettings($manager->fresh())))) {
                throw ValidationException::withMessages(['invoices' => 'Activate the Water fee type in Settings before generating invoices.']);
            }
            $template = DocumentTemplate::where('category', 'invoice')->where('status', 'active')
                ->where(fn ($q) => $q->where('user_id', $manager->id)->orWhereNull('user_id'))
                ->orderByRaw('user_id IS NULL')->first();
            $summary = null;
            $invoiceService = app(InvoiceService::class);
            $splitAllocations = $this->recordLeaseDaySplits($manager, $preview['entries']);
            // One invoice per payer and place: water lines, the linked owner charges, or both.
            $charges = collect($preview['charges'])->keyBy('group');
            $groups = collect($preview['entries'])->groupBy('group');
            foreach ($charges->keys()->diff($groups->keys()) as $group) $groups->put($group, collect());
            foreach ($groups as $group => $entries) {
                $charge = $charges->get($group);
                $first = $entries->first() ?? $charge;
                $lease = $first['lease_id'] ? Lease::whereKey($first['lease_id'])->lockForUpdate()->firstOrFail() : null;
                $adjustment = (bool) $first['settlement_refund_id'];
                $refunds = $lease ? app(RefundService::class)->assertInvoiceCreationAllowed($lease, $adjustment) : collect();
                $total = $entries->sum('amount') + ($charge['amount'] ?? 0);
                $names = array_merge($entries->isNotEmpty() ? ['Water charges'] : [], array_column($charge['items'] ?? [], 'name'));
                $invoice = Invoice::create(($lease ? [
                    'context' => Invoice::CONTEXT_TENANT, 'billable_type' => (new ($this->placeClass($first)))->getMorphClass(),
                    'billable_id' => $this->placeId($first), 'lease_id' => $lease->id, 'user_id' => $manager->id,
                ] : $this->ownerInvoiceAttributes($first)) + [
                    'document_template_id' => $template?->id,
                    'invoice_no' => $this->invoiceNumber($manager),
                    'type' => $adjustment ? 'adjustment' : ($charge ? Invoice::TYPE_OWNER_CHARGE : Invoice::TYPE_WATER), 'period' => $month.'-01', 'due_date' => $preview['due_date'],
                    'total_amount' => $total, 'amount_paid' => 0, 'amount_balance' => $total,
                    'status' => Invoice::STATUS_UNPAID, 'remarks' => implode(' and ', $names).' for '.$month.($adjustment ? ' (after checkout settlement)' : ''),
                ] + ($adjustment ? ['settlement_refund_id' => $first['settlement_refund_id'],
                    'adjustment_reason' => 'Water charges billed after the checkout refund was completed'] : []));
                foreach ($entries as $entry) {
                    $item = $invoice->items()->create(['fee_type_id' => $fee->id, 'amount' => $entry['amount'],
                        'description' => 'Water charges; '.$entry['from'].' to '.$entry['to']
                            .'; '.($entry['consumption'] ?? 'N/A').' m3; '.$entry['tariff_kind'].' '.$entry['tariff_method'].' v'.$entry['tariff_version']
                            .($entry['allocation_method'] ? '; allocation '.$entry['allocation_method'] : '')]);
                    $allocationId = $entry['allocation_id'] ?? $splitAllocations[$entry['reading_id']][$entry['beneficiary_key']] ?? null;
                    if ($allocationId) UtilityAllocation::findOrFail($allocationId)->update(['invoice_item_id' => $item->id]);
                    else {
                        $attributes = ['invoice_item_id' => $item->id, 'lease_id' => $lease?->id];
                        if ($entry['legacy_snapshot']) $attributes += [
                            'consumption' => $entry['consumption'],
                            'utility_tariff_version_id' => $entry['legacy_snapshot']['tariff_version_id'],
                            'calculation_details' => $entry['legacy_snapshot'] + ['calculated_at' => now()->toIso8601String()],
                        ];
                        Utility::findOrFail($entry['reading_id'])->update($attributes);
                    }
                }
                foreach ($charge['items'] ?? [] as $item) {
                    $invoice->items()->create(\Illuminate\Support\Arr::only($item, ['fee_type_id', 'description', 'amount']));
                }
                // A credit has nothing to collect; anything else follows the automatic wallet setting.
                $payment = $invoiceService->settleCreditInvoice($invoice) ? null : $invoiceService->applyWalletToNewInvoice($invoice, $manager);
                if ($payment) $summary = $invoiceService->mergeWalletPaymentSummary($summary, $payment);
                foreach ($refunds as $refund) app(RefundService::class)->refreshSettlement($refund);
            }
            return ['count' => $preview['lease_count'], 'wallet_summary' => $summary];
        }, 3);
        $walletSummary = $result['wallet_summary'];
        return $result['count'];
    }

    /**
     * Owner charges set to Manual and linked with Utilities Reading (Settings > Payment). A charge joins the owner's
     * water invoice for the same place. It gets its own invoice when the place has no water left to bill to the owner,
     * and waits while this month's water reading of the place can still be billed.
     */
    private function ownerCharges(User $manager, array $settings, string $month, array $entries, $records, array $waiting, bool $skipMasters): array
    {
        $charges = app(OwnerBillingService::class)->linkedCharges($manager, $settings,
            OwnerBillingService::LINK_UTILITIES_READING, \Carbon\Carbon::createFromFormat('!Y-m', $month));
        if ($charges->isEmpty()) return [];

        $imported = $records->filter->isImportedHistory()
            ->mapWithKeys(fn ($record) => [$record->utilityService->location_type.':'.$record->utilityService->location_id => true]);
        $unread = $this->unreadPlaces($manager, $records, $skipMasters);
        $waterGroups = collect($entries)->pluck('group')->flip();
        $rows = [];
        foreach ($charges as $charge) {
            [$place, $payer] = [$charge['place'], $charge['payer']];
            $key = $this->placeKey($place);
            // The month was already billed outside the system, before the readings were imported.
            if ($imported->has($key)) continue;
            $group = 'owner:'.$payer->id.':'.$key;
            $rows[] = ['group' => $group, 'waiting' => !$waterGroups->has($group) && (isset($waiting[$key]) || $unread->has($key)),
                'lease_id' => null, 'settlement_refund_id' => null, 'owner_user_id' => $payer->id, 'owner_id' => $payer->owner?->id,
                'tenant' => $payer->name, 'location' => $place->display_name, 'items' => $charge['items'],
                'amount' => array_sum(array_column($charge['items'], 'amount'))] + $this->locationFields($place);
        }
        return $rows;
    }

    /** False when a left-out reading will never become an invoice, so an owner charge must not wait for it. */
    private function canStillBeBilled(Utility $record, User $manager, array $usedSubmeters): bool
    {
        $service = $record->utilityService;
        return !$record->isImportedHistory() && !$record->invoice_item_id && !$service->trashed() && $service->status === 'active'
            && $service->billing_scope === 'individual' && !($record->status === 'confirmed' && $record->amount === 0)
            && !in_array($record->id, $usedSubmeters, true)
            && app(OwnerBillingService::class)->payerFor($service->location)?->id !== $manager->id;
    }

    /** Places whose own active water meter has no reading saved for the month. Master meters are never billed, so they don't count. */
    private function unreadPlaces(User $manager, $records, bool $skipMasters)
    {
        $services = \App\Models\UtilityService::forManagement($manager->id)->where('type', 'water')->where('status', 'active')
            ->where('billing_scope', 'individual')->whereIn('billing_method', ['metered', 'fixed'])
            ->whereNotIn('id', $records->pluck('utility_service_id'))->get();
        $masters = $skipMasters && $services->isNotEmpty()
            ? $this->masterMeterIds($manager, $services->map(fn ($service) => ['utility_service_id' => $service->id, 'utilityService' => $service]))
            : collect();
        return $services->reject(fn ($service) => $masters->has($service->id))
            ->mapWithKeys(fn ($service) => [$service->location_type.':'.$service->location_id => true]);
    }

    private function placeKey(\Illuminate\Database\Eloquent\Model $place): string
    {
        return $place->getMorphClass().':'.$place->getKey();
    }

    /**
     * Master meters: their usage is already billed on meters below them. A meter is a master when an
     * active sub-meter is linked to it, or when a unit or room inside its place has its own water meter.
     */
    private function masterMeterIds(User $manager, $records)
    {
        $ids = $records->pluck('utility_service_id')->unique();
        $linked = \App\Models\UtilityService::whereIn('parent_service_id', $ids)->where('status', 'active')->pluck('parent_service_id');
        $inner = \App\Models\UtilityService::forManagement($manager->id)->where('type', 'water')->where('status', 'active')
            ->whereIn('location_type', [Unit::class, Room::class])->with(['location' => fn (MorphTo $morph) => $morph->morphWith([Room::class => ['unit']])])->get();
        $places = [];
        foreach ($inner as $meter) {
            $location = $meter->location;
            if ($location instanceof Room) {
                $places[Unit::class.':'.$location->unit_id] = true;
                if ($location->unit?->property_id) $places[Property::class.':'.$location->unit->property_id] = true;
            } elseif ($location instanceof Unit && $location->property_id) {
                $places[Property::class.':'.$location->property_id] = true;
            }
        }
        $byPlace = $records->pluck('utilityService')->filter(fn ($service) => isset($places[$service->location_type.':'.$service->location_id]))->pluck('id');
        return $linked->merge($byPlace)->unique()->flip();
    }

    /** The whole charge billed to the metered place's owner. */
    private function ownerShare($service, User $manager, string $from, string $to, int $amount): array
    {
        $owner = app(OwnerBillingService::class)->payerFor($service->location);
        if (!$owner) return [[], 'No owner is set for this place'];
        if ($owner->id === $manager->id) return [[], 'The owner manages this place, so there is no one else to bill'];
        return [[['allocation_id' => null, 'lease' => null, 'owner' => $owner, 'amount' => $amount,
            'from' => $from, 'to' => $to, 'allocation_method' => null]], null];
    }

    /**
     * Tenant-period rule: each lease pays the days it covers in the reading period, the owner pays the
     * remaining days. Amounts are split by days with largest-remainder rounding so they total the charge.
     */
    private function splitByLeaseDays($service, $matching, User $manager, string $from, string $to, int $amount): array
    {
        $segments = [];
        foreach ($matching->sortBy(fn ($lease) => $lease->start_date->toDateString()) as $lease) {
            $end = collect([$lease->end_date, $lease->checked_out_at, $lease->agreement_ended_at])->filter()
                ->map(fn ($d) => $d->toDateString())->min();
            $segFrom = max($from, $lease->start_date->toDateString());
            $segTo = $end ? min($to, $end) : $to;
            if (!$this->eligibleLease($lease, $manager, $segFrom, $segTo)) {
                return [[], 'A lease on this place is not active, has no tenant login, or is not managed by this account'];
            }
            if ($segments && $segFrom < end($segments)['to']) {
                return [[], 'Two leases on this place overlap in this period; set the meter as shared and split it manually'];
            }
            $segments[] = ['lease' => $lease, 'from' => $segFrom, 'to' => $segTo, 'days' => $this->days($segFrom, $segTo)];
        }
        $total = $this->days($from, $to);
        if (count($segments) === 1 && $segments[0]['from'] === $from && $segments[0]['to'] === $to) {
            return [[['allocation_id' => null, 'lease' => $segments[0]['lease'], 'amount' => $amount,
                'from' => $from, 'to' => $to, 'allocation_method' => null]], null];
        }
        if ($total === 0) return [[], 'Same-day readings cannot be split between tenants and the owner'];
        $weights = [];
        foreach ($segments as $segment) if ($segment['days'] > 0) $weights[$segment['lease']->id] = $segment['days'];
        $ownerDays = $total - array_sum($weights);
        if (!$weights) return $this->ownerShare($service, $manager, $from, $to, $amount);
        if ($ownerDays > 0) $weights['owner'] = $ownerDays;
        $amounts = app(UtilityAllocationService::class)->distribute($amount, $weights);
        $owner = $ownerDays > 0 ? app(OwnerBillingService::class)->payerFor($service->location) : null;
        $candidates = [];
        foreach ($segments as $segment) {
            if ($segment['days'] <= 0) continue;
            $key = $segment['lease']->id;
            $candidates[] = ['allocation_id' => null, 'lease' => $segment['lease'], 'amount' => $amounts[$key],
                'from' => $segment['from'], 'to' => $segment['to'], 'allocation_method' => 'lease_days',
                'beneficiary_key' => $key, 'weight' => $segment['days'], 'total_weight' => $total, 'split' => $weights];
        }
        if ($ownerDays > 0) {
            // Owner days are always recorded; they are only invoiced when someone other than this account owns the place.
            $candidates[] = ['allocation_id' => null, 'lease' => null, 'owner' => $owner && $owner->id !== $manager->id ? $owner : null,
                'amount' => $amounts['owner'], 'from' => $from, 'to' => $to, 'allocation_method' => 'lease_days',
                'beneficiary_key' => 'owner', 'weight' => $ownerDays, 'total_weight' => $total, 'split' => $weights];
        }
        return [$candidates, null];
    }

    private function days(string $from, string $to): int
    {
        return (int) \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to));
    }

    /**
     * Checkout refunds lock new invoices on a lease. A completed (paid) refund still allows a linked
     * post-refund adjustment invoice; any refund in progress must go back to Draft first.
     */
    private function checkoutState(Lease $lease): array
    {
        try {
            return [app(RefundService::class)->assertInvoiceCreationAllowed($lease), null];
        } catch (ValidationException) {
        }
        try {
            $refunds = app(RefundService::class)->assertInvoiceCreationAllowed($lease, true);
        } catch (ValidationException $exception) {
            return [collect(), 'Checkout refund in progress: '.collect($exception->errors())->flatten()->first()];
        }
        if (!\Illuminate\Support\Facades\Gate::any(['super-admin', 'leases.create refund adjustment'])) {
            return [collect(), 'Checkout refund is completed: a post-refund adjustment needs the refund adjustment permission'];
        }
        return [$refunds, null];
    }

    /** Store lease-day splits as allocations so corrections and history track each payer's share. */
    private function recordLeaseDaySplits(User $manager, array $entries): array
    {
        $map = [];
        foreach (collect($entries)->where('allocation_method', 'lease_days')->groupBy('reading_id') as $readingId => $shares) {
            $reading = Utility::whereKey($readingId)->lockForUpdate()->firstOrFail();
            $first = $shares->first();
            $revision = $reading->allocation_revision + 1;
            $rows = collect($first['split'])->map(fn ($days, $key) => ['key' => (string) $key, 'days' => $days]);
            $amounts = app(UtilityAllocationService::class)->distribute($reading->amount, $first['split']);
            $periods = $shares->keyBy('beneficiary_key');
            foreach ($rows as $row) {
                $period = $periods->get($row['key']) ?? array_combine(['from', 'to'], UtilityAllocationService::interval($reading));
                $allocation = UtilityAllocation::create(['management_user_id' => $manager->id, 'utility_id' => $reading->id,
                    'revision' => $revision, 'beneficiary_key' => $row['key'], 'lease_id' => $row['key'] === 'owner' ? null : $row['key'],
                    'method' => 'lease_days', 'weight' => $row['days'], 'amount' => $amounts[$row['key']],
                    'from_date' => $period['from'], 'to_date' => $period['to'],
                    'created_by' => \Illuminate\Support\Facades\Auth::id() ?? $manager->id,
                    'reason' => 'Split by lease days (Who Pays the Water Bill setting)',
                    'snapshot' => ['schema_version' => 2, 'source_hash' => UtilityAllocationService::sourceHash($reading),
                        'source_charge' => $reading->calculation_details, 'source_amount' => $reading->amount,
                        'final_amount' => $amounts[$row['key']], 'basis' => ['days' => $row['days'], 'total_days' => array_sum($first['split'])],
                        'rounding' => 'largest_remainder_then_beneficiary_key']]);
                $map[$readingId][$row['key']] = $allocation->id;
            }
            $attributes = ['allocation_revision' => $revision];
            if ($first['legacy_snapshot']) $attributes += ['consumption' => $first['consumption'],
                'utility_tariff_version_id' => $first['legacy_snapshot']['tariff_version_id'],
                'calculation_details' => $first['legacy_snapshot'] + ['calculated_at' => now()->toIso8601String()]];
            $reading->update($attributes);
        }
        return $map;
    }

    /** Owner water invoice: billed to the metered place, paid by its owner. */
    private function ownerInvoiceAttributes(array $entry): array
    {
        $place = $this->placeClass($entry)::query()->lockForUpdate()->findOrFail($this->placeId($entry));
        $payer = app(OwnerBillingService::class)->payerFor($place);
        if (!$payer || $payer->id !== $entry['owner_user_id']) {
            throw ValidationException::withMessages(['invoices' => 'The owner of '.$entry['location'].' changed. Open a fresh preview.']);
        }
        $billing = app(OwnerBillingService::class);
        return ['context' => Invoice::CONTEXT_OWNER, 'billable_type' => $place->getMorphClass(), 'billable_id' => $place->getKey(),
            'lease_id' => null, 'user_id' => $payer->id, 'billed_to' => $billing->billedTo($place, $payer, $billing->placeLabel($place))];
    }

    private function placeClass(array $entry): string
    {
        return OwnerBillingService::TARGETS[strtolower($entry['location_type'])];
    }

    private function placeId(array $entry): string
    {
        return \Illuminate\Support\Str::afterLast($entry['group'], ':');
    }

    private function locationFields(Property|Unit|Room $location): array
    {
        return [
            'place' => $this->placeKey($location),
            'location_name' => $location->display_name,
            'location_type' => class_basename($location),
            'property_name' => match (true) {
                $location instanceof Property => $location->display_name,
                $location instanceof Unit => $location->property?->display_name,
                $location instanceof Room => $location->unit?->property?->display_name,
            },
        ];
    }

    /** Current issued invoices per reading, following utility corrections to their replacement invoice. */
    private function issuedInvoices($records)
    {
        $replacements = UtilityCorrection::whereIn('utility_id', $records->pluck('id'))->where('status', 'issued')
            ->with('replacementItem.invoice:id,invoice_no,status')->orderBy('id')->get()
            ->keyBy(fn ($c) => $c->utility_id.':'.$c->utility_allocation_id);
        return $records->mapWithKeys(function ($record) use ($replacements) {
            $items = $record->allocations->isNotEmpty()
                ? $record->allocations->map(fn ($a) => $replacements->get($record->id.':'.$a->id)?->replacementItem ?? $a->invoiceItem)
                : collect([$replacements->get($record->id.':')?->replacementItem ?? $record->invoiceItem]);
            $invoices = $items->filter()->map->invoice->filter()->unique('id')
                ->map(fn ($invoice) => ['id' => $invoice->id, 'invoice_no' => $invoice->invoice_no, 'status' => $invoice->status])->values()->all();
            return $invoices ? [$record->id => $invoices] : [];
        });
    }
}
