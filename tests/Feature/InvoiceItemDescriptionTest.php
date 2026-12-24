<?php

namespace Tests\Feature;

use App\Models\{Invoice, Property};
use App\Services\InvoiceService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

/** Optional item descriptions stay as typed on every way an invoice is made. */
class InvoiceItemDescriptionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        view()->share('errors', new \Illuminate\Support\ViewErrorBag());
        foreach ([
            'users' => ['name', 'created_by', 'owner_id'],
            'tenants' => ['user_id', 'created_by'],
            'properties' => ['owner_id'], 'units' => ['owner_id', 'property_id'], 'rooms' => ['unit_id'],
            'leases' => ['tenant_id', 'leasable_type', 'leasable_id'],
            'invoices' => ['lease_id', 'user_id', 'context', 'billable_type', 'billable_id', 'invoice_no', 'document_template_id', 'status', 'remarks', 'voided_at'],
            'invoice_items' => ['invoice_id', 'fee_type_id', 'lease_charge_id', 'description'], 'fee_types' => ['name'],
            'document_templates' => ['user_id'],
            'transactions' => ['invoice_id', 'receipt_no', 'payment_method', 'transaction_ref', 'payment_date', 'remarks'],
            'wallets' => ['user_id'], 'wallet_transactions' => ['wallet_id', 'reference_id', 'type', 'remarks', 'payment_method', 'payment_date'],
            // New invoices take their payment terms from the account that manages the lease (owner -> agent).
            'owners' => ['user_id', 'agent_id'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($table, $columns) {
                $t->string('id')->primary(); $t->timestamps();
                foreach ($columns as $column) $t->text($column)->nullable();
                if (in_array($table, ['invoices', 'transactions'])) $t->softDeletes();
                foreach (match ($table) {
                    'invoices' => ['total_amount', 'amount_balance'], 'transactions' => ['amount_paid', 'amount_applied', 'amount_excess'],
                    'wallets' => ['balance'], 'wallet_transactions' => ['amount'], default => [],
                } as $column) $t->bigInteger($column)->default(0);
            });
        }
        foreach (['manager', 'other', 'alice', 'bob', 'owner'] as $id) {
            $this->insert('users', ['id' => $id, 'name' => ucfirst($id)]);
        }
        $this->insert('tenants', ['id' => 'ta', 'user_id' => 'alice', 'created_by' => 'manager']);
        $this->insert('tenants', ['id' => 'tb', 'user_id' => 'bob', 'created_by' => 'other']);
        $this->insert('properties', ['id' => 'p', 'owner_id' => 'owner']);
        foreach (['la' => 'ta', 'la2' => 'ta', 'lb' => 'tb'] as $id => $tenant) {
            $this->insert('leases', ['id' => $id, 'tenant_id' => $tenant, 'leasable_type' => Property::class, 'leasable_id' => 'p']);
        }
        $this->insert('document_templates', ['id' => 'doc', 'user_id' => 'manager']);
        foreach (['ia' => 'la', 'ia2' => 'la2', 'ib' => 'lb'] as $id => $lease) {
            $this->insert('invoices', ['id' => $id, 'lease_id' => $lease, 'invoice_no' => strtoupper($id), 'total_amount' => 100000, 'document_template_id' => 'doc', 'status' => 'paid']);
        }
        $this->insert('fee_types', ['id' => 'rent', 'name' => 'Rental']);
        $this->insert('fee_types', ['id' => 'fee', 'name' => 'Service fee']);
        $this->insert('invoice_items', ['id' => 'item1', 'invoice_id' => 'ia', 'fee_type_id' => 'rent', 'description' => 'October rent']);
        $this->insert('invoice_items', ['id' => 'item2', 'invoice_id' => 'ia', 'fee_type_id' => 'fee', 'description' => null]);
        $this->insert('transactions', ['id' => 'receipt', 'invoice_id' => 'ia', 'amount_paid' => 120000, 'amount_applied' => 100000, 'amount_excess' => 20000, 'payment_date' => '2026-10-20', 'receipt_no' => 'R1', 'payment_method' => 'bank_transfer']);
        $this->insert('wallets', ['id' => 'wa', 'user_id' => 'alice', 'balance' => 99999999]);
        $this->insert('wallets', ['id' => 'wb', 'user_id' => 'bob', 'balance' => 88888888]);
    }

    private function insert(string $table, array $data): void
    {
        DB::table($table)->insert($data + ['created_at' => '2026-10-20 12:34:00', 'updated_at' => '2026-10-20 12:34:00']);
    }

    public function test_optional_descriptions_survive_charge_initial_and_recurring_invoice_writes(): void
    {
        Schema::table('fee_types', function (Blueprint $t) {
            $t->string('user_id')->nullable(); $t->string('category')->default('rent');
            $t->boolean('is_system')->default(true); $t->boolean('is_active')->default(true);
        });
        Schema::table('document_templates', function (Blueprint $t) {
            $t->string('category')->default('invoice'); $t->string('status')->default('active');
        });
        Schema::table('invoices', function (Blueprint $t) {
            foreach (['type', 'period', 'due_date', 'parent_id'] as $column) $t->string($column)->nullable();
            $t->bigInteger('amount_paid')->default(0);
        });
        Schema::table('invoice_items', fn (Blueprint $t) => $t->bigInteger('amount')->default(0));
        Schema::create('lease_charges', function (Blueprint $t) {
            $t->string('id')->primary(); $t->timestamps(); $t->softDeletes();
            foreach (['lease_id', 'fee_type_id', 'description', 'charge_type', 'frequency'] as $column) $t->string($column);
            $t->bigInteger('amount'); $t->date('next_billing_date')->nullable();
            $t->boolean('is_active'); $t->integer('sort_order');
        });
        $user = \App\Models\User::findOrFail('manager');
        $this->actingAs($user);
        $sequence = \Mockery::mock(\App\Services\DocumentSequenceService::class);
        $sequence->shouldReceive('generateInvoiceNumber')->andReturnUsing(fn () => 'TEST-'.\Illuminate\Support\Str::ulid());
        $settings = \Mockery::mock(\App\Services\SettingService::class);
        $settings->shouldReceive('getEffectiveSettings')->andReturn([]);
        $settings->shouldReceive('isFeeTypeActive')->andReturn(true);
        $settings->shouldReceive('allowsAutomaticWalletPayment')->andReturn(false);
        $this->app->instance(\App\Services\DocumentSequenceService::class, $sequence);
        $this->app->instance(\App\Services\SettingService::class, $settings);
        $service = app(InvoiceService::class);
        // Recurring generation re-reads the lease row and bills the period containing today, so store the
        // lease's state and fix the date inside the second period.
        Schema::table('leases', function (Blueprint $t) {
            $t->date('start_date')->nullable(); $t->date('end_date')->nullable(); $t->boolean('is_current')->default(false);
            $t->string('status')->nullable();
            foreach (['cancelled_at', 'checked_out_at', 'agreement_ended_at'] as $column) $t->date($column)->nullable();
        });
        DB::table('leases')->where('id', 'la')->update(['start_date' => '2026-10-01', 'end_date' => '2027-12-31', 'is_current' => true, 'status' => 'New']);
        Schema::create('refunds', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('lease_id'); $t->string('status'); $t->timestamps();
        });
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-15 09:00:00', config('app.timezone')));
        $lease = \App\Models\Lease::findOrFail('la');
        $descriptions = [[], ['description' => null], ['description' => ''], ['description' => " \t "], ['description' => ' Meter 123 ']];
        $charges = array_map(fn ($description) => $description + ['fee_type_id' => 'rent', 'amount' => 12.34, 'frequency' => 'monthly'], $descriptions);
        // Disable observers only inside the isolated persistence test; no real database is used.
        \Illuminate\Database\Eloquent\Model::withoutEvents(function () use ($service, $lease, $user, $charges) {
            $method = new \ReflectionMethod(\App\Services\LeaseService::class, 'createLeaseCharges');
            $method->invoke(app(\App\Services\LeaseService::class), $lease, ['charges' => $charges]);
            $this->assertSame(['', '', '', '', ' Meter 123 '], $lease->charges()->orderBy('sort_order')->pluck('description')->all());
            $initial = $service->createInitialInvoiceForLease($lease, $user);
            $this->assertSame(5, $initial->count());
            $this->assertSame(['', '', '', '', ' Meter 123 '], $initial->flatMap->items->pluck('description')->all());
            $this->assertSame(1, $service->generateRecurringInvoices($lease));
            $recurring = Invoice::where('lease_id', 'la')->whereDate('period', '2026-11-01')->firstOrFail();
            $this->assertSame(['', '', '', '', ' Meter 123 '], $recurring->items->pluck('description')->all());
            $this->assertSame(6170, $recurring->total_amount);
            $manual = $service->createManualInvoice($lease, ['items' => $charges, 'period' => '2026-12-01', 'due_date' => '2026-12-08']);
            $this->assertSame(['', '', '', '', ' Meter 123 '], $manual->items->pluck('description')->all());
        });
    }
}
