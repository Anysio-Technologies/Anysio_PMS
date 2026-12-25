<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            // The management account that owns the report.
            $table->foreignUlid('user_id')->constrained()->cascadeOnDelete();
            // The person who made it; empty for the default reports.
            $table->foreignUlid('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Which default report this is. Kept after deletion, so it is never given twice.
            $table->string('default_key', 40)->nullable();
            $table->string('name', 80);
            $table->string('about', 160)->nullable();
            $table->string('topic', 40);
            // Short codes from the approved list, never table or column names.
            $table->json('definition');
            $table->boolean('is_shared')->default(false);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['user_id', 'default_key']);
            $table->index(['user_id', 'is_shared']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
