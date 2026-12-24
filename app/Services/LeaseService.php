<?php

namespace App\Services;
use Exception;
use Illuminate\Support\Facades\Auth;
use App\Traits\RoleBasedDataTrait;
use App\Models\{Lease, LeaseCharge, FeeType, Refund, AuditLog, Property, Unit, Room, User, Tenants, Owners, DocumentTemplate, Invoice};
use App\FeeTypeCategory;
use App\Enums\RefundStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;

class LeaseService
{
    use RoleBasedDataTrait;

    public function __construct(
        protected InvoiceService $invoiceService,
        protected BankAccountService $bankAccountService
    ) {
    }

    /**
     * Process New, Renew, Check Out and End Agreement.
     */
    public function process(User $user, array $data): Lease
    {
        try {
            return DB::transaction(function () use ($user, $data) {
                $status = $data['status'];

                // Get the previous lease when required
                $oldLease = $this->getOldLease($data);

                // 💡 NEW CHECK: If status is 'Renew', verify that all associated invoices are paid
                if ($status === 'Renew' && $oldLease) {
                    // Assuming your Lease model has an 'invoices' relation and a status field like 'paid'
                    $hasUnpaidInvoices = $oldLease->invoices()
                        ->whereNotIn('status', ['paid', 'void'])
                        ->exists();

                    if ($hasUnpaidInvoices) {
                        throw ValidationException::withMessages([
                            'error' => 'This lease cannot be renewed because there are still unpaid invoices associated with it.',
                        ]);
                    }
                }

                // Only a NEW lease consumes the subscription limit
                if ($status === 'New') {
                    $this->checkLeaseLimit($user);
                }

                // Resolve property / unit / room and tenant
                $context = $this->resolveLeaseContext($data, $oldLease);
                $data = $this->applyPremisesUseRule($user, $data, $context['leasable'], $status);

                // For Renew / Check Out / End Agreement,
                // the previous lease is no longer current
                if ($oldLease) {
                    $oldLease->update([
                        'is_current' => false,
                        'is_pending_renewal' => false,
                    ]);
                }

                // Update property / unit / room status
                $this->updateLeasableStatus(
                    $context['leasable'],
                    $status
                );

                // Create the new lease
                $newLease = $this->createLease(
                    $data,
                    $oldLease,
                    $context
                );

                
                // New and Renew require financial charges
                if (in_array($status, ['New', 'Renew'])) {

                    // 1. 建立租約的基準費用配置 (Charges)
                    $this->createLeaseCharges(
                        $newLease,
                        $data
                    );

                    // 🌟 2. 完美接合：利用 InvoiceService 自動生成首期帳單！
                    $this->invoiceService->createInitialInvoiceForLease(
                        $newLease, 
                        $user // Auth::user() 從 controller 傳進來的
                    );
                }

                Log::info('Lease processed successfully.', [
                    'status' => $status,
                    'lease_id' => $newLease->id,
                    'old_lease_id' => $oldLease?->id,
                ]);

                return $newLease;
            });
        } catch (\Throwable $e) {

            Log::error('Lease creation failed', [
                'message' => $e->getMessage(),
                'file'    => $e->getFile(),
                'line'    => $e->getLine(),
                'trace'   => $e->getTraceAsString(),
                'data'    => $data,
            ]);

            throw $e;
        }
    }

    protected function getOldLease(array $data): ?Lease
    {
        if ($data['status'] === 'New') {
            return null;
        }

        return Lease::with('leasable')->findOrFail($data['lease_id']);
    }

    protected function checkLeaseLimit(User $user): void
    {
        if ($user->role === 'admin') {
            return;
        }

        $management = $user->user_management;

        if (!$management || !$management->package) {
            throw ValidationException::withMessages([
                'error' => 'You do not have an active subscription package.',
            ]);
        }

        $package = $management->package;
        $baseLeaseLimit = (int) $package->base_lease;
        $extraLeaseLimit = (int) $management->extra_lease;
        $totalLeaseLimit = $baseLeaseLimit + $extraLeaseLimit;

        $currentLeaseCount = Lease::where('is_current', true)
            ->whereIn('status', ['New', 'Renew', 'End'])
            ->whereHas('tenant', function ($query) use ($user) {
                $query->where('created_by', $user->id);
            })
            ->count();

        if ($currentLeaseCount >= $totalLeaseLimit) {
            throw ValidationException::withMessages([
                'error' => "Limit Reached: Your current package ({$package->name}) only allows {$totalLeaseLimit} leases.",
            ]);
        }
    }

    protected function resolveLeaseContext(array $data, ?Lease $oldLease): array
    {
        if ($data['status'] !== 'New') {
            return [
                'leasable' => $oldLease->leasable,
                'leasable_type' => $oldLease->leasable_type,
                'leasable_id' => $oldLease->leasable_id,
                'tenant_id' => $oldLease->tenant_id,
            ];
        }

        $selection = $data['lease_selection'];

        $leasableType = match ($selection) {
            'property' => Property::class,
            'unit' => Unit::class,
            'room' => Room::class,
        };

        $leasableId = match ($selection) {
            'property' => $data['property_id'] ?? null,
            'unit' => $data['unit_id'] ?? null,
            'room' => $data['room_id'] ?? null,
        };

        if (!$leasableId) {
            throw ValidationException::withMessages([
                'lease_selection' => 'Please select a valid property, unit or room.',
            ]);
        }

        $leasable = $leasableType::find($leasableId);

        if (!$leasable) {
            throw ValidationException::withMessages([
                'lease_selection' => 'Property, unit or room not found.',
            ]);
        }

        return [
            'leasable' => $leasable,
            'leasable_type' => $leasableType,
            'leasable_id' => $leasableId,
            'tenant_id' => $data['tenant_id'],
        ];
    }

    protected function updateLeasableStatus($leasable, string $status): void
    {
        $targetStatus = match ($status) {
            'Check Out' => 'Maintenance',
            'End' => 'Vacant',
            default => 'Occupied',
        };

        $leasable->propagateStatus($targetStatus);

        $leasable->update([
            'status' => $targetStatus,
        ]);

        if (in_array($status, ['Check Out', 'End'])) {
            $leasable->syncStatus();
        }
    }

