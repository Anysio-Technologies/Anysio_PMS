<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Trial Balance: the day an invoice was voided, how the money behind a wallet movement was paid,
 * and the daily sign-off. Old rows are filled in from the void remark and the matching receipt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('invoices', 'voided_at')) {
            Schema::table('invoices', fn (Blueprint $table) => $table->timestamp('voided_at')->nullable()->index());
        }
        if (!Schema::hasColumn('wallet_transactions', 'payment_method')) {
            Schema::table('wallet_transactions', function (Blueprint $table) {
                // Set only when the movement is part of a payment: the method and date on its receipt.
                $table->string('payment_method')->nullable();
                $table->date('payment_date')->nullable();
            });
        }
        if (!Schema::hasTable('trial_balance_checks')) {
            Schema::create('trial_balance_checks', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('user_id')->constrained('users')->cascadeOnDelete(); // management account
                $table->date('day');
                foreach (['cash_counted', 'cash_recorded', 'bank_counted', 'bank_recorded'] as $column) $table->bigInteger($column);
                $table->json('figures'); // debit and credit of the day when the day was checked
                $table->string('remarks')->nullable();
                $table->foreignUlid('checked_by')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('checked_at');
                $table->timestamps();
                $table->unique(['user_id', 'day']);
            });
        }
        $this->fillVoidDates();
        $this->fillWalletPayments();
    }

    /** Voiding has always added "[VOIDED Y-m-d H:i]" to the remarks. */
    private function fillVoidDates(): void
    {
        DB::table('invoices')->where('status', 'void')->whereNull('voided_at')->select(['id', 'remarks', 'updated_at'])
            ->chunkById(500, function ($invoices) {
                foreach ($invoices as $invoice) {
                    $day = preg_match_all('/\[VOIDED (\d{4}-\d{2}-\d{2} \d{2}:\d{2})\]/', (string) $invoice->remarks, $found)
                        ? end($found[1]).':00' : $invoice->updated_at;
                    // The invoice itself did not change, so updated_at stays.
                    DB::table('invoices')->where('id', $invoice->id)->update(['voided_at' => $day]);
                }
            });
    }

    /** The receipt recorded in the same save is the last one on the invoice up to that moment. */
    private function fillWalletPayments(): void
    {
        DB::table('wallet_transactions')->whereIn('type', ['overpayment_credit', 'invoice_payment', 'wallet_correction'])
            ->whereNull('payment_method')->whereNotNull('reference_id')->select(['id', 'type', 'reference_id', 'created_at'])
            ->chunkById(500, function ($movements) {
                $receipts = DB::table('transactions')->where(fn ($q) => $q
                    ->whereIn('invoice_id', $movements->pluck('reference_id'))->orWhereIn('id', $movements->pluck('reference_id')))
                    ->whereNotNull('payment_method')->get(['id', 'invoice_id', 'payment_method', 'payment_date', 'created_at']);
                $byInvoice = $receipts->groupBy('invoice_id');
                $byId = $receipts->keyBy('id');
                foreach ($movements as $movement) {
                    $time = strtotime($movement->created_at);
                    $receipt = $byId->get($movement->reference_id);
                    if (!$receipt) {
                        $candidates = $byInvoice->get($movement->reference_id, collect());
                        $receipt = $movement->type === 'wallet_correction'
                            // Corrects an earlier payment made with real money.
                            ? $candidates->filter(fn ($r) => strtotime($r->created_at) <= $time && strtolower($r->payment_method) !== 'wallet')->sortBy('created_at')->last()
                            : $candidates->filter(fn ($r) => abs(strtotime($r->created_at) - $time) <= 60)
                                ->sortBy(fn ($r) => abs(strtotime($r->created_at) - $time))->first();
                    }
                    if (!$receipt) continue; // shown as "Difference to Check" in the report
                    DB::table('wallet_transactions')->where('id', $movement->id)->update([
                        'payment_method' => $receipt->payment_method,
                        'payment_date' => $movement->type === 'wallet_correction' ? null : $receipt->payment_date,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('trial_balance_checks');
        Schema::table('wallet_transactions', fn (Blueprint $table) => $table->dropColumn(['payment_method', 'payment_date']));
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['voided_at']);
            $table->dropColumn('voided_at');
        });
    }
};
