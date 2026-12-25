<?php

namespace Tests\Feature;

use App\Models\{DocumentTemplate, Invoice, Lease, Property, Report, User};
use App\Services\Reports\{DefaultReports, ReportDefinition, Topics};
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Tests\TestCase;

class ReportsTest extends TestCase
{
    private const AGENT = '01kd000000000000000000000a';
    private const OTHER = '01kd000000000000000000000b';
    private const STAFF = '01kd000000000000000000000c';
    private const ALL = ['reports.tab', 'reports.create', 'reports.edit', 'reports.delete', 'reports.share', 'invoice.tab', 'leases.tab', 'property.tab', 'tenant.view IC', 'document template.print'];

    /** Permissions of the signed-in person. */
    private array $allowed = self::ALL;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach ([
            'users' => ['name', 'role', 'email', 'created_by', 'owner_id', 'account_permissions', 'email_verified_at'], 'tenants' => ['user_id', 'created_by', 'phone', 'ic_number'],
            'owners' => ['user_id', 'agent_id', 'phone', 'ic_number', 'company_id'],
            'properties' => ['name', 'road_no', 'owner_id', 'created_by', 'status'], 'units' => ['property_id', 'owner_id', 'unit_no', 'road_no', 'status', 'sqft'], 'rooms' => ['unit_id', 'room_no', 'status'],
            'leases' => ['tenant_id', 'leasable_type', 'leasable_id', 'parent_lease_id', 'status', 'start_date', 'end_date', 'is_current'],
            'lease_charges' => ['lease_id', 'fee_type_id', 'amount', 'is_active', 'charge_type', 'effective_from', 'effective_to', 'deleted_at'], 'fee_types' => ['user_id', 'name', 'category'],
            'invoices' => ['lease_id', 'user_id', 'context', 'type', 'billable_type', 'billable_id', 'invoice_no', 'period', 'due_date', 'status', 'deleted_at'],
            'transactions' => ['invoice_id', 'payment_method', 'receipt_no', 'payment_date', 'deleted_at'],
            'audit_logs' => ['user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'],
            'staff' => ['user_id', 'user_mgnt_id'], 'user_management' => ['user_id', 'deleted_at'], 'companies' => ['name'], 'company_user' => ['user_id', 'company_id'],
            'document_templates' => ['user_id', 'created_by', 'category', 'status', 'title', 'details', 'html_template', 'version', 'is_system_default', 'deleted_at'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($table, $columns) {
                $t->string('id')->primary();
                $t->timestamps();
                foreach ($columns as $column) $t->text($column)->nullable();
                $money = ['invoices' => ['total_amount', 'amount_paid', 'amount_balance'], 'transactions' => ['amount_paid', 'amount_applied']][$table] ?? [];
                foreach ($money as $column) $t->bigInteger($column)->default(0);
            });
        }
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('user_id'); $t->string('key'); $t->text('value'); $t->boolean('is_active'); $t->timestamps();
        });
        (require database_path('migrations/2026_12_25_000002_create_reports_table.php'))->up();
        Carbon::setTestNow('2026-12-20 12:00:00');

        DB::table('users')->insert([
            ['id' => self::AGENT, 'role' => 'agentAdmin', 'name' => 'Seri Management', 'email' => 'a@test.test', 'created_by' => null],
            ['id' => self::OTHER, 'role' => 'ownerAdmin', 'name' => 'Other Company', 'email' => 'b@test.test', 'created_by' => null],
            ['id' => self::STAFF, 'role' => 'staff', 'name' => 'Aina', 'email' => 's@test.test', 'created_by' => self::AGENT],
            ['id' => 'tina', 'role' => 'tenant', 'name' => 'Tina', 'email' => 't@test.test', 'created_by' => self::AGENT],
            ['id' => 'sam', 'role' => 'tenant', 'name' => 'Stranger', 'email' => 'x@test.test', 'created_by' => self::OTHER],
        ]);
        DB::table('users')->update(['email_verified_at' => now()]);
        DB::table('user_management')->insert(['id' => 'account', 'user_id' => self::AGENT]);
        DB::table('staff')->insert(['id' => 'staff', 'user_id' => self::STAFF, 'user_mgnt_id' => 'account']);
        foreach ([['mine', self::AGENT, 'tina', 'Awana'], ['theirs', self::OTHER, 'sam', 'Elsewhere']] as [$id, $manager, $person, $property]) {
            DB::table('tenants')->insert(['id' => "$id-tenant", 'user_id' => $person, 'created_by' => $manager, 'phone' => '012', 'ic_number' => "IC-$id"]);
            DB::table('properties')->insert(['id' => "$id-place", 'name' => $property, 'owner_id' => $manager, 'created_by' => $manager, 'status' => 'occupied']);
            DB::table('leases')->insert(['id' => "$id-lease", 'tenant_id' => "$id-tenant", 'leasable_type' => (new Property)->getMorphClass(), 'leasable_id' => "$id-place",
                'status' => 'new', 'is_current' => 1, 'start_date' => '2026-01-01', 'end_date' => '2027-01-31']);
        }
        $this->invoice('A1', 100000, 40000);
        $this->invoice('A2', 50050, 0, ['type' => 'water', 'due_date' => '2026-12-10', 'status' => 'overdue']);
        $this->invoice('A3', 99900, 0, ['status' => 'void']);
        $this->invoice('A4', 70000, 70000, ['period' => '2026-11-01', 'status' => 'paid']);
        $this->invoice('B1', 888800, 0, ['lease_id' => 'theirs-lease']);
        $this->signIn(self::AGENT);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function invoice(string $no, int $total, int $paid, array $extra = []): void
    {
        DB::table('invoices')->insert($extra + ['id' => $no, 'invoice_no' => "INV-$no", 'lease_id' => 'mine-lease', 'context' => 'tenant', 'type' => 'rent', 'period' => '2026-12-01',
            'due_date' => '2026-12-31', 'status' => 'partial', 'total_amount' => $total, 'amount_paid' => $paid, 'amount_balance' => $total - $paid]);
        if ($paid) DB::table('transactions')->insert(['id' => "T-$no", 'invoice_id' => $no, 'payment_method' => 'Bank Transfer', 'receipt_no' => "RCP-$no", 'payment_date' => '2026-12-05', 'amount_paid' => $paid, 'amount_applied' => $paid]);
    }

    private function signIn(string $id): void
    {
        $user = User::findOrFail($id);
        $this->actingAs($user);
        Gate::swap(new \Illuminate\Auth\Access\Gate(app(), fn () => $user));
        Gate::before(fn ($person, $ability) => in_array($ability, $this->allowed, true));
    }

    private function definition(array $extra = []): array
    {
        return array_replace(['columns' => ['number', 'tenant', 'amount', 'balance'], 'date' => null, 'filters' => [], 'group' => null, 'totals_only' => false, 'sort' => ['field' => 'number', 'dir' => 'asc'], 'charts' => []], $extra);
    }

    private function preview(array $extra = [], string $topic = 'invoices')
    {
        return $this->postJson(route('admin.reports.preview'), ['topic' => $topic, 'definition' => $this->definition($extra)]);
    }

    private function saved(array $extra = [], array $definition = []): Report
    {
        return Report::create($extra + ['user_id' => self::AGENT, 'created_by' => self::AGENT, 'name' => 'My report', 'topic' => 'invoices', 'definition' => $this->definition($definition), 'is_shared' => true]);
    }

    /** Cells of the rows of one kind. */
    private function cells($response, string $kind = 'row'): array
    {
        return collect($response->assertOk()->json('rows'))->where('kind', $kind)->pluck('cells')->all();
    }

    public function test_a_report_holds_only_the_companys_records_and_its_totals_match_the_invoices(): void
    {
        $response = $this->preview();
        $this->assertSame([['INV-A1', 'Tina', '1,000.00', '600.00'], ['INV-A2', 'Tina', '500.50', '500.50'], ['INV-A4', 'Tina', '700.00', '0.00']], $this->cells($response));
        $this->assertSame([['Total', '', '2,200.50', '1,100.50']], $this->cells($response, 'total'));

        // The voided invoice shows only when it is asked for.
        $this->assertSame([['INV-A3', 'Tina', '999.00', '999.00']], $this->cells($this->preview(['filters' => [['field' => 'status', 'op' => 'is', 'value' => 'Void']]])));

        $this->signIn(self::OTHER);
        $this->assertSame(['INV-B1'], array_column($this->cells($this->preview()), 0));
    }

    public function test_date_filters_grouping_and_charts(): void
    {
        $december = ['date' => ['field' => 'month', 'period' => 'this']];
        $response = $this->preview($december + ['group' => 'type', 'charts' => [['title' => '', 'kind' => 'donut', 'by' => 'type', 'split' => null, 'show' => ['amount']]]]);
        $this->assertSame(['INV-A1', 'INV-A2'], array_column($this->cells($response), 0));
        $this->assertSame(['1,000.00', '500.50'], array_column($this->cells($response, 'subtotal'), 2));
        $this->assertSame(['Rent', 'Water'], $response->json('charts.0.categories'));
        $this->assertEquals([1000, 500.5], $response->json('charts.0.series.0.data'));

        $this->assertSame(['INV-A4'], array_column($this->cells($this->preview(['date' => ['field' => 'month', 'period' => 'between', 'from' => '2026-11-01', 'to' => '2026-11-30']])), 0));
        $this->assertSame(['INV-A1'], array_column($this->cells($this->preview(['filters' => [['field' => 'balance', 'op' => 'gt', 'value' => '550']]])), 0));
        // The search text is a value, never a pattern or part of the query.
        $this->assertSame([], $this->cells($this->preview(['filters' => [['field' => 'number', 'op' => 'has', 'value' => "%' OR 1=1 --"]]])));
        $this->assertSame([], $this->cells($this->preview(['filters' => [['field' => 'number', 'op' => 'has', 'value' => 'INV_A1']]])));

        $payments = $this->preview(['columns' => ['receipt', 'method', 'amount'], 'sort' => ['field' => 'receipt', 'dir' => 'asc']], 'payments');
        $this->assertSame([['RCP-A1', 'Bank Transfer', '400.00'], ['RCP-A4', 'Bank Transfer', '700.00']], $this->cells($payments));
    }

    public function test_unknown_and_forbidden_details_get_the_same_answer(): void
    {
        $this->allowed = array_values(array_diff(self::ALL, ['tenant.view IC']));
        $answers = [];
        foreach ([
            ['columns' => ['ic']], ['columns' => ['password']], ['columns' => ['rp_i.id']], ['columns' => [['number']]], ['group' => 'ic'], ['group' => 'amount'],
            ['sort' => ['field' => 'users.password', 'dir' => 'asc']], ['filters' => [['field' => 'ic', 'op' => 'has', 'value' => '9']]],
            ['filters' => [['field' => 'number', 'op' => 'or 1=1', 'value' => '9']]], ['charts' => [['title' => '', 'kind' => 'pie', 'by' => 'ic', 'split' => null, 'show' => ['amount']]]],
        ] as $attempt) {
            $answers[] = $this->preview($attempt)->assertUnprocessable()->json('message');
        }
        $answers[] = $this->preview([], 'users')->assertUnprocessable()->json('message');
        $answers[] = $this->preview(['columns' => ['job']], 'maintenance')->assertUnprocessable()->json('message');
        $this->assertSame([ReportDefinition::NOT_AVAILABLE], array_values(array_unique($answers)));
    }

    public function test_real_table_and_column_names_never_reach_the_browser(): void
    {
        $report = $this->saved(['is_shared' => true], ['charts' => [['title' => '', 'kind' => 'column', 'by' => 'property', 'split' => null, 'show' => ['amount']]]]);
        $sent = $this->preview()->getContent().$this->getJson(route('admin.reports.data', $report))->assertOk()->getContent()
            .$this->getJson(route('admin.reports.choices', ['topic' => 'invoices']))->assertOk()->getContent()
            .json_encode(app(Topics::class)->forForm(User::find(self::AGENT)));
        foreach (['rp_', 'total_amount', 'amount_balance', 'amount_paid', 'ic_number', 'invoice_no', 'due_date', 'leasable', 'SELECT', 'CASE WHEN', 'mine-tenant', 'mine-lease'] as $name) {
            $this->assertStringNotContainsString($name, $sent);
        }
    }

    public function test_a_shared_report_shows_each_person_only_what_their_role_allows(): void
    {
        $shared = $this->saved([], ['columns' => ['number', 'ic', 'amount']]);
        $private = $this->saved(['is_shared' => false]);
        $this->assertSame('IC-mine', $this->cells($this->getJson(route('admin.reports.data', $shared)))[0][1]);

        $this->allowed = array_values(array_diff(self::ALL, ['tenant.view IC']));
        $this->signIn(self::STAFF);
        $response = $this->getJson(route('admin.reports.data', $shared))->assertOk();
        $this->assertSame(['number', 'amount'], array_column($response->json('columns'), 'code'));
        $this->assertSame(1, $response->json('hidden_columns'));
        $this->assertStringNotContainsString('IC-mine', $response->getContent());
        $this->getJson(route('admin.reports.data', $private))->assertNotFound();

        // Staff change only the reports they made themselves.
        $body = ['name' => 'Changed', 'is_shared' => true, 'definition' => $this->definition()];
        $this->putJson(route('admin.reports.update', $shared), $body)->assertForbidden();
        $this->delete(route('admin.reports.destroy', $shared))->assertSessionHas('error', 'You have no permission.');
        $this->assertSame('My report', $shared->fresh()->name);
        $url = $this->postJson(route('admin.reports.store'), $body + ['topic' => 'invoices'])->assertOk()->json('url');
        $this->putJson($url, ['name' => 'Mine'] + $body)->assertOk();
        $this->assertDatabaseHas('reports', ['name' => 'Mine', 'user_id' => self::AGENT, 'created_by' => self::STAFF]);
    }

    public function test_a_filter_the_viewer_may_not_see_stops_the_report_instead_of_changing_its_figures(): void
    {
        $report = $this->saved([], ['filters' => [['field' => 'ic', 'op' => 'has', 'value' => 'mine']]]);
        $this->allowed = array_values(array_diff(self::ALL, ['tenant.view IC']));
        $this->getJson(route('admin.reports.data', $report))->assertUnprocessable()->assertJsonPath('message', ReportDefinition::NOT_AVAILABLE);
    }

    public function test_another_company_cannot_open_change_or_delete_a_report(): void
    {
        $report = $this->saved();
        $this->signIn(self::OTHER);
        $this->getJson(route('admin.reports.data', $report))->assertNotFound();
        $this->getJson(route('admin.reports.document', $report))->assertNotFound();
        $this->putJson(route('admin.reports.update', $report), ['name' => 'Taken', 'is_shared' => true, 'definition' => $this->definition()])->assertNotFound();
        $this->deleteJson(route('admin.reports.destroy', $report))->assertNotFound();
        // Naming another company does nothing for anyone but the super admin.
        $this->postJson(route('admin.reports.store'), ['management_user_id' => self::AGENT, 'name' => 'Planted', 'topic' => 'invoices', 'is_shared' => true, 'definition' => $this->definition()])->assertOk();
        $this->assertDatabaseHas('reports', ['name' => 'Planted', 'user_id' => self::OTHER]);
        $this->assertSame('My report', $report->fresh()->name);
    }

    public function test_every_action_needs_its_permission(): void
    {
        $report = $this->saved();
        $body = ['name' => 'New', 'topic' => 'invoices', 'is_shared' => true, 'definition' => $this->definition()];

        $this->allowed = array_values(array_diff(self::ALL, ['reports.share']));
        $this->postJson(route('admin.reports.store'), $body)->assertOk();
        $this->assertDatabaseHas('reports', ['name' => 'New', 'is_shared' => false]);

        $this->allowed = ['reports.tab', 'invoice.tab'];
        $this->getJson(route('admin.reports.data', $report))->assertOk();
        $this->postJson(route('admin.reports.store'), $body)->assertForbidden();
        $this->putJson(route('admin.reports.update', $report), $body)->assertForbidden();
        $this->getJson(route('admin.reports.document', $report))->assertForbidden();
        $this->preview()->assertForbidden();
        $this->delete(route('admin.reports.destroy', $report))->assertSessionHas('error', 'You have no permission.');

        // No access to invoices: the report about them is not there at all.
        $this->allowed = array_values(array_diff(self::ALL, ['invoice.tab']));
        $this->getJson(route('admin.reports.data', $report))->assertNotFound();
        $this->allowed = array_values(array_diff(self::ALL, ['reports.tab']));
        $this->getJson(route('admin.reports.data', $report))->assertForbidden();
    }

    public function test_the_date_and_order_on_the_page_are_not_saved(): void
    {
        $report = $this->saved([], ['date' => ['field' => 'month', 'period' => 'this']]);
        $response = $this->getJson(route('admin.reports.data', [$report, 'period' => '', 'sort' => 'amount', 'dir' => 'desc']));
        $this->assertSame(['INV-A1', 'INV-A4', 'INV-A2'], array_column($this->cells($response), 0));
        $this->assertSame('this', $report->fresh()->definition['date']['period']);
        $this->assertCount(2, $this->cells($this->getJson(route('admin.reports.data', $report))));
    }

    public function test_default_reports_are_given_once_and_use_only_approved_details(): void
    {
        $this->allowed = [...self::ALL, 'super-admin'];
        $defaults = app(DefaultReports::class);
        $defaults->giveTo(self::AGENT);
        Report::where('default_key', 'vacant_units')->sole()->delete();
        $defaults->giveTo(self::AGENT);
        $this->assertSame([5, 6], [Report::where('user_id', self::AGENT)->count(), Report::withTrashed()->where('user_id', self::AGENT)->count()]);

        foreach (DefaultReports::all() as [$name, , $topic, $definition]) {
            $topic = app(Topics::class)->find($topic);
            $read = ReportDefinition::fromInput($topic, User::find(self::AGENT), $definition);
            $this->assertSame([$definition['columns'], $definition['group'], count($definition['charts'])], [$read->columns, $read->group, count($read->charts)], $name);
        }
    }

    public function test_leases_and_units_reports_use_the_leases_own_terms(): void
    {
        DB::table('fee_types')->insert(['id' => 'rent', 'name' => 'Rental', 'category' => 'rent']);
        foreach ([['old', 90000, null, '2026-06-30'], ['now', 120000, '2026-07-01', null]] as [$id, $amount, $from, $to]) {
            DB::table('lease_charges')->insert(['id' => $id, 'lease_id' => 'mine-lease', 'fee_type_id' => 'rent', 'amount' => $amount, 'is_active' => 1, 'charge_type' => 'recurring', 'effective_from' => $from, 'effective_to' => $to]);
        }
        $leases = $this->preview(['columns' => ['tenant', 'property', 'end', 'left', 'rent'], 'sort' => null], 'leases');
        $this->assertSame([['Tina', 'Awana', '31/01/2027', '42', '1,200.00']], $this->cells($leases));
        $units = $this->preview(['columns' => ['unit', 'status', 'tenant', 'rent'], 'sort' => null], 'units');
        $this->assertSame([['Awana', 'Occupied', 'Tina', '1,200.00']], $this->cells($units));
    }

    public function test_printing_uses_the_companys_template_and_stops_at_the_row_limit(): void
    {
        $report = $this->saved();
        DB::table('document_templates')->insert([
            ['id' => 'mine', 'user_id' => self::AGENT, 'category' => DocumentTemplate::CATEGORY_REPORT, 'status' => 'active', 'title' => 'Our report', 'html_template' => '<p>Ours</p>'],
            ['id' => 'theirs', 'user_id' => self::OTHER, 'category' => DocumentTemplate::CATEGORY_REPORT, 'status' => 'active', 'title' => 'Their report', 'html_template' => '<p>Theirs</p>'],
        ]);
        $document = $this->getJson(route('admin.reports.document', $report))->assertOk();
        $this->assertSame(['Our report'], array_column($document->json('templates'), 'label'));
        $this->assertSame(['<p>Ours</p>', false, 'My report'], [$document->json('html'), $document->json('landscape'), $document->json('variables.report_name')]);
        $this->getJson(route('admin.reports.document', [$report, 'template' => 'theirs']))->assertNotFound();

        config(['reports.print_rows' => 2]);
        $this->assertStringContainsString('2', $this->getJson(route('admin.reports.document', $report))->assertUnprocessable()->json('message'));
    }
}