    protected function createLease(array $data, ?Lease $oldLease, array $context): Lease
    {
        $status = $data['status'];

        $startDate = in_array($status, ['New', 'Renew'])
            ? $this->parseDate($data['start_date'] ?? null)
            : $oldLease?->start_date;

        $endDate = in_array($status, ['New', 'Renew'])
            ? $this->parseDate($data['end_date'] ?? null)
            : $oldLease?->end_date;

        $checkedOutAt = $status === 'Check Out'
            ? $this->parseDate($data['checked_out_at'] ?? null)
            : null;

        $agreementEndedAt = $status === 'End'
            ? $this->parseDate($data['agreement_ended_at'] ?? null)
            : null;

        // Find if any charge fee type name contains daily, weekly, monthly, or yearly
        $termType = 'monthly'; // default fallback
        if (!empty($data['charges'])) {
            foreach ($data['charges'] as $charge) {
                $feeType = FeeType::find($charge['fee_type_id'] ?? null);
                if ($feeType) {
                    $name = strtolower($feeType->name);
                    if (str_contains($name, 'daily')) { $termType = 'daily'; break; }
                    if (str_contains($name, 'weekly')) { $termType = 'weekly'; break; }
                    if (str_contains($name, 'monthly')) { $termType = 'monthly'; break; }
                    if (str_contains($name, 'yearly')) { $termType = 'yearly'; break; }
                }
            }
        }

        return Lease::create([
            'parent_lease_id' => $oldLease?->id,
            'document_id' => in_array($status, ['New', 'Renew'])
                ? ($data['document_id'] ?? null)
                : $oldLease?->document_id,
            'refund_document_id' => $status === 'Check Out'
                ? ($data['refund_document_id'] ?? null)
                : null,
            'is_current' => true,
            'leasable_type' => $context['leasable_type'],
            'leasable_id' => $context['leasable_id'],
            'tenant_id' => $context['tenant_id'],
            'start_date' => $startDate,
            'end_date' => $endDate,
            'checked_out_at' => $checkedOutAt,
            'agreement_ended_at' => $agreementEndedAt,
            'term_type' => in_array($status, ['New', 'Renew'])
                ? $termType
                : $oldLease?->term_type,
            // A renewal keeps the previous use unless staff enter a new one.
            'premises_use' => in_array($status, ['New', 'Renew'])
                ? (filled($data['premises_use'] ?? null) ? trim($data['premises_use']) : ($status === 'Renew' ? $oldLease?->premises_use : null))
                : $oldLease?->premises_use,
            'status' => $status,
        ]);
    }

