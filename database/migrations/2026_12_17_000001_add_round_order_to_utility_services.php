<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Smart Scan Walk Round: the order a person walks a building's water meters in, set once and kept for every month.
 * Empty means "not arranged yet": those meters follow in the page's usual property / unit / room order.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('utility_services', 'round_order')) {
            Schema::table('utility_services', function (Blueprint $table) {
                $table->unsignedInteger('round_order')->nullable()->after('meter_number');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('utility_services', 'round_order')) {
            Schema::table('utility_services', function (Blueprint $table) {
                $table->dropColumn('round_order');
            });
        }
    }
};
