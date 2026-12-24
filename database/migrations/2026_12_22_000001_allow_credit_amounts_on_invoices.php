<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A water reading lower than the previous one is billed as a credit, so these amounts can be below zero. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->bigInteger('total_amount')->change();
            $table->bigInteger('amount_paid')->default(0)->change();
            $table->bigInteger('amount_balance')->default(0)->change();
        });
        Schema::table('invoice_items', fn (Blueprint $table) => $table->bigInteger('amount')->change());
        Schema::table('utility_allocations', fn (Blueprint $table) => $table->bigInteger('amount')->change());
    }

    public function down(): void
    {
        if (DB::table('invoices')->where('total_amount', '<', 0)->orWhere('amount_paid', '<', 0)->orWhere('amount_balance', '<', 0)->exists()
            || DB::table('invoice_items')->where('amount', '<', 0)->exists()
            || DB::table('utility_allocations')->where('amount', '<', 0)->exists()) {
            throw new RuntimeException('Credit invoices exist. Their negative amounts would be lost by this rollback.');
        }
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('total_amount')->change();
            $table->unsignedBigInteger('amount_paid')->default(0)->change();
            $table->unsignedBigInteger('amount_balance')->default(0)->change();
        });
        Schema::table('invoice_items', fn (Blueprint $table) => $table->unsignedBigInteger('amount')->change());
        Schema::table('utility_allocations', fn (Blueprint $table) => $table->unsignedInteger('amount')->change());
    }
};
