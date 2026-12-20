<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paid add-ons a customer buys on top of their package, starting with Smart Scan.
 * Each row keeps the monthly price agreed when it was bought, so a later price change never alters it.
 * An invoice line that bills an add-on points at it and says until when it pays the add-on (paid_until),
 * so paying the invoice switches the add-on on for exactly that period.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('subscription_addons')) {
            Schema::create('subscription_addons', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('user_management_id')->constrained('user_management')->restrictOnDelete();
                $table->string('addon', 40); // smart_scan
                // pending (invoice not paid yet), active, cancelling (on until ends_on, not billed again), ended
                $table->string('status', 20)->default('pending')->index();
                $table->unsignedBigInteger('monthly_price'); // sen, kept from purchase
                // true: billed as a line on the package's monthly invoice; false: its own monthly invoice
                $table->boolean('with_package')->default(true);
                $table->date('started_on')->nullable();
                $table->date('ends_on')->nullable(); // paid up to (not including) this date
                $table->timestamp('cancelled_at')->nullable();
                $table->foreignUlid('bought_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['user_management_id', 'addon']);
            });
        }
        if (!Schema::hasColumn('invoice_items', 'subscription_addon_id')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                $table->foreignUlid('subscription_addon_id')->nullable()->after('fee_type_id')
                    ->constrained('subscription_addons')->restrictOnDelete();
                $table->date('paid_until')->nullable()->after('subscription_addon_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('invoice_items', 'subscription_addon_id')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                $table->dropConstrainedForeignId('subscription_addon_id');
                $table->dropColumn('paid_until');
            });
        }
        Schema::dropIfExists('subscription_addons');
    }
};
