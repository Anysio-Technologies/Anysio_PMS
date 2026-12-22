<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What customers ask the chatbot for and it cannot do yet: questions grouped by meaning, with the admin's decision. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chatbot_requests', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->string('kind', 20);
            $table->string('decision', 20)->default('undecided');
            $table->timestamps();
        });
        // Only the number of the question is kept here; its text goes with the conversation after 90 days.
        Schema::create('chatbot_request_questions', function (Blueprint $table) {
            $table->unsignedBigInteger('conversation_id')->primary();
            // Null: sorted, but not about the system.
            $table->foreignId('request_id')->nullable()->constrained('chatbot_requests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chatbot_request_questions');
        Schema::dropIfExists('chatbot_requests');
    }
};
