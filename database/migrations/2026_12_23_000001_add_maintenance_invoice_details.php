<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a maintenance invoice prints besides its amount: quantity, unit price (cents) and who prepared it. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('invoices', 'prepared_by')) {
            // The name as it was on the invoice date, not a link to the user.
            Schema::table('invoices', fn (Blueprint $table) => $table->string('prepared_by')->nullable());
        }
        if (!Schema::hasColumn('invoice_items', 'unit_price')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                $table->unsignedInteger('qty')->nullable();
                $table->bigInteger('unit_price')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('prepared_by'));
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropColumn(['qty', 'unit_price']));
    }
};
