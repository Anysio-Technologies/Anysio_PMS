<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How many questions of each company used a chatbot tool, per month (the monthly allowance). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatbot_usages', function (Blueprint $table) {
            $table->id();
            // The company's main account. No foreign key: the count stays when the account goes.
            $table->string('company_id', 26);
            $table->char('month', 7); // 2026-12
            $table->unsignedInteger('used')->default(0);
            $table->unique(['company_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_usages');
    }
};
