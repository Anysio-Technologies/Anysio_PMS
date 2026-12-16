<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Smart Scan, the paid add-on that reads water meter photos. user_management.smart_scan is the switch per customer;
 * meter_scans keeps each photo and what was read from it, so a person can check it and the reading can be traced.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('user_management', 'smart_scan')) {
            Schema::table('user_management', function (Blueprint $table) {
                $table->boolean('smart_scan')->default(false)->after('subscription_status');
            });
        }
        if (!Schema::hasTable('meter_scans')) {
            Schema::create('meter_scans', function (Blueprint $table) {
                $table->ulid('id')->primary();
                $table->foreignUlid('management_user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignUlid('utility_service_id')->nullable()->constrained('utility_services')->nullOnDelete();
                $table->foreignUlid('utility_id')->nullable()->constrained('utilities')->nullOnDelete();
                $table->foreignUlid('scanned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('photo_path');
                $table->string('cut_path')->nullable();
                $table->char('photo_sha256', 64);
                $table->json('reading');
                $table->json('usage');
                $table->timestamps();
                $table->index(['management_user_id', 'photo_sha256']);
                $table->index(['utility_service_id', 'utility_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_scans');
        if (Schema::hasColumn('user_management', 'smart_scan')) {
            Schema::table('user_management', function (Blueprint $table) {
                $table->dropColumn('smart_scan');
            });
        }
    }
};
