<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Share invite link": a one-time link an agent or owner sends a tenant or owner (for example on
     * WhatsApp), so they choose their own email. Only a hash of the link's token is stored.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('invite_token_hash', 64)->nullable()->unique();
            $table->timestamp('invite_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['invite_token_hash']);
            $table->dropColumn(['invite_token_hash', 'invite_expires_at']);
        });
    }
};
