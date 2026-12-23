<?php

namespace Tests\Feature;

use App\Models\{Invoice, Property, Room, Unit, User};
use App\Services\PlaceStatementService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Tests\TestCase;

class PlaceStatementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach ([
            'users' => ['name', 'role', 'email', 'phone', 'created_by', 'owner_id', 'email_verified_at'],
            'owners' => ['user_id', 'agent_id', 'phone', 'company_name', 'address', 'postcode', 'city', 'state'],
            'properties' => ['owner_id', 'created_by', 'name', 'status'],
            'units' => ['owner_id', 'property_id', 'unit_no', 'status', 'created_by'],
            'rooms' => ['unit_id', 'room_no', 'status', 'created_by'],
            'invoices' => ['lease_id', 'user_id', 'context', 'type', 'billable_type', 'billable_id', 'invoice_no', 'period', 'status'],
            'invoice_items' => ['invoice_id', 'fee_type_id', 'description'],
            'fee_types' => ['name'],
            'transactions' => ['invoice_id', 'payment_method', 'receipt_no', 'payment_date'],
            'wallets' => ['user_id'],
            'companies' => ['user_id', 'name', 'address', 'phone', 'email', 'logo', 'ssm_old_number', 'ssm_new_number'],
            'company_user' => ['company_id', 'user_id'],
            'audit_logs' => ['user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'],
            'leasable_owners' => ['leasable_type', 'leasable_id', 'owner_id'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($table, $columns) {
                $t->string('id')->nullable();
                $t->timestamps();
                foreach ($columns as $column) $t->text($column)->nullable();
                if (in_array($table, ['invoices', 'transactions'])) $t->softDeletes();
                foreach (['invoices' => ['total_amount', 'amount_paid', 'amount_balance'], 'transactions' => ['amount_applied', 'amount_paid'],
                    'invoice_items' => ['amount'], 'wallets' => ['balance']][$table] ?? [] as $column) $t->bigInteger($column)->default(0);
            });
        }
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('user_id'); $t->string('key'); $t->text('value'); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        foreach ([['agent', 'agentAdmin', 'Awana Management'], ['other-agent', 'agentAdmin', 'Other'], ['owner', 'owner', 'Olivia Owner'],
            ['old-owner', 'owner', 'Oscar Old'], ['foreign', 'owner', 'Frank']] as [$id, $role, $name]) {
            DB::table('users')->insert(['id' => $id, 'role' => $role, 'name' => $name, 'email' => $id.'@test.test',
                'created_by' => $role === 'owner' ? ($id === 'foreign' ? 'other-agent' : 'agent') : null, 'email_verified_at' => '2026-01-01']);
        }
        DB::table('owners')->insert([
            ['id' => 'o1', 'user_id' => 'owner', 'agent_id' => 'agent', 'phone' => '0123456789', 'address' => '4 Lorong Test'],
            ['id' => 'o2', 'user_id' => 'foreign', 'agent_id' => 'other-agent', 'phone' => null, 'address' => null],
        ]);
        DB::table('properties')->insert([
            ['id' => 'p1', 'owner_id' => 'owner', 'created_by' => 'agent', 'name' => 'Awana'],
            ['id' => 'p2', 'owner_id' => 'foreign', 'created_by' => 'other-agent', 'name' => 'Elsewhere'],
        ]);
        DB::table('units')->insert([
            ['id' => 'u1', 'owner_id' => 'owner', 'property_id' => 'p1', 'unit_no' => 'D-1-4', 'created_by' => 'agent'],
            ['id' => 'u2', 'owner_id' => 'foreign', 'property_id' => 'p2', 'unit_no' => 'X-1', 'created_by' => 'other-agent'],
            ['id' => 'u3', 'owner_id' => null, 'property_id' => 'p1', 'unit_no' => 'D-1-5', 'created_by' => 'agent'],
        ]);
        DB::table('rooms')->insert(['id' => 'r1', 'unit_id' => 'u1', 'room_no' => 'R1', 'created_by' => 'agent']);
        DB::table('fee_types')->insert([['id' => 'mgmt', 'name' => 'Maintenance Fee'], ['id' => 'ins', 'name' => 'Insurance'], ['id' => 'water', 'name' => 'Water']]);
        $this->travelTo(Carbon::parse('2026-12-23 09:00:00'));
    }

    /** @param array<int, array{0: string, 1: int, 2?: string}> $items */
    private function invoice(string $no, string $date, array $items, array $attributes = []): void
    {
        $total = $attributes['total_amount'] ?? array_sum(array_column($items, 1));
        DB::table('invoices')->insert($attributes + ['id' => $no, 'invoice_no' => $no, 'context' => 'owner', 'user_id' => 'owner',
            'billable_type' => Unit::class, 'billable_id' => 'u1', 'period' => substr($date, 0, 7).'-01', 'status' => 'unpaid',
            'total_amount' => $total, 'amount_balance' => $total, 'created_at' => $date.' 08:00:00']);
        foreach ($items as $i => $item) {
            DB::table('invoice_items')->insert(['id' => $no.$i, 'invoice_id' => $no, 'fee_type_id' => $item[0], 'amount' => $item[1], 'description' => $item[2] ?? null]);
        }
    }

    private function pay(string $no, string $invoice, string $date, int $cents, int $received = 0): void
    {
        DB::table('transactions')->insert(['id' => $no, 'receipt_no' => $no, 'invoice_id' => $invoice, 'payment_date' => $date, 'payment_method' => 'cash',
            'amount_applied' => $cents, 'amount_paid' => $received ?: $cents, 'created_at' => $date.' 10:00:00']);
        DB::table('invoices')->where('id', $invoice)->incrementEach(['amount_paid' => $cents, 'amount_balance' => -$cents]);
    }

    private function statement(string $from = '2026-01-01', string $to = '2026-12-23', $place = null): array
    {
        return app(PlaceStatementService::class)->build($place ?? Unit::find('u1'), Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay());
    }

    private function lines(array $statement): array
    {
        return $statement['rows']->map(fn ($row) => [$row['day'], $row['doc_no'], $row['description'], $row['debit'], $row['credit'], $row['balance']])->all();
    }

    public function test_lists_each_fee_and_receipt_oldest_first_with_a_running_balance_that_matches_what_is_unpaid(): void
    {
        $this->invoice('IV-0', '2025-12-01', [['mgmt', 4550]]);
        $this->pay('OR-0', 'IV-0', '2025-12-20', 1000);
        $this->invoice('IV-2', '2026-04-01', [['ins', 6300], ['mgmt', 4550, 'Maintenance Fee'], ['water', 1100, 'Water charges; 2026-03-01 to 2026-03-31; 10 m3; flat']]);
        $this->invoice('IV-1', '2026-01-01', [['mgmt', 4550]]);
        $this->pay('OR-1', 'IV-1', '2026-04-01', 4550, 9999);

        $statement = $this->statement();
        $this->assertSame(3550, $statement['opening']);
        $this->assertSame([
            ['2026-01-01', 'IV-1', 'Maintenance Fee - January 2026', 4550, 0, 8100],
            ['2026-04-01', 'IV-2', 'Insurance - April 2026', 6300, 0, 14400],
            ['2026-04-01', 'IV-2', 'Maintenance Fee - April 2026', 4550, 0, 18950],
            ['2026-04-01', 'IV-2', 'Water - April 2026', 1100, 0, 20050],
            ['2026-04-01', 'OR-1', 'Payment - Cash', 0, 4550, 15500],
        ], $this->lines($statement));
        $this->assertSame([null, null, null, 'Reading 01/03/2026 to 31/03/2026', 'For IV-1'], $statement['rows']->pluck('detail')->all());
        $this->assertSame((int) Invoice::sum('amount_balance'), $statement['closing']);

        // An earlier To date shows the balance on that day; a later From date carries the rest forward.
        $this->assertSame(8100, $this->statement(to: '2026-03-31')['closing']);
        $this->assertSame([8100, 15500], [($later = $this->statement(from: '2026-04-01'))['opening'], $later['closing']]);
    }

    public function test_leaves_out_voided_tenant_and_other_places_invoices(): void
    {
        $this->invoice('IV-VOID', '2026-02-01', [['mgmt', 4550]], ['status' => 'void']);
        $this->pay('OR-VOID', 'IV-VOID', '2026-02-02', 4550);
        $this->invoice('IV-TENANT', '2026-02-01', [['water', 900]], ['context' => 'tenant', 'lease_id' => 'l1']);
        $this->invoice('IV-ROOM', '2026-02-01', [['mgmt', 700]], ['billable_type' => Room::class, 'billable_id' => 'r1']);
        $this->invoice('IV-OLD', '2026-02-01', [['mgmt', 100]], ['user_id' => 'old-owner']);

        $statement = $this->statement();
        $this->assertSame(['IV-OLD'], $statement['rows']->pluck('doc_no')->all());
        $this->assertSame(['Oscar Old'], $statement['other_owners']);
        $this->assertSame(['IV-ROOM'], $this->statement(place: Room::find('r1'))['rows']->pluck('doc_no')->all());
    }

    public function test_a_credit_invoice_is_moved_to_the_wallet_and_uneven_lines_use_the_invoice_total(): void
    {
        $this->invoice('IV-CR', '2026-05-01', [['water', -1100]], ['amount_paid' => -1100, 'amount_balance' => 0, 'status' => 'paid']);
        $this->invoice('IV-ODD', '2026-06-01', [['mgmt', 4000]], ['total_amount' => 4550]);

        $statement = $this->statement();
        $this->assertSame([[0, 1100, -1100], [1100, 0, 0], [4550, 0, 4550]],
            $statement['rows']->map(fn ($row) => [$row['debit'], $row['credit'], $row['balance']])->all());
        $this->assertSame((int) Invoice::sum('amount_balance'), $statement['closing']);
    }

    public function test_only_the_managing_account_can_open_the_statement_of_a_place_with_an_owner(): void
    {
        $service = app(PlaceStatementService::class);
        $agent = User::find('agent');
        $this->assertTrue($service->availableFor(Unit::find('u1'), $agent));
        $this->assertTrue($service->availableFor(Room::find('r1'), $agent));
        $this->assertTrue($service->availableFor(Property::find('p1'), $agent));
        $this->assertFalse($service->availableFor(Unit::find('u2'), $agent));
        $this->assertFalse($service->availableFor(Unit::find('u3'), $agent));
        $this->assertFalse($service->availableFor(Unit::find('u1'), null));
        $this->assertTrue($service->availableFor(Unit::find('u2'), null, true));
    }

    public function test_page_checks_permission_account_and_dates_and_shows_the_note(): void
    {
        $this->withoutMiddleware([\Illuminate\Auth\Middleware\EnsureEmailIsVerified::class]);
        DB::table('settings')->insert(['user_id' => 'agent', 'key' => 'statement_config', 'value' => json_encode(['note' => 'Pay <b>within</b> 14 days'])]);
        $this->invoice('IV-1', '2026-01-01', [['mgmt', 4550]]);
        $user = User::find('agent');
        $this->actingAs($user);
        $allowed = ['invoice.tab', 'unit.show room'];
        Gate::swap(new \Illuminate\Auth\Access\Gate(app(), fn () => $user));
        Gate::before(function ($user, $ability) use (&$allowed) { return in_array($ability, $allowed, true); });
        // The page itself, without the navigation and subscription checks around every page.
        $layouts = storage_path('framework/testing/place-statement-views');
        \Illuminate\Support\Facades\File::ensureDirectoryExists($layouts.'/layouts');
        file_put_contents($layouts.'/layouts/app.blade.php', '{{ $slot }}');
        view()->getFinder()->prependLocation($layouts);
        $this->beforeApplicationDestroyed(fn () => \Illuminate\Support\Facades\File::deleteDirectory($layouts));
        $url = fn (string $id, array $query = []) => route('admin.invoices.place-statement', ['type' => 'unit', 'id' => $id] + $query);

        $this->get($url('u2'))->assertForbidden();
        $this->get($url('u1', ['statement_from' => '2026-05-01', 'statement_to' => '2026-01-01']))->assertRedirect()->assertSessionHas('error');
        $this->get(route('admin.invoices.place-statement', ['type' => 'room', 'id' => 'r1']))->assertForbidden();
        $html = $this->get($url('u1'))->assertOk()->getContent();
        foreach (['IV-1', 'Maintenance Fee - January 2026', '45.50', 'Awana Management', 'Olivia Owner', '0123456789', '01/01/2026 to 23/12/2026',
            'Pay &lt;b&gt;within&lt;/b&gt; 14 days'] as $text) $this->assertStringContainsString($text, $html);
        $allowed = ['unit.show room'];
        $this->get($url('u1'))->assertForbidden();
    }

    public function test_statement_note_setting_needs_the_edit_permission(): void
    {
        $this->withoutMiddleware();
        $user = User::find('agent');
        $this->actingAs($user);
        $allowed = [];
        Gate::swap(new \Illuminate\Auth\Access\Gate(app(), fn () => $user));
        Gate::before(function ($user, $ability) use (&$allowed) { return in_array($ability, $allowed, true); });
        $save = fn (?string $note) => $this->patch(route('admin.settings.update'), ['statement_config' => ['note' => $note]]);

        $save('Pay within 14 days')->assertSessionHas('error');
        $this->assertDatabaseCount('settings', 0);
        $allowed = ['settings.edit recurring invoice'];
        $save('Pay within 14 days')->assertSessionHas('success');
        $this->assertSame('Pay within 14 days', $this->statement()['note']);
        $user->unsetRelation('settings');
        $save(null)->assertSessionHas('success');
        $this->assertSame('', $this->statement()['note']);
        $save(str_repeat('a', 1001))->assertSessionHasErrors('statement_config.note');
    }
}