    /**
     * Create multiple dynamic charges and deposits from the form array.
     */
    protected function createLeaseCharges(Lease $lease, array $data): void
    {
        if (empty($data['charges']) || !is_array($data['charges'])) {
            return;
        }

        $feeSettingsService = app(SettingService::class);
        $feeSettings = $feeSettingsService->getEffectiveSettings();
        foreach ($data['charges'] as $index => $chargeData) {
            $amount = (float) ($chargeData['amount'] ?? 0);

            if ($amount <= 0) {
                continue;
            }

            $feeType = FeeType::find($chargeData['fee_type_id']);
            if (!$feeType || !$feeSettingsService->isFeeTypeActive($feeType, $feeSettings)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['charges' => 'This fee type is inactive for your account.']);
            }
            $feeTypeName = $feeType->name;

            // Determine if it's refundable (deposit) or recurring/other fee
            $chargeType = match ($feeType?->category) {
                FeeTypeCategory::DEPOSIT => LeaseCharge::TYPE_REFUNDABLE,
                default => LeaseCharge::TYPE_RECURRING,
            };

            // Extract frequency from input, falling back to 'monthly' for recurring charges or 'one_time' for deposits
            $frequency = $chargeData['frequency'] ?? match (true) {
                $feeTypeName === 'Daily Rental' => 'daily',
                $feeTypeName === 'Weekly Rental' => 'weekly',
                $feeTypeName === 'Monthly Rental' => 'monthly',
                $feeTypeName === 'Yearly Rental' => 'yearly',
                $feeType?->category === FeeTypeCategory::MANAGEMENT => 'monthly',
                $feeType?->category === FeeTypeCategory::DEPOSIT => 'one_time',
                $feeType?->category === FeeTypeCategory::SERVICE => 'one_time',

                default => 'monthly',
            };

            if ($frequency === 'one_time') {
                $chargeType = $feeType?->category === FeeTypeCategory::DEPOSIT 
                    ? LeaseCharge::TYPE_REFUNDABLE 
                    : 'one_time';
            }

            // Set next_billing_date for recurring items starting from the lease start date (or today)
            $nextBillingDate = null;
            if ($chargeType === LeaseCharge::TYPE_RECURRING && $frequency !== 'one_time') {
                $startDate = $lease->start_date ? Carbon::parse($lease->start_date) : now();

                // If your initial invoice is generated upon lease creation, 
                // the *next* automated billing date should be one cycle after the start date:
                $nextBillingDate = match ($frequency) {
                    'daily'   => $startDate->copy()->addDay(),
                    'weekly'  => $startDate->copy()->addWeek(),
                    'monthly' => $startDate->copy()->addMonth(),
                    'yearly'  => $startDate->copy()->addYear(),
                    default   => $startDate->copy()->addMonth(),
                };
            }

            LeaseCharge::create([
                'lease_id' => $lease->id,
                'fee_type_id' => $chargeData['fee_type_id'],
                'description' => filled($chargeData['description'] ?? null) ? $chargeData['description'] : '',
                'amount' => (int) round($amount * 100), // Stored in cents
                'charge_type' => $chargeType,
                'frequency' => $frequency,
                'next_billing_date' => $nextBillingDate,
                'is_active' => true,
                'sort_order' => $index + 1,
            ]);
        }
    }

    protected function parseDate(?string $date): ?string
    {
        if (!$date) {
            return null;
        }

        return Carbon::parse($date)->format('Y-m-d');
    }

    /** Raw cents for optional preview formatting; never parse formatted agreement tokens. */
    public function getAgreementRentalBasis(Lease $lease): array
    {
        $charges = $lease->charges;
        $rent = $charges->filter(fn ($c) => $c->feeType?->category === FeeTypeCategory::RENT);
        $failure = fn ($message) => ['cents' => null, 'frequency' => null, 'error' => $message];
        if ($rent->isNotEmpty()) {
            $frequencies = $rent->pluck('frequency')->unique()->values();
            if ($frequencies->count() !== 1) {
                return $failure('Rental charges have multiple frequencies. A unique rental amount cannot be determined.');
            }
            $frequency = $frequencies[0];
            $amounts = $rent->map(fn ($charge) => $charge->getAttributes()['amount'] ?? null);
        } elseif ($charges->isEmpty()) {
            // Same legacy fallback as getAgreementVariables, with an explicit recorded frequency.
            $frequency = $lease->term_type;
            $amounts = collect([$lease->getAttributes()['rent_price'] ?? null]);
        } else {
            return $failure('Rental charge data is missing. No rental amount can be determined.');
        }
        if (!in_array($frequency, ['daily', 'monthly', 'yearly'], true)) {
            return $failure('Rental frequency is missing or unsupported. Expected daily, monthly or yearly.');
        }
        if ($amounts->contains(fn ($amount) => !is_scalar($amount) || !preg_match('/^\d+$/D', (string) $amount))) {
            return $failure('Rental amount is missing or invalid.');
        }
        $cents = $amounts->sum();
        if ($cents > 9007199254740991) {
            return $failure('Rental amount exceeds the supported exact amount range.');
        }
        return ['cents' => (int) $cents, 'frequency' => $frequency, 'error' => null];
    }

    /** The lease and every earlier term it renews, newest first. */
    private function leaseTerms(Lease $lease): \Illuminate\Support\Collection
    {
        $terms = collect([$lease]);
        $visitedLeaseIds = [(string) $lease->getKey() => true];

        for ($term = $lease; $term->parent_lease_id && !isset($visitedLeaseIds[(string) $term->parent_lease_id]); $term = $parent) {
            $parent = Lease::with('charges.feeType')->find($term->parent_lease_id);
            if (!$parent) {
                break;
            }
            $visitedLeaseIds[(string) $parent->getKey()] = true;
            $terms->push($parent);
        }

        return $terms;
    }

    /** Read-only variables shared by every live agreement preview and its PDF. */
    public function getAgreementVariables(Lease $lease): array
    {
        $leasable = $lease->leasable;
        $unit = $leasable instanceof Room ? $leasable->unit : ($leasable instanceof Unit ? $leasable : null);
        $property = $leasable instanceof Property ? $leasable : $unit?->property;
        $leasableType = $leasable
            ? class_basename($leasable)
            : class_basename((string) $lease->leasable_type);
        $leasableName = $leasable?->display_name;
        // Match each asset's existing detail/list display through its model attribute.
        $servicePackage = match (true) {
            $leasable instanceof Property => $leasable->type,
            $leasable instanceof Unit => $leasable->type,
            $leasable instanceof Room => $leasable->room_type,
            default => null,
        };
        $servicePackage = filled($servicePackage) ? $servicePackage : 'Not recorded';
        // Compatibility default is the original Description in AntzCustomTemplate's TENANT agreement.
        // Existing hardcoded templates remain untouched by this additional variable.
        $servicePackageDescription = match (strtoupper(trim($servicePackage))) {
            'WIFI UNIT' => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER, FACILITY ALLOWANCE & HIGH SPEED WIFI',
            'WIFI ZONE' => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER, FACILITY ALLOWANCE, CCTV, FACILITY ROOM & HIGH SPEED WIF',
            'STANDARD UNIT' => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER & FACILITY ALLOWANCE',
            'PREMIUM UNIT' => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER, FACILITY ALLOWANCE, CCTV, FACILITY ROOM & HIGH SPEED WIFI',
            default => 'CUSTOMER SERVICE (9AM-5.30PM), INDAH WATER,FACILITY ALLOWANCE, CCTV, FACILITY ROOM &HIGH SPEED WIFI',
        };
        $owner = $unit?->owner ?? $leasable?->owner;
        $charges = $lease->charges;
        $terms = $this->leaseTerms($lease);
        $money = function ($selected, string $legacy) use ($lease, $charges): string {
            if ($selected->isNotEmpty()) {
                return number_format($selected->sum('amount') / 100, 2);
            }
            // Legacy columns are cents too. Never turn an absent value into zero.
            $raw = $lease->getAttributes()[$legacy] ?? null;
            return $charges->isEmpty() && $raw !== null ? number_format($raw / 100, 2) : 'Not recorded';
        };
        $rent = $charges->filter(fn ($c) => $c->feeType?->category === FeeTypeCategory::RENT);
        $rentValue = $money($rent, 'rent_price');
        // Do not invent a monthly equivalent for daily/weekly/yearly agreements.
        if ($rent->isNotEmpty() && $rent->contains(fn ($c) => $c->frequency !== 'monthly')) {
            $rentValue = $rent->map(fn ($c) => number_format($c->amount / 100, 2).' ('.$c->frequency.')')->implode('; ');
        }
        // A renewal keeps the deposits collected on its earlier terms, so add up the
        // whole chain, as the Renew window and the refund do.
        // Same rule as the new-lease preview: a deposit counts as security or
        // utilities by its name ("Security & Utilities Deposit" counts in both).
        // deposit_amount keeps meaning every deposit on the lease.
        $depositMoney = function (string $word = '', ?string $legacy = null) use ($terms): string {
            $amounts = $terms->map(function (Lease $term) use ($word, $legacy) {
                $selected = $term->charges->filter(fn ($c) => $c->feeType?->category === FeeTypeCategory::DEPOSIT
                    && str_contains(strtolower((string) ($c->feeType?->name ?: $c->description)), $word));
                if ($selected->isNotEmpty()) {
                    return $selected->sum('amount');
                }

                // Legacy columns are cents too. Never turn an absent value into zero.
                return $legacy && $term->charges->isEmpty() ? ($term->getAttributes()[$legacy] ?? null) : null;
            })->reject(fn ($amount) => $amount === null);

            return $amounts->isEmpty() ? 'Not recorded' : number_format($amounts->sum() / 100, 2);
        };
        $address = trim($property?->full_address ?? '');
        $firstLease = $terms->last();

        $leasePeriod = $firstLease->start_date && $lease->end_date
            ? $firstLease->start_date->format('d/m/Y').' - '.$lease->end_date->format('d/m/Y')
            : 'N/A';

        return [
            'status' => $lease->status ?? 'N/A',
            'tenant_name' => $lease->tenant?->user?->name ?? 'N/A',
            'tenant_ic' => app(DocumentTemplateService::class)->identificationValue($lease->tenant, $lease->tenant?->user),
            'owner_name' => $owner?->name ?? 'N/A',
            'owner_ic' => app(DocumentTemplateService::class)->identificationValue($owner?->owner, $owner),
            'property_address' => $address ?: 'Not recorded',
            'premises_address' => $leasable ? (self::premisesAddress($leasable) ?: 'Not recorded') : 'Not recorded',
            'premises_use' => filled($lease->premises_use) ? $lease->premises_use : 'Not recorded',
            'owner_address' => filled($owner?->owner?->full_address) ? $owner->owner->full_address : 'Not recorded',
            'tenant_address' => self::tenantAddress($lease->tenant) ?? 'Not recorded',
            'unit_number' => $unit?->display_name ?? ($leasable instanceof Property ? 'N/A (whole property)' : 'Not recorded'),
            'unit_no' => $unit?->display_name ?? ($leasable instanceof Property ? 'N/A (whole property)' : 'Not recorded'),
            'property_type' => $leasableType ?: 'N/A',
            // These legacy agreement tokens denote the leased asset's Service Package.
            // Keep property_type above unchanged for its existing asset-kind usage.
            'leasable_type' => $servicePackage,
            'leasalable_type' => $servicePackage,
            'service_package' => $servicePackage,
            'service_package_description' => $servicePackageDescription,
            'property_name' => filled($leasableName) ? $leasableName : 'N/A',
            'rent_mode' => $lease->term_type ?? 'N/A',
            'rent_price' => $rentValue,
            'deposit_mode' => $lease->deposit_mode ?? 'N/A',
            'security_deposit' => $depositMoney('security', 'security_deposit'),
            'deposit_amount' => $depositMoney('', 'security_deposit'),
            'utilities_deposit' => $depositMoney('utilit', 'utilities_deposit'),
            'total_deposit' => $depositMoney(),
            'start_date' => $lease->start_date?->format('d/m/Y') ?? 'N/A',
            'start_date_formatted' => $lease->start_date?->format('dS F Y') ?? 'N/A',
            'end_date' => $lease->end_date?->format('d/m/Y') ?? 'N/A',
            'end_date_formatted' => $lease->end_date?->format('dS F Y') ?? 'N/A',
            'lease_term_words' => \App\Support\AgreementWords::term($lease->start_date, $lease->end_date) ?? 'N/A',
            'lease_period' => $leasePeriod,
            'check_out_date' => $lease->checked_out_at?->format('d/m/Y') ?? 'N/A',
            'check_out_status' => app(DocumentTemplateService::class)->checkOutStatus($lease->checked_out_at, $lease->end_date),
            'end_agreement_date' => $lease->agreement_ended_at?->format('d/m/Y') ?? 'N/A',
        ];
    }

    /**
     * Full address of the leased place for agreements: the unit/room number
     * followed by the unit's own address, or its property's address.
     */
    public static function premisesAddress(Property|Unit|Room $place): string
    {
        $unit = $place instanceof Room ? $place->unit : ($place instanceof Unit ? $place : null);
        $property = $place instanceof Property ? $place : $unit?->property;
        $unitAddress = $unit && filled($unit->address)
            ? implode(', ', array_filter([trim($unit->address), trim($unit->postcode.' '.$unit->city), trim((string) $unit->state)]))
            : null;
        $address = $unitAddress ?: trim((string) $property?->full_address);

        $names = [];
        if ($place instanceof Room) {
            $names[] = LeasableDisplayService::baseName($place);
        }
        if ($unit) {
            $names[] = LeasableDisplayService::baseName($unit);
        }
        // Skip a number the address already starts with, e.g. "12A-G, Pusat ...".
        $names = array_filter($names, fn ($name) => $name !== 'N/A' && stripos($address, $name) === false);

        return implode(', ', array_filter([...$names, $address]));
    }

    /** Tenant's own address, or the company address for a corporate tenant. */
    public static function tenantAddress(?Tenants $tenant): ?string
    {
        $address = filled($tenant?->address)
            ? $tenant->address
            : $tenant?->user?->companies?->first()?->address;

        return filled($address) ? preg_replace('/\s*\R\s*/', ', ', trim($address)) : null;
    }

    /** Invoices with money still owed that stop a lease being cancelled (oldest first, with items). */
    public function cancelBlockingInvoices(Lease $lease)
    {
        return $lease->invoices()
            ->where('amount_balance', '>', 0)
            ->whereNotIn('status', ['void'])
            ->with('items')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Cancel the lease. Unpaid invoices block it unless $voidUnpaid: then they are voided first,
     * in the same transaction (any amount already paid on them goes to the payer's wallet).
     */
    public function cancelLease(Lease $lease, ?string $reason = null, bool $voidUnpaid = false): void
    {
        if (!$lease->canBeCancelled()) {
            $state = strtolower(trim((string) $lease->status)) === 'check out' ? 'checked out' : strtolower((string) $lease->status);
            throw new Exception('This lease is ' . $state . ' and cannot be cancelled.');
        }

        // Guardrail: Check for outstanding unpaid invoices
        if (!$voidUnpaid && $this->cancelBlockingInvoices($lease)->isNotEmpty()) {
            throw new Exception('Cannot cancel lease with active outstanding unpaid invoices. Please settle or void them first.');
        }

        DB::transaction(function () use ($lease, $reason, $voidUnpaid) {
            if ($voidUnpaid) {
                foreach ($this->cancelBlockingInvoices($lease) as $invoice) {
                    $this->invoiceService->voidInvoice($invoice, 'Lease cancelled: ' . trim((string) $reason));
                }
            }

            $lease->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'cancelled_by' => Auth::id(),
                'cancellation_reason' => $reason,
                'is_current' => 0,
            ]);

            // If there is a previous lease, reactivate it. Otherwise, mark the unit vacant.
            if ($lease->parent_lease_id) {
                Lease::where('id', $lease->parent_lease_id)->update(['is_current' => 1]);
            } else {
                if ($lease->leasable) {
                    $lease->leasable->update(['status' => 'vacant']);
                }
            }
        });
    }

    /** Status a checked-out lease goes back to. Checkout overwrites it, so it is worked out from the term itself. */
    public function statusBeforeCheckout(Lease $lease): string
    {
        if ($lease->end_date && $lease->end_date->toDateString() < now()->toDateString()) {
            return 'End';
        }

        return $lease->parent_lease_id ? 'Renew' : 'New';
    }

    /**
     * Stops the undo, with the reason staff see, when the refund has moved on or the place is taken.
     * $nextTerm is the lease about to be linked as this one's renewal, so it does not count as taking the place.
     */
    public function assertCheckoutCanBeUndone(Lease $lease, ?Lease $nextTerm = null): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['lease' => $message]);

        if (strtolower(trim((string) $lease->status)) !== 'check out') {
            $fail('This lease is not checked out.');
        }

        $status = $lease->openRefunds()->latest('created_at')->first()?->status;
        match ($status) {
            null, RefundStatus::DRAFT => null,
            RefundStatus::PENDING => $fail('The refund is waiting for approval. Return it to Draft first, then undo the check-out.'),
            RefundStatus::APPROVED => $fail('The refund is approved. Revoke the approval first, then undo the check-out.'),
            RefundStatus::PAID => $fail('The refund is already paid, so this check-out cannot be undone. Create a new lease instead.'),
            default => $fail('This check-out cannot be undone at its current refund stage.'),
        };

        if (Lease::where('parent_lease_id', $lease->id)->whereNull('cancelled_at')->exists()) {
            $fail('This lease has a later term, so its check-out cannot be undone.');
        }

        // Older check-outs were saved as an extra row on top of the lease, with no charges of their own.
        $parent = $lease->parent_lease_id ? Lease::find($lease->parent_lease_id) : null;
        if ($parent && $parent->start_date?->toDateString() === $lease->start_date?->toDateString() && !$lease->charges()->exists()) {
            $fail('This is an older type of check-out record and cannot be undone here. Please contact Anysio support.');
        }

        if ($lease->is_current && $this->placeHasAnotherLease($lease, $nextTerm)) {
            $fail('This place already has another current lease, so the check-out cannot be undone.');
        }
    }

    /** Another running lease on the same place, on a place inside it, or on the unit / property that contains it. */
    private function placeHasAnotherLease(Lease $lease, ?Lease $nextTerm = null): bool
    {
        $place = $lease->leasable;
        if (!$place) {
            return false;
        }

        $places = [$place];
        $parent = $place;
        while (method_exists($parent, 'parentItem') && ($parent = $parent->parentItem()->first())) {
            $places[] = $parent;
        }
        $level = collect([$place]);
        while ($level->isNotEmpty()) {
            $level = $level->flatMap(fn ($item) => method_exists($item, 'childrenItems') ? $item->childrenItems()->get() : []);
            array_push($places, ...$level->all());
        }

        return Lease::whereKeyNot($lease->id)
            ->when($nextTerm, fn ($query) => $query->whereKeyNot($nextTerm->id))
            ->where('is_current', true)
            ->whereIn('status', ['New', 'Renew', 'End'])
            ->where(function ($query) use ($places) {
                foreach (collect($places)->groupBy(fn ($item) => $item->getMorphClass()) as $type => $items) {
                    $query->orWhere(fn ($q) => $q->where('leasable_type', $type)->whereIn('leasable_id', $items->pluck('id')));
                }
            })->exists();
    }

    /** Check-out charges still invoiced to the tenant; undoing the check-out does not void them. */
    public function keptCheckoutCharges(Lease $lease): array
    {
        $deductions = collect(app(CheckoutChargeService::class)->list($lease))
            ->map(fn ($charge) => ['invoice_no' => $charge['invoice_no'], 'description' => $charge['description'],
                'status' => $charge['status'], 'total' => $charge['total']]);
        $jobs = collect(app(MaintenanceService::class)->checkoutJobs($lease))
            ->filter(fn ($job) => $job['invoice_id'] && strtolower((string) $job['invoice_status']) !== Invoice::STATUS_VOID)
            ->map(fn ($job) => ['invoice_no' => $job['invoice_no'], 'description' => $job['number'].' - '.$job['title'],
                'status' => $job['invoice_status'], 'total' => $job['charge']]);

        return $deductions->concat($jobs)->values()->all();
    }

    /**
     * Put a lease that was checked out by mistake back to how it was. Its draft refund is cancelled, not
     * deleted, and invoices are left alone (check-out charges included).
     */
    public function undoCheckout(Lease $lease, string $reason, User $user): Lease
    {
        return DB::transaction(function () use ($lease, $reason, $user) {
            $lease = Lease::whereKey($lease->id)->lockForUpdate()->firstOrFail();
            Refund::where('lease_id', $lease->id)->lockForUpdate()->get();
            $this->assertCheckoutCanBeUndone($lease);
            if ($lease->is_current) {
                // A checked-out lease does not count towards the package, so its slot may be used by now.
                $this->checkLeaseLimit($user);
            }

            $status = $this->statusBeforeCheckout($lease);
            $this->cancelUndoneRefund($lease, $reason);

            $lease->update(['status' => $status, 'checked_out_at' => null, 'refund_document_id' => null]);
            // The reason is kept even when there was no refund to note it on.
            AuditLog::create([
                'user_id' => Auth::id(), 'event' => 'checkout_undone',
                'auditable_type' => Lease::class, 'auditable_id' => $lease->id,
                'old_values' => ['status' => 'Check Out'], 'new_values' => ['status' => $status, 'reason' => trim($reason)],
                'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
            ]);

            $place = $lease->leasable;
            if ($lease->is_current && $place && strtolower((string) $place->status) !== 'occupied') {
                $this->updateLeasableStatus($place, $status === 'End' ? 'Renew' : $status);
            }

            return $lease;
        }, 3);
    }

    /** The draft refund of an undone check-out is cancelled with a note, never deleted. */
    private function cancelUndoneRefund(Lease $lease, string $reason): void
    {
        $refund = $lease->openRefunds()->latest('created_at')->first();
        if ($refund) {
            $note = sprintf('[%s] Check-out undone by user %s: %s', now()->toDateTimeString(), Auth::id() ?? 'system', trim($reason));
            $refund->update([
                'status' => RefundStatus::CANCELLED,
                'internal_notes' => trim(($refund->internal_notes ?? '')."\n".$note),
            ]);
        }
    }

    /** Stops the link, with the reason, unless $next is really the term that follows the checked-out $previous. */
    public function assertCanLinkRenewal(Lease $previous, Lease $next): void
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['lease' => $message]);

        if ($previous->is($next)) {
            $fail('Choose two different leases.');
        }
        if ((string) $previous->tenant_id !== (string) $next->tenant_id) {
            $fail('The two leases have different tenants.');
        }
        if ($previous->leasable_type !== $next->leasable_type || (string) $previous->leasable_id !== (string) $next->leasable_id) {
            $fail('The two leases are for different places.');
        }
        if ($next->parent_lease_id) {
            $fail('The later lease is already a renewal of another lease.');
        }
        if (!$next->is_current || $next->cancelled_at || !in_array(strtolower(trim((string) $next->status)), ['new', 'end'], true)) {
            $fail('The later lease must be a current lease that is not cancelled or checked out.');
        }
        if (!$previous->end_date || !$next->start_date || $next->start_date->toDateString() <= $previous->end_date->toDateString()) {
            $fail('The later lease must start after the earlier lease ends.');
        }
        // Same rule as Renew Lease.
        if ($previous->invoices()->whereNotIn('status', ['paid', 'void'])->exists()) {
            $fail('The earlier lease still has unpaid invoices. Settle or void them first.');
        }
        $this->assertCheckoutCanBeUndone($previous, $next);
    }

    /**
     * Join a lease that was entered as new to the checked-out lease it really renews. The check-out is undone and its
     * draft refund cancelled; both leases keep their own charges, invoices and payments, and nothing is billed.
     */
    public function linkRenewal(Lease $previous, Lease $next, string $reason): void
    {
        DB::transaction(function () use ($previous, $next, $reason) {
            $leases = Lease::whereKey([$previous->id, $next->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $previous = $leases[$previous->id];
            $next = $leases[$next->id];
            Refund::where('lease_id', $previous->id)->lockForUpdate()->get();
            $this->assertCanLinkRenewal($previous, $next);

            $old = ['previous_status' => $previous->status, 'next_status' => $next->status, 'parent_lease_id' => null];
            $this->cancelUndoneRefund($previous, $reason);
            $previous->update(['status' => $this->statusBeforeCheckout($previous), 'is_current' => false, 'is_pending_renewal' => false,
                'checked_out_at' => null, 'refund_document_id' => null]);
            $next->update(['parent_lease_id' => $previous->id,
                'status' => strtolower(trim((string) $next->status)) === 'new' ? 'Renew' : $next->status]);

            AuditLog::create([
                'user_id' => Auth::id(), 'event' => 'renewal_linked',
                'auditable_type' => Lease::class, 'auditable_id' => $next->id,
                'old_values' => $old,
                'new_values' => ['previous_status' => $previous->status, 'next_status' => $next->status,
                    'parent_lease_id' => $previous->id, 'reason' => trim($reason)],
                'ip_address' => request()->ip(), 'user_agent' => request()->userAgent(),
            ]);

            // The check-out may have left the place in Maintenance although the tenant is still there.
            $place = $next->leasable;
            if ($place && strtolower((string) $place->status) !== 'occupied') {
                $this->updateLeasableStatus($place, 'Renew');
            }
        }, 3);
    }

    /** Active fee types the account can use on leases (system ones plus its own and, for an agent, its owners'). */
    public function leaseFeeTypes($user)
    {
        $feeTypesQuery = FeeType::query()->visibleToActor()
            ->where('is_active', true)
            ->where(function ($query) use ($user) {
                $query->where('is_system', true);
                if ($user->role === 'ownerAdmin') {
                    $query->orWhere('user_id', $user->id);
                } elseif ($user->role === 'agentAdmin') {
                    $managedOwnerIds = Owners::where('agent_id', $user->id)->select('user_id');
                    $query->orWhere('user_id', $user->id)
                          ->orWhereIn('user_id', $managedOwnerIds);
                }
            });

        $feeTypes = $feeTypesQuery->orderBy('category')->orderBy('name')->get();
        $settingService = app(SettingService::class);
        return $settingService->filterActiveFeeTypes($feeTypes, $user->id);
    }

    public function getLeaseFormPayload($user, Request $request, array $additionalModalLeaseIds = []): array
    {
        // 1. Properties
        $properties = $this->getAuthorizedProperties($user)
            ->select('properties.*')
            ->with(['owner.owner'])
            ->where('status', 'Vacant')
            ->get();

        // 2. Units
        $units = $this->getAuthorizedUnits($user)
            ->select('units.*')
            ->with(['property', 'owner.owner'])
            ->where('status', 'Vacant')
            ->get()
            ->each(function ($unit) {
                $propertyName = $unit->property?->display_name ?? 'N/A';
                $unit->display_label = "{$unit->display_name} ({$propertyName})";
            });

        // 3. Rooms
        $rooms = $this->getAuthorizedRooms($user)
            ->select('rooms.*')
            ->with(['unit.owner.owner', 'unit.property', 'owner.owner'])
            ->where('status', 'Vacant')
            ->get();

        // 4. Tenants
        $tenants = $this->applyOwnershipFilter(Tenants::query()->with('user'), $user)->get();

        // 5. Fee Types
        $filteredFeeTypes = $this->leaseFeeTypes($user);

        $rentFeeTypes = $filteredFeeTypes->where('category', FeeTypeCategory::RENT->value)->values();
        $serviceFeeTypes = $filteredFeeTypes->where('category', FeeTypeCategory::SERVICE->value)->values();
        $depositFeeTypes = $filteredFeeTypes->where('category', FeeTypeCategory::DEPOSIT->value)->values();
        $managementFeeTypes = $filteredFeeTypes->where('category', FeeTypeCategory::MANAGEMENT->value)->values();
        $itemFeeTypes = $filteredFeeTypes->where('category', FeeTypeCategory::ITEM->value)->values();

        // Base shared eager-loading and formatter closure for leases
        $leaseRelations = [
            'tenant.user',
            'leasable' => function ($morphTo) {
                $morphTo->morphWith([
                    Room::class => ['unit.owner', 'unit.property'],
                    Unit::class => ['owner', 'property'],
                    Property::class => ['owner'],
                ]);
            }
        ];

        $formatLeaseCallback = function ($lease) {
            $tenantName = $lease->tenant->user->name ?? 'Tenant';
            $status = $lease->status ?? '';
            $isPendingRenew = $lease->is_pending_renewal ? ' - Pending Renewal' : '';
            
            $propertyName = 'N/A';
            $typeLabel = 'N/A';
            $ownerId = null;

            if ($lease->leasable instanceof Property) {
                $propertyName = $lease->leasable_name;
                $typeLabel = 'Property';
                $ownerId = $lease->leasable->owner_id ?? $lease->leasable->owner->id ?? null;
            } elseif ($lease->leasable instanceof Unit) {
                $propertyName = $lease->leasable_name;
                $typeLabel = 'Unit';
                $ownerId = $lease->leasable->owner_id ?? $lease->leasable->owner->id ?? null;
            } elseif ($lease->leasable instanceof Room) {
                $propertyName = $lease->leasable_name;
                $typeLabel = 'Room';
                $ownerId = $lease->leasable->unit->owner_id ?? $lease->leasable->unit->owner->id ?? null;
            }

            $dateRange = dateFormat($lease->start_date) . ' - ' . dateFormat($lease->end_date);
            $lease->computed_label = "{$tenantName}- {$propertyName} ({$typeLabel}) {$dateRange} ({$status}{$isPendingRenew})";
            $lease->owner_id = $ownerId; 
        };

        // 6. Filtered Existing Leases (For Table / Tabs)
        $status = $request->query('status');
        $leases = Lease::with($leaseRelations)
            ->where('is_current', true)
            ->when(
                $status === 'End',
                fn($q) => $q->where('status', 'Check Out'),
                fn($q) => $q->whereIn('status', ['New', 'Renew'])
            )
            ->when($user->role !== 'admin', fn($query) => $this->applyLeaseOwnershipFilter($query, $user))
            ->get()
            ->tap(fn ($leases) => app(LeasableDisplayService::class)->prime($leases->pluck('leasable')))
            ->each($formatLeaseCallback);

        // Include historical leases with unfinished refunds supplied by the dashboard.
        $modalLeases = Lease::with($leaseRelations)
            ->where(fn ($query) => $query->where('is_current', true)->orWhereIn('id', $additionalModalLeaseIds))
            ->when($user->role !== 'admin', fn($query) => $this->applyLeaseOwnershipFilter($query, $user))
            ->get()
            ->tap(fn ($leases) => app(LeasableDisplayService::class)->prime($leases->pluck('leasable')))
            ->each($formatLeaseCallback);

        // Keep initial page data lightweight. Refund details are loaded for the
        // selected checkout lease through getCheckoutPreviewData().
        $bringForward = $this->renewalBringForward($modalLeases);
        $premisesRule = app(PremisesUseService::class)->rule($user);
        $leasePreviewData = $modalLeases->mapWithKeys(function ($lease) use ($bringForward, $premisesRule) {
            $leasable = $lease->leasable;
            return [$lease->id => [
                'id' => $lease->id,
                'leasable_name' => $this->getLeasableName($leasable),
                'leasable_address' => $this->getLeasableAddress($leasable),
                'owner_data' => $this->getOwnerData($leasable),
                'tenant_data' => [
                    'name' => $lease->tenant?->user?->name ?? 'N/A',
                    'ic_number' => $lease->tenant?->ic_number ?? $lease->tenant?->passport ?? 'N/A',
                ],
                'bring_forward' => $bringForward[$lease->id] ?? ['charges' => [], 'deposits' => [], 'deposit_total_cents' => 0],
                'premises_use' => PremisesUseService::placeMatches($leasable, $premisesRule),
            ]];
        });

        // 8. Templates
        $templates = $this->applyOwnershipFilter(
            DocumentTemplate::query()->with('user')->where('category', 'agreement')->where('status', 'active'),
            $user,
            'user_id'
        )->get();

        $refundTemplates = $this->applyOwnershipFilter(
            DocumentTemplate::query()->with('user')->where('category', 'refund')->where('status', 'active'),
            $user,
            'user_id'
        )->get();

        $statuses = ['New', 'Renew', 'Check Out', 'End'];

        return compact(
            'properties',
            'units',
            'rooms',
            'tenants',
            'leases',
            'modalLeases', // <--- Pass this to your payload array
            'leasePreviewData',
            'templates',
            'refundTemplates',
            'rentFeeTypes',
            'serviceFeeTypes',
            'depositFeeTypes',
            'managementFeeTypes',
            'itemFeeTypes',
            'statuses'
        );
    }

    public function getCheckoutPreviewData(Lease $lease): array
    {
        $lease->load([
            'tenant.user',
            'tenant.user.bankUsers.bankDetail',
            'charges.feeType',
            'leasable' => function ($morphTo) {
                $morphTo->morphWith([
                    Room::class => ['unit.owner'],
                    Unit::class => ['owner'],
                    Property::class => ['owner'],
                ]);
            },
        ]);

        $charges = collect();
        $current = $lease;
        $cumulativeSecurity = 0;
        $cumulativeUtilities = 0;
        $visitedLeaseIds = [];

        while ($current && !isset($visitedLeaseIds[(string) $current->getKey()])) {
            $visitedLeaseIds[(string) $current->getKey()] = true;
            $current->loadMissing('charges.feeType');
            $charges = $charges->concat($current->charges);
            $cumulativeSecurity += (int) ($current->security_deposit ?? 0);
            $cumulativeUtilities += (int) ($current->utilities_deposit ?? 0);
            $current = $current->parent_lease_id
                ? Lease::find($current->parent_lease_id)
                : null;
        }

        $totalDepositCents = app(RefundService::class)->getDepositCollectedCents($lease, $charges);
        $depositReceiptNumbers = $this->getDepositReceiptNumbers($lease, $charges);

        $unpaidInvoices = $lease->invoices()->with('items.feeType')
            ->whereRaw('LOWER(status) NOT IN (?, ?)', [Invoice::STATUS_PAID, Invoice::STATUS_VOID])->get();
        $formattedUnpaidInvoices = $unpaidInvoices->map(function ($invoice) {
            $balanceCents = $invoice->amount_balance ?? $invoice->total_amount ?? 0;
            $description = $invoice->items
                ->map(fn ($item) => $item->feeType?->name ?? $item->description)
                ->filter()
                ->unique()
                ->implode(', ');

            return [
                'id' => $invoice->id,
                'invoice_no' => $invoice->invoice_no ?? $invoice->id,
                'description' => $description ?: ($invoice->description ?? 'General Charge'),
                'balance_cents' => $balanceCents,
                'balance_formatted' => number_format($balanceCents / 100, 2),
                // Maintenance invoices are listed under Maintenance Jobs instead (still deducted).
                'maintenance_id' => $invoice->items->firstWhere('maintenance_id')?->maintenance_id,
                // Check-out deductions are listed under Deductions instead (still deducted).
                'type' => $invoice->type,
            ];
        })->values()->all();

        $activeRefund = $lease->openRefunds()->with('items.feeType')->latest('created_at')->first();
        if ($activeRefund) $activeRefund->setAttribute('settlement_fingerprint', app(RefundService::class)->settlementFingerprint($activeRefund));
        $walletRefundCents = $activeRefund?->status === \App\Enums\RefundStatus::PAID
            ? (int) $activeRefund->wallet_refund_cents
            : app(RefundService::class)->getWalletRefundCents($lease, $activeRefund?->id);

        // Only scalar lease attributes and checkout fields; do not serialize payment/refund history.
        return array_merge($lease->attributesToArray(), [
            'leasable_name' => $this->getLeasableName($lease->leasable),
            'leasable_address' => $this->getLeasableAddress($lease->leasable),
            'tenant_data' => [
                'name' => $lease->tenant?->user?->name ?? 'N/A',
                'ic_number' => $lease->tenant?->ic_number ?? $lease->tenant?->passport ?? 'N/A',
            ],
            'tenant_bank_details' => $this->bankAccountService->getUserBankDetails($lease->tenant?->user),
            'owner_data' => $this->getOwnerData($lease->leasable),
            'cumulative_security' => $cumulativeSecurity,
            'cumulative_utilities' => $cumulativeUtilities,
            'total_deposit_collected_cents' => $totalDepositCents,
            'wallet_refund_cents' => $walletRefundCents,
            'total_deposit_collected_formatted' => number_format($totalDepositCents / 100, 2),
            'deposit_receipt_no' => $depositReceiptNumbers ?: 'N/A',
            'unpaid_invoices' => $formattedUnpaidInvoices,
            'auto_deduction_total_cents' => $unpaidInvoices->sum(
                fn ($invoice) => $invoice->amount_balance ?? $invoice->total_amount ?? 0
            ),
            'active_refund' => $activeRefund,
            // Jobs added from the Check Out window; their invoices are already in unpaid_invoices.
            'maintenance_jobs' => app(MaintenanceService::class)->checkoutJobs($lease),
            // Deductions (TNB, water...) added in the Check Out window, each on its own invoice.
            'checkout_charges' => app(CheckoutChargeService::class)->list($lease),
        ]);
    }

    public function getDepositReceiptNumbers(Lease $lease, ?\Illuminate\Support\Collection $charges = null): string
    {
        if ($charges === null) {
            $current = $lease;
            $charges = collect();
            $visitedLeaseIds = [];

            while ($current && !isset($visitedLeaseIds[(string) $current->getKey()])) {
                $visitedLeaseIds[(string) $current->getKey()] = true;
                $current->loadMissing(['charges.feeType']);
                $charges = $charges->concat($current->charges);
                $current = $current->parent_lease_id
                    ? Lease::find($current->parent_lease_id)
                    : null;
            }
        }

        $depositChargeIds = $charges
            ->filter(function ($charge) {
                $category = $charge->feeType?->category;

                return $category === FeeTypeCategory::DEPOSIT
                    || $category === FeeTypeCategory::DEPOSIT->value;
            })
            ->pluck('id')
            ->filter()
            ->values();

        if ($depositChargeIds->isEmpty()) {
            return 'N/A';
        }

        return Invoice::query()
            ->where('status', Invoice::STATUS_PAID)
            ->whereHas('items', fn ($query) => $query->whereIn('lease_charge_id', $depositChargeIds))
            ->with('transactions')
            ->get()
            ->flatMap(fn ($invoice) => $invoice->transactions)
            ->pluck('receipt_no')
            ->filter()
            ->unique()
            ->values()
            ->implode(', ') ?: 'N/A';
    }

    private function getLeasableWithOwner($lease)
    {
        if ($lease->leasable_type === 'App\Models\Property' || strpos($lease->leasable_type, 'Property') !== false) {
            return Property::with('owner')->find($lease->leasable_id);
        } elseif ($lease->leasable_type === 'App\Models\Unit' || strpos($lease->leasable_type, 'Unit') !== false) {
            return Unit::with('owner')->find($lease->leasable_id);
        } elseif ($lease->leasable_type === 'App\Models\Room' || strpos($lease->leasable_type, 'Room') !== false) {
            return Room::with('unit.owner')->find($lease->leasable_id);
        }
        return null;
    }

    private function getLeasableName($leasable)
    {
        return $leasable ? app(LeasableDisplayService::class)->label($leasable) : '';
    }

    private function getLeasableAddress($leasable)
    {
        if ($leasable) {
            if ($leasable instanceof Property) {
                return $leasable->full_address ?? '';
            } elseif ($leasable instanceof Unit) {
                return $leasable->full_address ?? '';
            } elseif ($leasable instanceof Room) {
                return $leasable->full_address ?? '';
            }
        }
        return '';
    }

    /**
     * Use of Premises (Settings > Lease > Agreement Fields): only places on the chosen floors / unit
     * types take the field, and an agreement that prints it can only be used for those places.
     */
    private function applyPremisesUseRule(User $user, array $data, mixed $leasable, string $status): array
    {
        if (!in_array($status, ['New', 'Renew'], true)) {
            return $data;
        }

        $premisesUse = app(PremisesUseService::class);
        $placeUsesIt = PremisesUseService::placeMatches($leasable, $premisesUse->rule($user));
        if (!$placeUsesIt) {
            unset($data['premises_use']);
            $template = filled($data['document_id'] ?? null) ? DocumentTemplate::find($data['document_id']) : null;
            if ($premisesUse->templateUsesIt($template)) {
                throw ValidationException::withMessages([
                    'document_id' => 'This agreement prints Use of Premises, which is not set up for this place. Choose another template, or add its floor or unit type in Settings → Lease → Agreement Fields.',
                ]);
            }
        }

        return $data;
    }

    /**
     * Renew window "Previous Deposits & Charges": the selected lease's charges in
     * force now, and the deposits set on every term of its renewal chain.
     * Parents are loaded in batches (one query per chain level), not per lease.
     *
     * @return array<string, array{charges: array, deposits: array, deposit_total_cents: int}>
     */
    public function renewalBringForward(\Illuminate\Support\Collection $leases): array
    {
        if ($leases->isEmpty()) {
            return [];
        }

        $leases->loadMissing('charges.feeType');
        $byId = $leases->keyBy(fn (Lease $lease) => (string) $lease->id);
        $missingParents = fn ($batch) => $batch->pluck('parent_lease_id')->filter()
            ->map(fn ($id) => (string) $id)->unique()
            ->reject(fn ($id) => $byId->has($id))->values();

        for ($pending = $missingParents($leases), $level = 0; $pending->isNotEmpty() && $level < 50; $level++) {
            $parents = Lease::query()->whereIn('id', $pending)
                ->with('charges.feeType')
                ->get(['id', 'parent_lease_id', 'start_date', 'end_date']);
            foreach ($parents as $parent) {
                $byId->put((string) $parent->id, $parent);
            }
            $pending = $missingParents($parents);
        }

        $describe = fn (LeaseCharge $charge) => [
            'name' => $charge->feeType?->name ?: ($charge->description ?: 'Charge'),
            'category' => $charge->feeType?->category?->value,
            'charge_type' => $charge->charge_type,
            'frequency' => $charge->frequency,
            'amount_cents' => (int) $charge->amount,
        ];
        $isDeposit = fn (LeaseCharge $charge) => $charge->charge_type === LeaseCharge::TYPE_REFUNDABLE
            || $charge->feeType?->category === FeeTypeCategory::DEPOSIT;

        return $leases->mapWithKeys(function (Lease $lease) use ($byId, $describe, $isDeposit) {
            $charges = $lease->charges
                ->filter(fn (LeaseCharge $charge) => $charge->is_active && $charge->effective_to === null)
                ->sortBy('sort_order')
                ->map($describe)->values();

            $deposits = collect();
            $seen = [];
            for ($term = $lease; $term && !isset($seen[(string) $term->id]); $term = $byId->get((string) $term->parent_lease_id)) {
                $seen[(string) $term->id] = true;
                $termLabel = $term->start_date?->format('d/m/Y');
                foreach ($term->charges->filter($isDeposit) as $charge) {
                    $deposits->push($describe($charge) + ['term_start' => $termLabel]);
                }
            }

            return [(string) $lease->id => [
                'charges' => $charges->all(),
                'deposits' => $deposits->all(),
                'deposit_total_cents' => (int) $deposits->sum('amount_cents'),
            ]];
        })->all();
    }

    private function getOwnerData($leasable)
    {
        if ($leasable) {
            if ($leasable instanceof Property && $leasable->owner) {
                return [
                    'id' => $leasable->owner->id ?? '',
                    'name' => $leasable->owner->name ?? '',
                    'ic_number' => $leasable->owner->ic_number ?? '',
                ];
            } elseif ($leasable instanceof Unit && $leasable->owner) {
                return [
                    'id' => $leasable->owner->id ?? '',
                    'name' => $leasable->owner->name ?? '',
                    'ic_number' => $leasable->owner->ic_number ?? '',
                ];
            } elseif ($leasable instanceof Room && $leasable->unit && $leasable->unit->owner) {
                return [
                    'id' => $leasable->unit->owner->id ?? '',
                    'name' => $leasable->unit->owner->name ?? '',
                    'ic_number' => $leasable->unit->owner->ic_number ?? '',
                ];
            }
        }
        return ['id' => '', 'name' => '', 'ic_number' => ''];
    }

}
