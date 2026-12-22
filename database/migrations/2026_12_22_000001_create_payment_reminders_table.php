<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Payment reminders a manager reviewed and sent to a tenant: what was said, by whom, and what was owed then.
 * Accounts that can see invoices may send them and set their own wording; staff get either only when their manager
 * ticks it in the staff role.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['invoice.send payment reminder', 'invoice.edit reminder templates'];

    public function up(): void
    {
        if (!Schema::hasTable('payment_reminders')) {
            Schema::create('payment_reminders', function (Blueprint $table) {
                $table->ulid('id')->primary();
                // One press of Send. Unique with the lease, so a repeated request never reminds a tenant twice.
                $table->ulid('batch_id');
                $table->foreignUlid('lease_id')->constrained('leases')->cascadeOnDelete();
                $table->foreignUlid('tenant_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignUlid('sent_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('notification_id')->nullable();
                $table->string('channel', 20)->default('app');
                $table->string('stage', 20);
                $table->string('language', 5);
                $table->unsignedInteger('days_overdue');
                $table->bigInteger('amount'); // sen
                $table->json('invoice_ids');
                $table->text('message');
                $table->timestamps();
                $table->unique(['batch_id', 'lease_id']);
                $table->index(['lease_id', 'created_at']);
            });
        }

        DB::table('users')->whereIn('role', ['agentAdmin', 'ownerAdmin'])
            ->select(['id', 'account_permissions'])->chunkById(200, function ($users) {
                foreach ($users as $user) {
                    $grants = json_decode($user->account_permissions ?? '[]', true) ?: [];
                    $updated = array_values(array_unique([...$grants, ...self::PERMISSIONS]));
                    if (!in_array('invoice.tab', $grants, true) || $updated === $grants) continue;
                    DB::table('users')->where('id', $user->id)->update(['account_permissions' => json_encode($updated)]);
                }
            });
    }

    public function down(): void
    {
        // Keep administrator permission choices on rollback.
        Schema::dropIfExists('payment_reminders');
    }
};
