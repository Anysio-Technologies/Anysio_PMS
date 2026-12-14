<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the tenant uses the place for (e.g. Fish Farming), used by agreement templates as premises_use. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('leases', 'premises_use')) {
            Schema::table('leases', function (Blueprint $table) {
                $table->string('premises_use', 255)->nullable()->after('term_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leases', 'premises_use')) {
            Schema::table('leases', function (Blueprint $table) {
                $table->dropColumn('premises_use');
            });
        }
    }
};
