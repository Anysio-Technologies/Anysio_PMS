<?php
namespace App\Services;

use App\Models\{FeeType, Invoice, Lease, User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Charges added from the Check Out window that are not maintenance jobs (TNB, water, lost key...).
 * Each one is invoiced to the tenant at once, so the refund deducts it from the deposit like any
 * other unpaid lease invoice, and it shows on the lease's invoices and in income reports.
 */
class CheckoutChargeService
{
    private const WHAT = 'deductions';
    private const AFTER_CHECKOUT = 'Add a post-refund adjustment on the lease instead.';

    public function __construct(private InvoiceService $invoices, private RefundService $refunds) {}

    /** @param array{fee_type_id: string, amount: string, description?: ?string} $data */
    public function add(Lease $lease, array $data, User $issuer): Invoice
    {
        $this->refunds->assertCheckoutOpen($lease, self::WHAT, self::AFTER_CHECKOUT);
        $feeType = FeeType::findOrFail($data['fee_type_id']);
        $totalCents = $this->cents($data['amount']);
        if ($totalCents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount above 0.']);
        }
        $note = trim((string) ($data['description'] ?? ''));
        $dueDays = SettingService::dueDateDays(app(SettingService::class)->getEffectiveSettings($issuer));

        return DB::transaction(function () use ($lease, $feeType, $totalCents, $note, $dueDays, $issuer) {
            // Recheck under the lease lock so a refund submitted meanwhile is not changed.
            $lease = Lease::whereKey($lease->id)->lockForUpdate()->firstOrFail();
            $this->refunds->assertCheckoutOpen($lease, self::WHAT, self::AFTER_CHECKOUT);

            return $this->invoices->createManualInvoice($lease, [
                'items' => [['fee_type_id' => $feeType->id, 'amount' => $totalCents / 100,
                    'description' => $note !== '' ? $note : $feeType->name]],
                'period' => today()->toDateString(),
                'due_date' => today()->addDays($dueDays)->toDateString(),
                'type' => Invoice::TYPE_CHECKOUT,
                'remarks' => 'Check-out deduction',
            ], $issuer);
        }, 3);
    }

    /**
     * Voids an invoice listed in the Check Out window (unpaid invoice, maintenance job or deduction);
     * anything already paid on it goes back to the tenant's wallet and the refund drops it.
     * $receivedCents corrects a wrongly recorded payment, see InvoiceService::voidInvoice.
     */
    public function remove(Lease $lease, Invoice $invoice, string $reason, ?int $receivedCents = null): void
    {
        if ((string) $invoice->lease_id !== (string) $lease->id) {
            abort(404);
        }
        $this->refunds->assertCheckoutOpen($lease, self::WHAT, self::AFTER_CHECKOUT);
        $this->invoices->voidInvoice($invoice, trim($reason), $receivedCents);
    }

    /** Deduction invoices on this lease for the Check Out window, newest first. */
    public function list(Lease $lease): array
    {
        return Invoice::with('items.feeType')->where('lease_id', $lease->id)->where('type', Invoice::TYPE_CHECKOUT)
            ->where('status', '!=', Invoice::STATUS_VOID)->latest('created_at')->get()
            ->map(function (Invoice $invoice) {
                $open = !in_array(strtolower((string) $invoice->status), [Invoice::STATUS_PAID, Invoice::STATUS_VOID], true);
                return [
                    'id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                    // "TNB - Nov bill": fee type name, then the note when one was given.
                    'description' => $invoice->items->map(fn ($item) => collect([$item->feeType?->name, $item->description])
                        ->filter()->unique()->implode(' - '))->implode(', '),
                    'status' => ucfirst((string) $invoice->status),
                    'total' => $this->money((int) $invoice->total_amount),
                    // What the refund still takes from the deposit for it (its unpaid balance).
                    'deduction' => $this->money($open ? (int) ($invoice->amount_balance ?? $invoice->total_amount) : 0),
                ];
            })->all();
    }

    private function money(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    /** "12.50" to 1250 without float rounding. */
    private function cents(string $amount): int
    {
        [$ringgit, $sen] = array_pad(explode('.', $amount, 2), 2, '0');
        return (int) $ringgit * 100 + (int) str_pad(substr($sen, 0, 2), 2, '0');
    }
}
