<?php

namespace Tests\Feature;

use App\Models\{Invoice, Lease, Property, Room, Unit, User};
use App\Services\InvoiceStatementService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Tests\TestCase;

class InvoiceStatementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach ([
            'users' => ['name', 'role', 'email', 'phone', 'created_by', 'owner_id', 'email_verified_at'],
            'owners' => ['user_id', 'agent_id', 'phone', 'company_name', 'address', 'postcode', 'city', 'state'],
            'properties' => ['owner_id', 'created_by', 'name', 'status'],
            'units' => ['owner_id', 'property_id', 'unit_no', 'status', 'created_by', 'address', 'postcode', 'city', 'state'],
            'rooms' => ['unit_id', 'room_no', 'status', 'created_by'],
            'invoices' => ['lease_id', 'user_id', 'context', 'type', 'billable_type', 'billable_id', 'invoice_no', 'period', 'status'],
            'invoice_items' => ['invoice_id', 'fee_type_id', 'description'],
            'fee_types' => ['name'],
            'transactions' => ['invoice_id', 'payment_method', 'receipt_no', 'payment_date'],
            'wallets' => ['user_id'],
            'companies' => ['user_id', 'name', 'address', 'phone', 'email', 'logo', 'ssm_old_number', 'ssm_new_number'],
            'company_user' => ['company_id', 'user_id'],
            'audit_logs' => ['user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'],
            'tenants' => ['user_id', 'created_by', 'phone', 'address'],
            'leases' => ['tenant_id', 'leasable_type', 'leasable_id'],
            'document_templates' => ['user_id', 'category', 'status', 'title', 'html_template'],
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
            ['old-owner', 'owner', 'Oscar Old'], ['tenant', 'tenant', 'Tina Tenant'], ['foreign', 'owner', 'Frank']] as [$id, $role, $name]) {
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
        DB::table('tenants')->insert(['id' => 't1', 'user_id' => 'tenant', 'created_by' => 'agent', 'phone' => '0111', 'address' => '9 Jalan Tenant']);
        DB::table('leases')->insert(['id' => 'l1', 'tenant_id' => 't1', 'leasable_type' => Unit::class, 'leasable_id' => 'u1']);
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

    private function service(): InvoiceStatementService
    {
        return app(InvoiceStatementService::class);
    }

    private function statement(?string $from = '2026-01-01', string $to = '2026-12-23', $place = null, ?int $page = null): array
    {
        return $this->service()->build($this->service()->scope('agent', 'agent', false, null, $place ?? Unit::find('u1')),
            $from ? Carbon::parse($from) : null, Carbon::parse($to), $page);
    }

    private function lines(array $statement): array
    {
        return $statement['rows']->map(fn ($row) => [$row['date']->toDateString(), $row['doc_no'], $row['description'], $row['debit'], $row['credit'], $row['balance']])->all();
    }

    /** Signs in with only these permissions. */
    private function actAs(string $id, array &$allowed): void
    {
        $user = User::find($id);
        $this->actingAs($user);
        Gate::swap(new \Illuminate\Auth\Access\Gate(app(), fn () => $user));
        Gate::before(function ($user, $ability) use (&$allowed) { return in_array($ability, $allowed, true); });
        // Short fixture IDs use explicit binding instead of the model's ULID validation.
        \Illuminate\Support\Facades\Route::bind('lease', fn ($id) => Lease::whereKey($id)->firstOrFail());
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
        $this->assertSame([0, 15500], [($all = $this->statement(from: null))['opening'], $all['closing']]);
    }

    public function test_totals_match_the_lines_for_credits_mixed_items_and_items_that_do_not_add_up(): void
    {
        $this->invoice('IV-CR', '2026-05-01', [['water', -1100]], ['amount_paid' => -1100, 'amount_balance' => 0, 'status' => 'paid']);
        $this->invoice('IV-ODD', '2026-06-01', [['mgmt', 4000]], ['total_amount' => 4550]);
        $this->invoice('IV-MIX', '2026-07-01', [['mgmt', 4550], ['water', -550]]);

        $statement = $this->statement();
        $this->assertSame([[0, 1100, -1100], [1100, 0, 0], [4550, 0, 4550], [4550, 0, 9100], [0, 550, 8550]],
            $statement['rows']->map(fn ($row) => [$row['debit'], $row['credit'], $row['balance']])->all());
        $this->assertSame([$statement['rows']->sum('debit'), $statement['rows']->sum('credit')], [$statement['debits'], $statement['credits']]);
        $this->assertSame((int) Invoice::sum('amount_balance'), $statement['closing']);
    }

    public function test_leaves_out_voided_deleted_and_subscription_invoices_and_other_places(): void
    {
        $this->invoice('IV-VOID', '2026-02-01', [['mgmt', 4550]], ['status' => 'void']);
        $this->pay('OR-VOID', 'IV-VOID', '2026-02-02', 4550);
        $this->invoice('IV-DEL', '2026-02-01', [['mgmt', 4550]], ['deleted_at' => '2026-02-03']);
        $this->invoice('IV-SUB', '2026-02-01', [['mgmt', 4550]], ['context' => 'subscription']);
        $this->invoice('IV-ROOM', '2026-02-01', [['mgmt', 700]], ['billable_type' => Room::class, 'billable_id' => 'r1']);
        $this->invoice('IV-1', '2026-02-01', [['mgmt', 100]]);
        $this->pay('OR-DEL', 'IV-1', '2026-02-02', 0);
        DB::table('transactions')->where('id', 'OR-DEL')->update(['amount_applied' => 100, 'deleted_at' => '2026-02-03']);

        $this->assertSame(['IV-1'], $this->statement()['rows']->pluck('doc_no')->all());
        $this->assertSame(['IV-ROOM'], $this->statement(place: Room::find('r1'))['rows']->pluck('doc_no')->all());
    }

    public function test_pages_carry_the_balance_forward(): void
    {
        for ($i = 1; $i <= 60; $i++) $this->invoice(sprintf('IV-%02d', $i), '2026-03-01', [['mgmt', 100]]);

        $second = $this->statement(page: 2);
        $this->assertSame([5000, 6000, 6000, 10], [$second['opening'], $second['closing'], $second['debits'], $second['rows']->count()]);
        $this->assertSame(['IV-51', 5100], [$second['rows'][0]['doc_no'], $second['rows'][0]['balance']]);
        $this->assertSame(60, $second['page']->total());
    }

    public function test_window_filters_by_unit_and_payer_and_never_shows_another_account(): void
    {
        $this->invoice('IV-OWNER', '2026-02-01', [['mgmt', 4550, '<script>bad()</script>']]);
        $this->invoice('IV-TENANT', '2026-02-01', [['water', 900]], ['context' => 'tenant', 'lease_id' => 'l1', 'user_id' => 'tenant']);
        $this->invoice('IV-ROOM', '2026-02-01', [['mgmt', 700]], ['billable_type' => Room::class, 'billable_id' => 'r1']);
        $this->invoice('IV-FOREIGN', '2026-02-01', [['mgmt', 700]], ['billable_id' => 'u2', 'user_id' => 'foreign']);
        $allowed = ['invoice.tab'];
        $this->actAs('agent', $allowed);
        $get = fn (array $query = []) => $this->getJson(route('admin.invoices.statement', $query));

        $first = $get(['statement_places' => 1])->assertOk();
        $this->assertSame(['unit:u1', 'room:r1'], array_column($first->json('places'), 'value'));
        $this->assertSame(['2026-01-01', '2026-12-23'], [$first->json('from'), $first->json('to')]);
        $this->assertStringContainsString('Unit / Billed To', $first->json('html'));
        $this->assertStringContainsString('&lt;script&gt;bad()', $first->json('html'));
        $this->assertStringNotContainsString('IV-FOREIGN', $first->json('html'));

        $unit = $get(['statement_place' => 'unit:u1'])->assertOk()->assertJsonMissingPath('places')->json('html');
        foreach (['IV-OWNER', 'IV-TENANT', 'Olivia Owner', 'RM 54.50', 'Balance B/F'] as $text) $this->assertStringContainsString($text, $unit);
        $this->assertStringNotContainsString('IV-ROOM', $unit);
        $this->assertStringNotContainsString('Tina Tenant', $unit);
        $this->assertStringContainsString('Tina Tenant', $get(['statement_place' => 'unit:u1', 'statement_payer' => 'tenant'])->assertOk()->json('html'));
        $owner = $get(['statement_place' => 'unit:u1', 'statement_payer' => 'owner'])->assertOk()->json('html');
        $this->assertStringNotContainsString('Tina Tenant', $owner);
        $this->assertStringNotContainsString('IV-TENANT', $owner);

        $get(['statement_place' => 'unit:u2'])->assertNotFound();
        $get(['statement_place' => 'lease:l1'])->assertUnprocessable();
        $get(['statement_from' => '2026-05-01', 'statement_to' => '2026-01-01'])->assertUnprocessable()->assertJsonValidationErrors('statement_to');
        $this->assertSame('', $get(['statement_from' => ''])->assertOk()->json('from'));
        $allowed = ['leases.show'];
        $get()->assertForbidden();
        $lease = $this->getJson(route('admin.leases.invoice-statement', 'l1'))->assertOk()->json('html');
        $this->assertStringContainsString('IV-TENANT', $lease);
        $this->assertStringNotContainsString('IV-OWNER', $lease);
        $this->actAs('other-agent', $allowed);
        $this->getJson(route('admin.leases.invoice-statement', 'l1'))->assertForbidden();
    }

    public function test_printing_offers_own_active_templates_and_the_built_in_layout_when_there_are_none(): void
    {
        $this->invoice('IV-1', '2026-02-01', [['mgmt', 4550]]);
        foreach ([['mine', 'agent', 'statement', 'active'], ['off', 'agent', 'statement', 'inactive'], ['inv', 'agent', 'invoice', 'active'], ['theirs', 'other-agent', 'statement', 'active']] as [$id, $user, $category, $status]) {
            DB::table('document_templates')->insert(['id' => $id, 'user_id' => $user, 'category' => $category, 'status' => $status, 'title' => $id, 'html_template' => '<p>'.$id.'</p>']);
        }
        DB::table('units')->where('id', 'u1')->update(['address' => '7 Jalan Unit', 'postcode' => '31400', 'city' => 'Ipoh', 'state' => 'Perak']);
        $allowed = ['invoice.tab'];
        $this->actAs('agent', $allowed);
        $get = fn (array $query = []) => $this->getJson(route('admin.invoices.statement.document', $query + ['statement_place' => 'unit:u1']));

        $get()->assertForbidden();
        $allowed[] = 'document template.print';
        $document = $get()->assertOk()->json();
        $this->assertSame(['mine'], array_column($document['templates'], 'value'));
        $this->assertSame(['mine', '<p>mine</p>'], [$document['template'], $document['html']]);
        $this->assertSame(['D-1-4', 'Olivia Owner', '0123456789', 'D-1-4, 7 Jalan Unit, 31400 Ipoh, Perak', '01/01/2026', '23/12/2026', '45.50', 'Awana Management'], array_map(
            fn ($name) => $document['variables'][$name], ['property_unit_details', 'account_name', 'account_phone', 'account_address', 'statement_from', 'statement_to', 'balance_due', 'user_company_name']));
        $this->assertSame(['45.50', '0.00', '45.50'], array_values($document['items']['total']));
        $this->assertSame(['Olivia Owner', 'owner@test.test', ''], array_map(fn ($name) => $document['variables'][$name], ['owner_name', 'owner_email', 'tenant_name']));
        foreach (['theirs', 'off', 'inv', 'standard'] as $id) $get(['template' => $id])->assertNotFound();
        $get(['statement_place' => ''])->assertUnprocessable();

        DB::table('document_templates')->where('id', 'mine')->update(['status' => 'inactive']);
        $document = $get()->assertOk()->json();
        $this->assertSame([['value' => 'standard', 'label' => 'Standard Statement']], $document['templates']);
        $this->assertStringContainsString('id="dynamic-statement-tbody"', $document['html']);
    }
}
