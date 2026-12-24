<?php

namespace Tests\Feature;

use App\Models\{Invoice, Property, Room, Unit, User};
use App\Services\{InvoiceService, InvoiceTableService, OwnerBillingService, SettingService};
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Validator};
use Tests\TestCase;

class OwnerBillingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        // Explicit, disposable fixtures: no migrations, seeders, or production connections.
        foreach ([
            'users' => ['name', 'role', 'email', 'created_by', 'owner_id'],
            'owners' => ['user_id', 'agent_id', 'phone', 'company_name', 'address', 'postcode', 'city', 'state'],
            'tenants' => ['user_id', 'created_by'],
            'properties' => ['owner_id', 'created_by', 'name', 'status'],
            'units' => ['owner_id', 'property_id', 'unit_no', 'status', 'created_by'],
            'rooms' => ['owner_id', 'unit_id', 'room_no', 'status', 'created_by'],
            'leases' => ['tenant_id', 'leasable_type', 'leasable_id'],
            'invoices' => ['parent_id', 'lease_id', 'user_id', 'billed_to', 'context', 'type', 'billable_type', 'billable_id', 'invoice_no', 'document_template_id', 'period', 'due_date', 'status', 'remarks', 'voided_at'],
            'invoice_items' => ['invoice_id', 'fee_type_id', 'lease_charge_id', 'description'],
            'fee_types' => ['user_id', 'name', 'category'],
            'document_templates' => ['user_id', 'category', 'status', 'title', 'html_template'],
            'document_sequences' => ['user_id', 'category', 'sequence'],
            'transactions' => ['invoice_id', 'payment_method', 'transaction_ref', 'receipt_no', 'document_template_id', 'payment_date', 'approved_by', 'remarks'],
            'wallets' => ['user_id', 'reserved_refund_id'], 'wallet_transactions' => ['wallet_id', 'type', 'reference_id', 'remarks', 'payment_method', 'payment_date'],
            'audit_logs' => ['user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($table, $columns) {
                $t->string('id')->primary(); $t->timestamps();
                foreach ($columns as $column) $t->text($column)->nullable();
                if (in_array($table, ['invoices', 'transactions'])) $t->softDeletes();
                foreach (match ($table) {
                    'invoices' => ['total_amount', 'amount_paid', 'amount_balance'],
                    'transactions' => ['amount_paid', 'amount_applied', 'amount_excess'],
                    'invoice_items', 'wallet_transactions' => ['amount'], 'wallets' => ['balance'], default => [],
                } as $column) $t->bigInteger($column)->default(0);
                if ($table === 'fee_types') { $t->boolean('is_system')->default(false); $t->boolean('is_active')->default(true); }
            });
        }
        Schema::create('leasable_owners', function (Blueprint $t) {
            $t->string('leasable_type'); $t->string('leasable_id'); $t->string('owner_id');
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('user_id'); $t->string('key'); $t->text('value'); $t->boolean('is_active')->default(true); $t->timestamps();
        });

        DB::table('users')->insert([
            ['id' => 'agent', 'role' => 'agentAdmin', 'name' => 'Agent', 'email' => 'agent@test.test', 'created_by' => null],
            ['id' => 'other-agent', 'role' => 'agentAdmin', 'name' => 'Other Agent', 'email' => 'other@test.test', 'created_by' => null],
            ['id' => 'owner', 'role' => 'owner', 'name' => 'Olivia Owner', 'email' => 'olivia@test.test', 'created_by' => 'agent'],
            ['id' => 'co-owner', 'role' => 'owner', 'name' => 'Colin Co', 'email' => 'colin@test.test', 'created_by' => 'agent'],
            ['id' => 'room-owner', 'role' => 'owner', 'name' => 'Rita Room', 'email' => 'rita@test.test', 'created_by' => 'agent'],
            ['id' => 'foreign-owner', 'role' => 'owner', 'name' => 'Frank', 'email' => 'frank@test.test', 'created_by' => 'other-agent'],
        ]);
        DB::table('owners')->insert([
            ['id' => 'o1', 'user_id' => 'owner', 'agent_id' => 'agent', 'phone' => '0123456789'],
            ['id' => 'o2', 'user_id' => 'co-owner', 'agent_id' => 'agent', 'phone' => null],
            ['id' => 'o3', 'user_id' => 'room-owner', 'agent_id' => 'agent', 'phone' => null],
            ['id' => 'o4', 'user_id' => 'foreign-owner', 'agent_id' => 'other-agent', 'phone' => null],
        ]);
        DB::table('properties')->insert([
            ['id' => 'p1', 'owner_id' => 'owner', 'created_by' => 'agent', 'name' => 'Sunrise', 'status' => 'Active'],
            ['id' => 'p2', 'owner_id' => 'foreign-owner', 'created_by' => 'other-agent', 'name' => 'Elsewhere', 'status' => 'Active'],
        ]);
        DB::table('units')->insert([
            ['id' => 'u1', 'owner_id' => 'owner', 'property_id' => 'p1', 'unit_no' => 'A-1', 'status' => 'Vacant', 'created_by' => 'agent'],
            ['id' => 'u2', 'owner_id' => 'owner', 'property_id' => 'p1', 'unit_no' => 'A-2', 'status' => 'Inactive', 'created_by' => 'agent'],
            ['id' => 'u3', 'owner_id' => 'foreign-owner', 'property_id' => 'p2', 'unit_no' => 'B-1', 'status' => 'Vacant', 'created_by' => 'other-agent'],
        ]);
        DB::table('rooms')->insert([
            ['id' => 'r1', 'owner_id' => null, 'unit_id' => 'u1', 'room_no' => 'R1', 'status' => 'Vacant', 'created_by' => 'agent'],
            ['id' => 'r2', 'owner_id' => 'room-owner', 'unit_id' => 'u1', 'room_no' => 'R2', 'status' => 'Vacant', 'created_by' => 'agent'],
        ]);
        DB::table('leasable_owners')->insert([
            ['leasable_type' => Unit::class, 'leasable_id' => 'u1', 'owner_id' => 'owner'],
            ['leasable_type' => Unit::class, 'leasable_id' => 'u1', 'owner_id' => 'co-owner'],
        ]);
        DB::table('fee_types')->insert([
            ['id' => 'mgmt', 'user_id' => 'agent', 'name' => 'Management Fee', 'category' => 'management'],
            ['id' => 'sink', 'user_id' => 'agent', 'name' => 'Sinking Fund', 'category' => 'management'],
            ['id' => 'foreign-fee', 'user_id' => 'other-agent', 'name' => 'Other Fee', 'category' => 'management'],
        ]);
        DB::table('document_templates')->insert([
            ['id' => 'invoice-template', 'user_id' => 'agent', 'category' => 'invoice', 'status' => 'active'],
            ['id' => 'receipt-template', 'user_id' => 'agent', 'category' => 'receipt', 'status' => 'active'],
        ]);
        DB::table('settings')->insert([
            'user_id' => 'agent', 'key' => 'processing_fee_config', 'is_active' => false,
            'value' => json_encode(config('settings.processing_fee_config')),
        ]);
        $this->rules([['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 10000, 'billing_day' => 1]]);
        $this->travelTo(Carbon::parse('2026-12-01 08:00:00', config('app.timezone')));
    }

    private function rules(array $rules, bool $active = true): void
    {
        DB::table('settings')->updateOrInsert(['user_id' => 'agent', 'key' => OwnerBillingService::SETTING_KEY],
            ['value' => json_encode(['rules' => $rules]), 'is_active' => $active]);
    }

    private function generate(bool $dryRun = false): int
    {
        return Model::withoutEvents(fn () => app(OwnerBillingService::class)->generate(User::findOrFail('agent'), dryRun: $dryRun));
    }

    public function test_bills_each_active_unit_owner_once_on_the_billing_day_with_owner_snapshot(): void
    {
        $this->assertSame(1, $this->generate(true));
        $this->assertSame(0, Invoice::count());

        $this->assertSame(1, $this->generate());
        $invoice = Invoice::sole();
        $this->assertSame(Invoice::CONTEXT_OWNER, $invoice->context);
        $this->assertSame(Invoice::TYPE_OWNER_CHARGE, $invoice->type);
        $this->assertSame([Unit::class, 'u1', 'owner'], [$invoice->billable_type, $invoice->billable_id, $invoice->user_id]);
        $this->assertNull($invoice->lease_id);
        $this->assertSame(10000, $invoice->total_amount);
        $this->assertSame('2026-12-01', $invoice->period->toDateString());
        $this->assertSame('2026-12-08', $invoice->due_date->toDateString());
        $this->assertSame('invoice-template', $invoice->document_template_id);
        $this->assertSame('Olivia Owner', $invoice->billed_to['name']);
        $this->assertSame('0123456789', $invoice->billed_to['phone']);
        $this->assertSame(['Colin Co'], $invoice->billed_to['co_owners']);
        $this->assertSame('Unit A-1', $invoice->billed_to['place']);
        $this->assertSame([['mgmt', 10000]], $invoice->items->map(fn ($i) => [$i->fee_type_id, $i->amount])->all());

        // Same day again, voided or not, never bills twice. Other days do nothing.
        $invoice->update(['status' => Invoice::STATUS_VOID]);
        $this->assertSame(0, $this->generate());
        $this->travelTo(Carbon::parse('2026-12-02'));
        $this->assertSame(0, $this->generate());
        $this->travelTo(Carbon::parse('2027-01-01'));
        $this->assertSame(1, $this->generate());
    }

    public function test_targets_group_rules_and_rooms_fall_back_to_the_unit_owner(): void
    {
        $this->rules([
            ['targets' => ['property', 'unit', 'room'], 'fee_type_id' => 'mgmt', 'amount' => 10000, 'billing_day' => 1],
            ['targets' => ['unit'], 'fee_type_id' => 'sink', 'amount' => 2500, 'billing_day' => 1],
            ['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 999, 'billing_day' => 15],
        ]);
        // Property p1, unit u1 (u2 is inactive), rooms r1 and r2. Other account's places are untouched.
        $this->assertSame(4, $this->generate());
        $byPlace = Invoice::with('items')->get()->keyBy('billable_id');
        $this->assertEqualsCanonicalizing(['p1', 'u1', 'r1', 'r2'], $byPlace->keys()->all());
        $this->assertSame(12500, $byPlace['u1']->total_amount);
        $this->assertEqualsCanonicalizing(['mgmt', 'sink'], $byPlace['u1']->items->pluck('fee_type_id')->all());
        $this->assertSame('owner', $byPlace['r1']->user_id);
        $this->assertSame('room-owner', $byPlace['r2']->user_id);
        $this->assertSame(Property::class, $byPlace['p1']->billable_type);
        $this->assertSame(Room::class, $byPlace['r2']->billable_type);
    }

    public function test_a_property_with_its_own_price_uses_it_for_its_units_and_rooms(): void
    {
        DB::table('properties')->insert(['id' => 'p3', 'owner_id' => 'owner', 'created_by' => 'agent', 'name' => 'Moonlight', 'status' => 'Active']);
        DB::table('units')->insert(['id' => 'u4', 'owner_id' => 'owner', 'property_id' => 'p3', 'unit_no' => 'C-1', 'status' => 'Vacant', 'created_by' => 'agent']);
        $this->rules([['targets' => ['property', 'unit', 'room'], 'fee_type_id' => 'mgmt', 'amount' => 5000, 'property_prices' => ['p3' => 4550], 'billing_day' => 1]]);
        $this->generate();
        $this->assertEquals(['p1' => 5000, 'u1' => 5000, 'r1' => 5000, 'r2' => 5000, 'p3' => 4550, 'u4' => 4550],
            Invoice::pluck('total_amount', 'billable_id')->all());

        // A new price only applies to later months.
        $this->rules([['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 5000, 'property_prices' => ['p3' => 6000], 'billing_day' => 1]]);
        $this->assertSame(0, $this->generate());
        $this->assertSame(4550, Invoice::where('billable_id', 'u4')->sole()->total_amount);
        $this->assertSame(['p1', 'p3'], OwnerBillingService::pricedProperties('agent')->pluck('id')->sort()->values()->all());
    }

    public function test_last_day_bills_next_month_and_changing_the_day_never_bills_a_month_twice(): void
    {
        $rule = ['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 5000];
        $this->rules([$rule + ['billing_day' => 'last', 'bill_for' => 'next']]);
        foreach (['2027-01-30' => 0, '2027-01-31' => 1, '2027-02-28' => 1] as $day => $expected) {
            $this->travelTo(Carbon::parse($day.' 00:20:00', config('app.timezone')));
            $this->assertSame($expected, $this->generate(), $day);
            $this->assertSame(0, $this->generate());
        }
        $first = Invoice::orderBy('period')->first();
        $this->assertSame(['2027-02-01', '2027-02-07'], [$first->period->toDateString(), $first->due_date->toDateString()]);
        $this->assertStringContainsString('(02/2027)', $first->remarks);

        // March was billed on 28 Feb, so moving to the 1st of the same month starts with April.
        $this->rules([$rule + ['billing_day' => 1, 'bill_for' => 'current']]);
        $this->travelTo(Carbon::parse('2027-03-01'));
        $this->assertSame(0, $this->generate());
        $this->travelTo(Carbon::parse('2027-04-01'));
        $this->assertSame(1, $this->generate());
    }

    public function test_charges_due_the_same_day_for_different_months_get_separate_invoices(): void
    {
        $this->rules([
            ['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 5000, 'billing_day' => 1, 'bill_for' => 'current'],
            ['targets' => ['unit'], 'fee_type_id' => 'sink', 'amount' => 2000, 'billing_day' => 1, 'bill_for' => 'next'],
        ]);
        $this->assertSame(2, $this->generate());
        $this->assertSame([5000, 2000], Invoice::orderBy('period')->pluck('total_amount')->all());
        $this->assertSame('2027-01-01', Invoice::orderByDesc('period')->first()->period->toDateString());
    }

    public function test_disabled_setting_or_inactive_fee_type_generates_nothing(): void
    {
        $this->rules([['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 10000, 'billing_day' => 1]], false);
        $this->assertSame(0, $this->generate());
        $this->rules([['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 10000, 'billing_day' => 1]]);
        DB::table('fee_types')->where('id', 'mgmt')->update(['is_active' => false]);
        $this->assertSame(0, $this->generate());
        $this->assertSame(0, Invoice::count());
    }

    public function test_new_owner_invoice_is_auto_paid_from_the_owner_wallet(): void
    {
        DB::table('wallets')->insert(['id' => 'w', 'user_id' => 'owner', 'balance' => 4000]);
        $this->assertSame(1, $this->generate());
        $invoice = Invoice::sole();
        $this->assertSame([4000, 6000, Invoice::STATUS_PARTIAL], [$invoice->amount_paid, $invoice->amount_balance, $invoice->status]);
        $this->assertSame(0, (int) DB::table('wallets')->where('id', 'w')->value('balance'));
        $this->assertSame('Wallet', DB::table('transactions')->where('invoice_id', $invoice->id)->value('payment_method'));
    }

    public function test_auto_pay_can_be_turned_off(): void
    {
        DB::table('wallets')->insert(['id' => 'w', 'user_id' => 'owner', 'balance' => 4000]);
        DB::table('settings')->insert(['user_id' => 'agent', 'key' => 'payment_config', 'is_active' => true,
            'value' => json_encode(['allow_unpaid_penalty' => false, 'auto_pay_from_wallet' => false])]);
        $this->generate();
        $this->assertSame(10000, Invoice::sole()->amount_balance);
        $this->assertSame(4000, (int) DB::table('wallets')->where('id', 'w')->value('balance'));
    }

    public function test_owner_overpayment_goes_to_owner_wallet_and_settles_earlier_owner_invoice(): void
    {
        $this->generate();
        $first = Invoice::sole();
        $this->travelTo(Carbon::parse('2027-01-01 08:00:00'));
        $this->generate();
        $second = Invoice::where('id', '!=', $first->id)->sole();
        $this->actingAs(User::findOrFail('agent'));

        Model::withoutEvents(fn () => app(InvoiceService::class)->recordPayment($second, [
            'amount_paid' => 250, 'payment_method' => 'Cash', 'payment_date' => '2027-01-01', 'transaction_ref' => null,
        ]));

        $this->assertSame(Invoice::STATUS_PAID, $second->fresh()->status);
        $this->assertSame(Invoice::STATUS_PAID, $first->fresh()->status);
        $this->assertSame(5000, (int) DB::table('wallets')->where('user_id', 'owner')->value('balance'));
    }

    public function test_owner_invoices_are_visible_only_to_the_managing_account(): void
    {
        $this->generate();
        $id = Invoice::sole()->id;
        $this->assertTrue(Invoice::query()->visibleTo('agent', 'agent')->whereKey($id)->exists());
        $this->assertFalse(Invoice::query()->visibleTo('other-agent', 'other-agent')->whereKey($id)->exists());
    }

    public function test_place_invoice_list_shows_owner_and_lease_invoices_of_that_place_only(): void
    {
        $this->rules([['targets' => ['unit', 'room'], 'fee_type_id' => 'mgmt', 'amount' => 10000, 'billing_day' => 1]]);
        $this->generate();
        DB::table('leases')->insert(['id' => 'l1', 'tenant_id' => null, 'leasable_type' => Room::class, 'leasable_id' => 'r2']);
        DB::table('invoices')->insert(['id' => 'lease-inv', 'lease_id' => 'l1', 'context' => 'tenant', 'type' => 'rent',
            'invoice_no' => 'INV-L1', 'status' => 'unpaid', 'total_amount' => 500, 'amount_balance' => 500, 'created_at' => now()]);

        $ids = fn ($place) => Invoice::query()->forPlace($place)->pluck('billable_id', 'invoice_no')->all();
        $this->assertSame(['u1'], array_values($ids(Unit::findOrFail('u1'))));
        $this->assertCount(2, $ids(Room::findOrFail('r2')));
        $this->assertArrayHasKey('INV-L1', $ids(Room::findOrFail('r2')));
        $this->assertSame([], $ids(Unit::findOrFail('u3')));

        $mine = app(InvoiceTableService::class)->placePage(Unit::findOrFail('u1'), 'agent', 'agent', false);
        $this->assertSame(1, $mine['pagination']['total']);
        $this->assertSame('Owner charge: Unit A-1', $mine['invoices'][0]['tenant']['context']);
        $this->assertSame(route('admin.owners.show', 'o1'), $mine['invoices'][0]['tenant']['url']);
        $this->assertSame(route('admin.units.show', 'u1'), $mine['invoices'][0]['tenant']['context_url']);
        $room = collect(app(InvoiceTableService::class)->placePage(Room::findOrFail('r2'), 'agent', 'agent', false)['invoices'])->keyBy('invoice_no');
        $this->assertSame(route('admin.rooms.show', 'r2'), $room['INV-L1']['tenant']['context_url']);
        $this->assertSame(0, app(InvoiceTableService::class)->placePage(Unit::findOrFail('u1'), 'other-agent', 'other-agent', false)['pagination']['total']);
    }

    public function test_owner_invoice_list_shows_only_that_owners_invoices_to_the_managing_account(): void
    {
        $this->rules([['targets' => ['unit', 'room'], 'fee_type_id' => 'mgmt', 'amount' => 10000, 'billing_day' => 1]]);
        $this->generate();
        $page = fn ($owner, $manager) => app(InvoiceTableService::class)->ownerPage($owner, $manager, $manager, false);
        // The owner pays for unit A-1 and its room R1 (no room owner); R2 has its own owner.
        $this->assertSame(['Owner charge: Room R1 (A-1)', 'Owner charge: Unit A-1'], collect($page('owner', 'agent')['invoices'])->pluck('tenant.context')->sort()->values()->all());
        $this->assertSame(1, $page('room-owner', 'agent')['pagination']['total']);
        $this->assertSame(0, $page('co-owner', 'agent')['pagination']['total']);
        $this->assertSame(0, $page('owner', 'other-agent')['pagination']['total']);
        $this->assertSame(0, app(InvoiceTableService::class)->ownerPage(null, 'agent', 'agent', false)['pagination']['total']);

        // The endpoint follows the owner show page: an agent cannot read another agent's owner.
        \Illuminate\Support\Facades\Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, fn () => auth()->user()));
        foreach (['invoice.tab', 'owner.show'] as $ability) \Illuminate\Support\Facades\Gate::define($ability, fn () => true);
        \Illuminate\Support\Facades\Gate::define('super-admin', fn () => false);
        $this->withoutMiddleware(\Illuminate\Auth\Middleware\EnsureEmailIsVerified::class); // Fixture users have no verification column.
        $ownerId = (string) \Illuminate\Support\Str::ulid(); // Route binding expects a ULID.
        DB::table('owners')->where('id', 'o1')->update(['id' => $ownerId]);
        $this->actingAs(User::findOrFail('other-agent'))->getJson(route('admin.invoices.owner-rows', $ownerId))->assertForbidden();
        $this->actingAs(User::findOrFail('agent'))->getJson(route('admin.invoices.owner-rows', $ownerId))->assertOk()->assertJsonPath('pagination.total', 2);
    }

    public function test_tenant_invoice_list_shows_only_that_tenants_lease_invoices_to_the_managing_account(): void
    {
        DB::table('leases')->insert([
            ['id' => 'l1', 'tenant_id' => 't1', 'leasable_type' => Room::class, 'leasable_id' => 'r2'],
            ['id' => 'l2', 'tenant_id' => 't2', 'leasable_type' => Room::class, 'leasable_id' => 'r2'],
        ]);
        foreach (['l1' => 'INV-T1', 'l2' => 'INV-T2'] as $lease => $no) {
            DB::table('invoices')->insert(['id' => $no, 'lease_id' => $lease, 'context' => 'tenant', 'type' => 'rent',
                'invoice_no' => $no, 'status' => 'unpaid', 'total_amount' => 500, 'amount_balance' => 500, 'created_at' => now()]);
        }
        $page = fn ($tenant, $manager) => app(InvoiceTableService::class)->tenantPage($tenant, $manager, $manager, false);

        $mine = $page('t1', 'agent');
        $this->assertSame(['INV-T1'], collect($mine['invoices'])->pluck('invoice_no')->all());
        $this->assertSame(route('admin.rooms.show', 'r2'), $mine['invoices'][0]['tenant']['context_url']);
        $this->assertSame(0, $page('t1', 'other-agent')['pagination']['total']);
        $this->assertSame(0, $page(null, 'agent')['pagination']['total']);

        // The endpoint follows the tenant show page: an agent cannot read another agent's tenant.
        \Illuminate\Support\Facades\Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, fn () => auth()->user()));
        foreach (['invoice.tab', 'tenant.show'] as $ability) \Illuminate\Support\Facades\Gate::define($ability, fn () => true);
        \Illuminate\Support\Facades\Gate::define('super-admin', fn () => false);
        $this->withoutMiddleware(\Illuminate\Auth\Middleware\EnsureEmailIsVerified::class); // Fixture users have no verification column.
        $tenantId = (string) \Illuminate\Support\Str::ulid(); // Route binding expects a ULID.
        DB::table('tenants')->insert(['id' => $tenantId, 'user_id' => 'tenant-user', 'created_by' => 'agent']);
        DB::table('leases')->where('id', 'l1')->update(['tenant_id' => $tenantId]);
        $this->actingAs(User::findOrFail('other-agent'))->getJson(route('admin.invoices.tenant-rows', $tenantId))->assertForbidden();
        $this->actingAs(User::findOrFail('agent'))->getJson(route('admin.invoices.tenant-rows', $tenantId))
            ->assertOk()->assertJsonPath('pagination.total', 1)->assertJsonPath('invoices.0.invoice_no', 'INV-T1');
    }

    public function test_settings_form_saves_property_prices_sent_as_json(): void
    {
        \Illuminate\Support\Facades\Gate::swap(new \Illuminate\Auth\Access\Gate($this->app, fn () => auth()->user()));
        \Illuminate\Support\Facades\Gate::before(fn () => true);
        $this->withoutMiddleware();
        $save = fn (string $prices) => $this->actingAs(User::findOrFail('agent'))->patch(route('admin.settings.update'), [
            'tab' => 'payment', 'is_active' => ['owner_billing_config' => '1'],
            'owner_billing_config' => ['rules' => [['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => '50',
                'property_prices' => $prices, 'billing_day' => 'last', 'bill_for' => 'next']]],
        ]);
        $save('[{"property_id":"p1","amount":"45.50"}]')->assertSessionHasNoErrors()->assertRedirect();
        $stored = fn () => data_get(app(SettingService::class)->getEffectiveSettings('agent'), 'owner_billing_config.value.rules.0.property_prices');
        $this->assertSame(['p1' => 4550], $stored());
        $save('[{"property_id":"p2","amount":"1"}]')->assertSessionHasErrors();
        $save('not json')->assertSessionHasErrors();
        $this->assertSame(['p1' => 4550], $stored());
    }

    public function test_settings_rules_are_validated_and_stored_in_cents(): void
    {
        $rules = OwnerBillingService::validationRules('agent') + ['is_active.owner_billing_config' => ['required', 'boolean']];
        $valid = ['owner_billing_config' => ['rules' => [
            ['targets' => ['unit', 'room'], 'fee_type_id' => 'mgmt', 'amount' => '100.50', 'billing_day' => '1'],
        ]], 'is_active' => ['owner_billing_config' => '1']];
        $this->assertTrue(Validator::make($valid, $rules)->passes());
        foreach ([
            ['property_prices' => [['property_id' => 'p2', 'amount' => '45.50']]], // another account's property
            ['property_prices' => [['property_id' => 'p1', 'amount' => '0']]],
            ['property_prices' => [['property_id' => 'p1', 'amount' => '1'], ['property_id' => 'p1', 'amount' => '2']]],
            ['property_prices' => 'broken'], ['bill_for' => 'previous'], ['targets' => ['unit', 'unit']],
            ['fee_type_id' => 'foreign-fee'], ['targets' => ['lease']], ['amount' => '0'], ['billing_day' => '29'], ['targets' => []],
        ] as $change) {
            $input = $valid;
            $input['owner_billing_config']['rules'][0] = array_merge($input['owner_billing_config']['rules'][0], $change);
            $this->assertTrue(Validator::make($input, $rules)->fails(), json_encode($change));
        }

        // Two charges may target the same places with different fee types, but not with the same one.
        $two = $valid;
        $two['owner_billing_config']['rules'][] = ['targets' => ['unit'], 'fee_type_id' => 'sink', 'amount' => '20', 'billing_day' => 'last',
            'bill_for' => 'next', 'property_prices' => [['property_id' => 'p1', 'amount' => '45.50']]];
        $this->assertTrue(Validator::make($two, $rules)->passes());
        $this->assertSame(['property_prices' => ['p1' => 4550], 'billing_day' => 'last', 'bill_for' => 'next', 'mode' => 'auto'],
            array_slice(OwnerBillingService::normalizeRules($two['owner_billing_config']['rules'])[1], 3));

        // A manual charge needs the button it is linked with instead of a day and month.
        $manual = $valid;
        $manual['owner_billing_config']['rules'][0] = ['mode' => 'manual', 'link_with' => 'utilities_reading',
            'targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => '45.50'];
        $this->assertTrue(Validator::make($manual, $rules)->passes());
        $this->assertSame([['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 4550, 'property_prices' => [],
            'mode' => 'manual', 'link_with' => 'utilities_reading']],
            OwnerBillingService::normalizeRules($manual['owner_billing_config']['rules']));
        foreach ([['link_with' => null], ['link_with' => 'electricity'], ['mode' => 'sometimes'], ['mode' => 'auto']] as $change) {
            $input = $manual;
            $input['owner_billing_config']['rules'][0] = array_merge($input['owner_billing_config']['rules'][0], $change);
            $this->assertTrue(Validator::make($input, $rules)->fails(), json_encode($change));
        }

        $two['owner_billing_config']['rules'][1]['fee_type_id'] = 'mgmt';
        $this->assertTrue(Validator::make($two, $rules)->fails());

        app(SettingService::class)->saveOwnerBillingSettings('agent', $valid['owner_billing_config']['rules'], true);
        $this->assertSame([['targets' => ['unit', 'room'], 'fee_type_id' => 'mgmt', 'amount' => 10050,
            'property_prices' => [], 'billing_day' => 1, 'bill_for' => 'current', 'mode' => 'auto']],
            data_get(app(SettingService::class)->getEffectiveSettings('agent'), 'owner_billing_config.value.rules'));
        app(SettingService::class)->saveOwnerBillingSettings('agent', [], true);
        $this->assertSame([], data_get(app(SettingService::class)->getEffectiveSettings('agent'), 'owner_billing_config.value.rules'));
    }

    public function test_manual_charges_are_left_to_the_linked_button_and_offered_once_per_month(): void
    {
        $manual = ['mode' => 'manual', 'link_with' => 'utilities_reading', 'targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 4550,
            'property_prices' => ['p1' => 5000]];
        $charges = function (string $month) {
            $config = app(SettingService::class)->getEffectiveSettings('agent');
            return app(OwnerBillingService::class)->linkedCharges(User::findOrFail('agent'), $config, 'utilities_reading', Carbon::parse($month));
        };

        // The switch belongs to automatic charges, so a manual charge is offered with it off, and never billed by the schedule.
        $this->rules([$manual], false);
        $this->assertSame([['u1', 'owner', 'Management Fee', 5000]], $charges('2026-12-01')
            ->map(fn ($c) => [$c['place']->id, $c['payer']->id, $c['items'][0]['name'], $c['items'][0]['amount']])->all());
        $this->rules([$manual]);
        $this->assertSame(0, $this->generate());

        // A month already billed automatically is not offered again after switching to manual.
        $this->rules([['targets' => ['unit'], 'fee_type_id' => 'mgmt', 'amount' => 4550, 'billing_day' => 1]]);
        $this->assertCount(0, $charges('2026-12-01'));
        $this->assertSame(1, $this->generate());
        $this->rules([$manual]);
        $this->assertCount(0, $charges('2026-12-01'));
        $this->assertCount(1, $charges('2027-01-01'));
    }
}
