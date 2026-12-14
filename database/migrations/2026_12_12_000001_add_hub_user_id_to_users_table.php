<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links a PMS user to their Anysio hub account. Usually the same id; it can differ when a person
     * already had a hub account before their PMS record was linked. Empty for people without a login.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->ulid('hub_user_id')->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['hub_user_id']);
            $table->dropColumn('hub_user_id');
        });
    }
};
