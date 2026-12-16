<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Smart Scan for rent receipts: what was read from a tenant's payment proof, kept so it is read (and paid for) once,
 * plus the reference and file fingerprint used to catch a receipt sent again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->json('receipt_reading')->nullable();
            $table->string('receipt_reference', 80)->nullable()->index();
            $table->char('receipt_sha256', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['receipt_reference']);
            $table->dropIndex(['receipt_sha256']);
            $table->dropColumn(['receipt_reading', 'receipt_reference', 'receipt_sha256']);
        });
    }
};
