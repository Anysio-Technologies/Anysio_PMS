<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Services\SmartScan\ReceiptCheck;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Smart Scan in Record Payment: what is checked and filled from a tenant's payment proof. */
class SmartReceiptTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $t) { $t->string('id')->primary(); $t->string('name')->nullable(); $t->timestamps(); });
        Schema::create('invoices', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('invoice_no'); $t->string('lease_id')->nullable(); $t->string('status')->nullable();
            $t->bigInteger('total_amount')->default(0); $t->bigInteger('amount_paid')->default(0); $t->bigInteger('amount_balance')->default(0);
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('invoice_id'); $t->string('submitted_by'); $t->string('receipt_path');
            $t->string('transaction_ref')->nullable(); $t->string('status')->default('pending'); $t->string('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable(); $t->text('rejection_reason')->nullable(); $t->timestamps();
        });
        (require database_path('migrations/2026_12_16_000001_add_receipt_reading_to_payments.php'))->up();
        (require database_path('migrations/2026_06_21_233437_create_audit_logs_table.php'))->up();
        DB::table('invoices')->insert(['id' => 'inv', 'invoice_no' => 'INV-2026-0123', 'total_amount' => 120000, 'amount_balance' => 120000,
            'created_at' => '2026-12-01 09:00:00', 'updated_at' => now()]);
        DB::table('invoices')->insert(['id' => 'old', 'invoice_no' => 'INV-2026-0098', 'total_amount' => 120000, 'amount_balance' => 0,
            'created_at' => '2026-11-01 09:00:00', 'updated_at' => now()]);
    }

    private function payment(array $printed, array $extra = [], string $invoice = 'inv', ?string $at = '2026-12-15 10:00:00'): Payment
    {
        $printed += ['amount' => 'RM 1,200.00', 'date' => '14/12/2026', 'status' => 'Successful', 'reference' => 'DN2026121488451',
            'wallet_reference' => '', 'payee' => 'SRI INDAH MANAGEMENT', 'payer' => 'TAN MEI LING', 'bank' => 'Bank Maju',
            'is_payment_receipt' => true, 'confidence' => 'high'];
        $reading = ['printed' => $printed, 'amount_sen' => \App\Services\SmartScan\ReceiptValues::sen($printed['amount']),
            'date' => \App\Services\SmartScan\ReceiptValues::isoDate($printed['date']),
            'successful' => \App\Services\SmartScan\ReceiptValues::successful($printed['status']),
            'reference' => \App\Services\SmartScan\ReceiptValues::plainReference($printed['reference'])];
        $id = (string) Str::ulid();
        DB::table('payments')->insert($extra + ['id' => $id, 'invoice_id' => $invoice, 'submitted_by' => 'tenant', 'receipt_path' => 'r/'.$id.'.jpg',
            'status' => 'pending', 'receipt_reading' => json_encode($reading), 'receipt_reference' => \App\Services\SmartScan\ReceiptValues::receiptKey($reading),
            'receipt_sha256' => hash('sha256', $id), 'created_at' => $at, 'updated_at' => $at]);
        usleep(2000); // ULIDs made in the same millisecond do not sort by time.
        return Payment::findOrFail($id);
    }

    private function texts(Payment $payment): array
    {
        return array_map(fn ($check) => ($check['ok'] ? '✓ ' : '! ').$check['text'], app(ReceiptCheck::class)->for($payment));
    }

    public function test_a_matching_receipt_passes_every_check_and_fills_the_form(): void
    {
        $payment = $this->payment([]);
        $this->assertSame([
            '✓ Amount RM1,200.00 matches the invoice balance.',
            '✓ Transfer status: Successful.',
            '✓ Paid on 14/12/2026.',
            '✓ This receipt was not used for another payment.',
        ], $this->texts($payment));
        $this->assertSame(['amount' => '1200.00', 'date' => '2026-12-14', 'method' => 'Bank Transfer', 'reference' => 'DN2026121488451'],
            app(ReceiptCheck::class)->fill($payment));
    }

    public function test_wrong_amount_unfinished_transfer_odd_dates_and_unsure_reading_are_flagged(): void
    {
        $texts = $this->texts($this->payment(['amount' => 'RM 1,000.00', 'status' => 'Pending', 'confidence' => 'low']));
        $this->assertContains('! The receipt shows RM1,000.00, but the invoice balance is RM1,200.00.', $texts);
        $this->assertContains('! The receipt says "Pending": the transfer is not complete.', $texts);
        $this->assertContains('! Some characters were hard to read: compare the values with the receipt.', $texts);
        $this->assertContains('! Paid on 20/12/2026, after the receipt was uploaded.', $this->texts($this->payment(['date' => '20 Dec 2026'])));
        $this->assertContains('! Paid on 02/10/2026, long before this invoice: an old receipt?', $this->texts($this->payment(['date' => '2026-10-02'])));
        $this->assertSame(['! This does not look like a payment receipt.'], $this->texts($this->payment(['is_payment_receipt' => false])));
    }

    public function test_a_receipt_sent_again_is_caught_by_its_reference_or_its_file(): void
    {
        $this->payment([], [], 'old', '2026-11-20 10:00:00');
        $again = $this->payment(['reference' => 'DN 2026-1214-88451']);
        $this->assertContains('! This receipt was already sent for another payment, uploaded 20/11/2026.', $this->texts($again));
        // A rejected earlier submission does not count.
        DB::table('payments')->where('invoice_id', 'old')->update(['status' => 'rejected']);
        $this->assertContains('✓ This receipt was not used for another payment.', $this->texts($again->fresh()));
        // The same file with an unreadable reference is still caught.
        DB::table('payments')->where('invoice_id', 'old')->update(['status' => 'approved', 'receipt_reference' => null, 'receipt_sha256' => 'same-file']);
        $file = $this->payment(['reference' => '[?]'], ['receipt_sha256' => 'same-file']);
        $this->assertContains('! This receipt was already sent for another payment, uploaded 20/11/2026.', $this->texts($file));
    }

    public function test_e_wallets_and_digital_banks_choose_their_payment_method(): void
    {
        $this->assertSame('e-Wallet / Digital Wallet', app(ReceiptCheck::class)->fill($this->payment(['bank' => "Touch 'n Go eWallet"]))['method']);
        $this->assertSame('Digital Bank', app(ReceiptCheck::class)->fill($this->payment(['bank' => 'GXBank']))['method']);
        $this->assertNull(app(ReceiptCheck::class)->fill($this->payment(['reference' => 'DN20[?]1214']))['reference']);
    }

    public function test_a_wallet_payment_with_only_a_wallet_reference_is_still_checked_for_reuse(): void
    {
        // A DuitNow QR payment in Touch 'n Go: the only number is the wallet's long reference, and no app name is read.
        $qr = ['reference' => '', 'wallet_reference' => '2026121510110000010000TNGOW3MY171327381704896', 'bank' => '', 'payee' => 'KEDAI LEE'];
        $this->payment($qr, [], 'old', '2026-11-20 10:00:00');
        $again = $this->payment(['wallet_reference' => '2026121510110000010000TNGOW3MY1713273817 04896'] + $qr);
        $this->assertContains('! This receipt was already sent for another payment, uploaded 20/11/2026.', $this->texts($again));
        $other = $this->payment(['wallet_reference' => '2026121610110000010000TNGOW3MY171327381709999'] + $qr);
        $this->assertContains('✓ This receipt was not used for another payment.', $this->texts($other));
        $fill = app(ReceiptCheck::class)->fill($other);
        $this->assertSame('e-Wallet / Digital Wallet', $fill['method']);
        $this->assertNull($fill['reference']);
        $this->assertContains('! The reference number could not be read, so reuse could not be checked.', $this->texts($this->payment(['reference' => ''])));
    }
}
