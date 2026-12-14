<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What's New changes are grouped by category (App\Enums\ReleaseCategory); older changes count as General. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('release_changes', function (Blueprint $table) {
            $table->string('category', 40)->default('general')->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('release_changes', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
