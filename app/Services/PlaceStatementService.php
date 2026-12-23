<?php

namespace App\Services;

use App\Models\{Invoice, Property, Room, Transaction, Unit, User, Wallet};
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Statement of account for one property, unit or room: what its owner was billed and paid, oldest first
 * with a running balance. Read only. Tenant invoices are left out; they are on the lease statement.
 *
 * The balance always equals what is still unpaid on the listed invoices:
 * - Voided invoices are left out together with their payments, because voiding returns the money to the wallet.
 * - Payments count what was applied to the invoice. Any excess is in the owner's wallet, shown separately.
 * - A credit invoice (total below zero) is paid into the wallet, so a second line takes it out of this account.
 */
class PlaceStatementService
{
    private const CHARGE = 0;
    private const SETTLEMENT = 1;

    public function __construct(
        private readonly LeaseManagementResolver $managers,
        private readonly OwnerBillingService $ownerBilling,
        private readonly InvoiceService $invoices,
        private readonly SettingService $settings,
    ) {}

    /** The place has an owner to bill, and this account manages it. */
    public function availableFor(Property|Unit|Room $place, ?User $account, bool $superAdmin = false): bool
    {
        if (!$this->ownerBilling->payerFor($place)) return false;

        return $superAdmin || ($account !== null && $this->managers->resolveLeasable($place)?->id === $account->id);
    }

    public function build(Property|Unit|Room $place, Carbon $from, Carbon $to): array
    {
        $owner = $this->ownerBilling->payerFor($place);
        $manager = $this->managers->resolveLeasable($place);
        $invoices = Invoice::query()
            ->where('context', Invoice::CONTEXT_OWNER)
            ->where('billable_type', $place->getMorphClass())->where('billable_id', $place->getKey())
            ->where('status', '!=', Invoice::STATUS_VOID)
            ->with(['items.feeType:id,name', 'transactions'])
            ->get();

        $entries = $invoices->flatMap(fn (Invoice $invoice) => $this->entries($invoice))
            ->filter(fn (array $entry) => $entry['date']->lte($to))
            ->sortBy([['day', 'asc'], ['order', 'asc'], ['recorded_at', 'asc'], ['doc_no', 'asc'], ['line', 'asc']]);
        [$earlier, $listed] = $entries->partition(fn (array $entry) => $entry['date']->lt($from));

        $opening = $this->net($earlier);
        $balance = $opening;
        $rows = $listed->map(function (array $entry) use (&$balance) {
            $balance += $entry['debit'] - $entry['credit'];

            return $entry + ['balance' => $balance];
        })->values();

        return [
            'rows' => $rows,
            'opening' => $opening,
            'closing' => $balance,
            'debits' => $listed->sum('debit'),
            'credits' => $listed->sum('credit'),
            'from' => $from,
            'to' => $to,
            'place' => $this->ownerBilling->placeLabel($place),
            'owner' => $owner ? $this->ownerBilling->billedTo($place, $owner, '') : null,
            'wallet' => $owner ? max(0, (int) Wallet::where('user_id', $owner->id)->value('balance')) : 0,
            'other_owners' => $this->otherOwners($invoices, $owner),
            'letterhead' => $this->invoices->letterheadFor($manager),
            'note' => trim((string) data_get($this->settings->getEffectiveSettings($manager), 'statement_config.value.note', '')),
        ];
    }

    /** Charge lines and payments of one invoice. */
    private function entries(Invoice $invoice): Collection
    {
        $issued = $invoice->created_at ?? $invoice->period;
        $month = $invoice->period?->format('F Y');
        $items = $invoice->items;
        // Old invoices may have no lines, or lines that do not add up: the invoice total is what is owed.
        $lines = $items->isNotEmpty() && (int) $items->sum('amount') === (int) $invoice->total_amount
            ? $items->map(fn ($item) => [$item->feeType?->name ?? 'Charge', $this->detail($item->description, $item->feeType?->name), (int) $item->amount])
            : collect([[$items->map(fn ($item) => $item->feeType?->name)->filter()->unique()->implode(', ') ?: 'Invoice', null, (int) $invoice->total_amount]]);

        $entries = $lines->values()->map(fn (array $line, int $index) => $this->entry($issued, self::CHARGE, $invoice->created_at,
            $invoice->invoice_no, $line[0].($month ? ' - '.$month : ''), $line[1], $line[2], $index));

        if ($invoice->total_amount < 0) {
            $entries->push($this->entry($issued, self::SETTLEMENT, $invoice->created_at, $invoice->invoice_no,
                'Credit moved to the owner\'s wallet', null, -$invoice->total_amount));
        }

        return $entries->concat($invoice->transactions->map(fn (Transaction $payment) => $this->entry(
            $payment->payment_date ? Carbon::parse($payment->payment_date) : ($payment->created_at ?? $issued),
            self::SETTLEMENT, $payment->created_at, $payment->receipt_no ?: 'Payment',
            'Payment - '.ucwords(str_replace('_', ' ', $payment->payment_method ?: 'not recorded')),
            'For '.$invoice->invoice_no, -(int) $payment->amount_applied)));
    }

    /** A positive amount is a debit (owed), a negative amount a credit. */
    private function entry($date, int $order, $recordedAt, ?string $docNo, string $description, ?string $detail, int $cents, int $line = 0): array
    {
        return [
            'date' => $date, 'day' => $date->toDateString(), 'order' => $order, 'recorded_at' => (string) $recordedAt, 'line' => $line,
            'doc_no' => (string) $docNo, 'description' => $description, 'detail' => $detail,
            'debit' => max(0, $cents), 'credit' => max(0, -$cents),
        ];
    }

    /** Item text worth printing: the reading dates of a water charge, or a note that says more than the fee name. */
    private function detail(?string $text, ?string $feeName): ?string
    {
        $text = trim((string) $text);
        if (preg_match('/^Water charges; (\d{4}-\d{2}-\d{2}) to (\d{4}-\d{2}-\d{2})/', $text, $dates)) {
            return 'Reading '.Carbon::parse($dates[1])->format('d/m/Y').' to '.Carbon::parse($dates[2])->format('d/m/Y');
        }
        $repeatsTheFee = strcasecmp($text, (string) $feeName) === 0 || preg_match('~^For \d{2}/\d{4}$~', $text);

        return $text === '' || $repeatsTheFee ? null : $text;
    }

    private function net(Collection $entries): int
    {
        return (int) $entries->sum('debit') - (int) $entries->sum('credit');
    }

    /** Earlier owners billed for this place, so staff notice when an account spans a change of owner. */
    private function otherOwners(Collection $invoices, ?User $owner): array
    {
        return User::whereIn('id', $invoices->pluck('user_id')->filter()->unique()->reject(fn ($id) => $id === $owner?->id))
            ->orderBy('name')->pluck('name')->all();
    }
}
