<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * One invoice can now bill several maintenance jobs of the same payer, one line per job,
 * so the job link moves from the invoice to its line. Existing links are copied first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('invoice_items', 'maintenance_id')) {
            Schema::table('invoice_items', function (Blueprint $table) {
                $table->foreignUlid('maintenance_id')->nullable()->after('lease_charge_id')->constrained('maintenance')->nullOnDelete();
            });
        }
        if (!Schema::hasColumn('invoices', 'maintenance_id')) return;

        DB::table('invoices')->whereNotNull('maintenance_id')->select(['id', 'maintenance_id'])->orderBy('id')
            ->chunk(500, function ($invoices) {
                foreach ($invoices as $invoice) {
                    DB::table('invoice_items')->where('invoice_id', $invoice->id)->update(['maintenance_id' => $invoice->maintenance_id]);
                }
            });
        Schema::table('invoices', fn (Blueprint $table) => $table->dropConstrainedForeignId('maintenance_id'));
    }

    public function down(): void
    {
        $shared = DB::table('invoice_items')->whereNotNull('maintenance_id')
            ->select('invoice_id')->groupBy('invoice_id')->havingRaw('COUNT(DISTINCT maintenance_id) > 1')->exists();
        if ($shared) {
            throw new RuntimeException('Some invoices bill more than one maintenance job. Preserve these records before rolling back.');
        }
        Schema::table('invoices', function (Blueprint $table) {
            $table->foreignUlid('maintenance_id')->nullable()->constrained('maintenance')->nullOnDelete();
        });
        DB::table('invoice_items')->whereNotNull('maintenance_id')->select(['invoice_id', 'maintenance_id'])->distinct()->orderBy('invoice_id')
            ->chunk(500, function ($items) {
                foreach ($items as $item) {
                    DB::table('invoices')->where('id', $item->invoice_id)->update(['maintenance_id' => $item->maintenance_id]);
                }
            });
        Schema::table('invoice_items', fn (Blueprint $table) => $table->dropConstrainedForeignId('maintenance_id'));
    }
};
