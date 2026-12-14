<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tenant's own (home) address, used by agreement templates as tenant_address. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('tenants', 'address')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->text('address')->nullable()->after('occupation');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tenants', 'address')) {
            Schema::table('tenants', function (Blueprint $table) {
                $table->dropColumn('address');
            });
        }
    }
};
