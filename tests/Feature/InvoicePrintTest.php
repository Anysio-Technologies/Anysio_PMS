<?php

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Owners;
use App\Models\Property;
use App\Models\Tenants;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountPermissionService;
use App\Services\InvoicePrintService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Print All Invoices: only the viewer's own invoices of the period, each with the format it was created with. */
class InvoicePrintTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $other;

    private Lease $lease;

    private Lease $otherLease;

    private DocumentTemplate $format;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->agent = $this->user('Agent', User::ROLE_AGENT_ADMIN);
        $this->other = $this->user('Other', User::ROLE_AGENT_ADMIN);
        $this->lease = $this->lease($this->agent, 'A');
        $this->otherLease = $this->lease($this->other, 'B');
        $this->format = $this->format('My format');
    }

    /** RefreshDatabase empties the database, so stop unless it is the throwaway test one. */
    protected function beforeRefreshingDatabase(): void
    {
        $connection = config('database.connections.'.config('database.default'));
        if ($connection['driver'] !== 'sqlite' || $connection['database'] !== ':memory:') {
            $this->fail('Run this test with the in-memory SQLite database from phpunit.xml.');
        }
    }

    private function user(string $name, string $role, ?array $permissions = null): User
    {
        return User::withoutEvents(fn () => User::forceCreate(['name' => $name, 'email' => Str::slug($name).'@example.test', 'password' => 'secret',
            'role' => $role, 'account_permissions' => $permissions ?? AccountPermissionService::names(), 'email_verified_at' => now()]));
    }

    private function lease(User $agent, string $suffix): Lease
    {
        $owner = $this->user("Owner {$suffix}", 'owner');
        $tenant = $this->user("Tenant {$suffix}", 'tenant');

        return Model::withoutEvents(function () use ($agent, $owner, $tenant) {
            Owners::forceCreate(['id' => (string) Str::ulid(), 'user_id' => $owner->id, 'agent_id' => $agent->id, 'ic_number' => $owner->name, 'phone' => '1', 'gender' => 'male']);
            $property = Property::forceCreate(['id' => (string) Str::ulid(), 'name' => 'Taman', 'address' => 'Jalan 1', 'city' => 'Kampar',
                'postcode' => '31900', 'state' => 'Perak', 'type' => 'Condo', 'owner_id' => $owner->id]);
            $unit = Unit::forceCreate(['id' => (string) Str::ulid(), 'property_id' => $property->id, 'owner_id' => $owner->id, 'unit_no' => '61-1-8']);
            $profile = Tenants::forceCreate(['id' => (string) Str::ulid(), 'user_id' => $tenant->id, 'phone' => '2', 'nationality' => 'MY', 'gender' => 'male', 'created_by' => $agent->id]);

            return Lease::forceCreate(['id' => (string) Str::ulid(), 'leasable_type' => Unit::class, 'leasable_id' => $unit->id, 'tenant_id' => $profile->id,
                'start_date' => '2026-01-01', 'end_date' => '2027-01-01', 'status' => 'New']);
        });
    }

    private function format(string $title): DocumentTemplate
    {
        return DocumentTemplate::withoutEvents(fn () => DocumentTemplate::create(['user_id' => $this->agent->id, 'category' => 'invoice', 'title' => $title,
            'version' => '1.0.0', 'details' => '', 'html_template' => "<p>{$title} {{invoice_no}}</p>", 'status' => 'active']));
    }

    private function invoice(string $number, string $date, array $with = []): Invoice
    {
        return Invoice::withoutEvents(fn () => Invoice::forceCreate($with + ['id' => (string) Str::ulid(), 'context' => 'tenant', 'lease_id' => $this->lease->id,
            'user_id' => $this->lease->tenant->user_id, 'invoice_no' => $number, 'type' => 'manual', 'period' => $date, 'due_date' => $date,
            'document_template_id' => $this->format->id, 'total_amount' => 12000, 'amount_paid' => 0, 'amount_balance' => 12000, 'status' => 'unpaid',
            'created_at' => $date, 'updated_at' => $date]));
    }

    private function list(string $from, string $to)
    {
        return $this->getJson(route('admin.invoices.print-list', ['print_from' => $from, 'print_to' => $to]));
    }

    public function test_the_list_has_the_invoices_of_the_period_that_can_be_printed(): void
    {
        $this->invoice('INV-BEFORE', '2026-10-31 23:59:59');
        $this->invoice('INV-LAST', '2026-11-30 23:59:59');
        $this->invoice('INV-FIRST', '2026-11-01 00:00:00');
        $this->invoice('INV-AFTER', '2026-12-01 00:00:00');
        $this->invoice('INV-VOID', '2026-11-05', ['status' => 'void']);
        $this->invoice('INV-NOFORMAT', '2026-11-05', ['document_template_id' => null]);
        $this->invoice('INV-OTHER', '2026-11-05', ['lease_id' => $this->otherLease->id]);

        $response = $this->actingAs($this->agent)->list('2026-11-01', '2026-11-30')->assertOk()
            ->assertJsonPath('total', 2)->assertJsonPath('without_format', 1)
            ->assertJsonPath('invoices.0.billed_to', 'Tenant A')->assertJsonPath('invoices.0.date', '01/11/2026')
            ->assertJsonPath('invoices.0.total_amount', '120.00');
        $this->assertSame(['INV-FIRST', 'INV-LAST'], array_column($response->json('invoices'), 'invoice_no'));
    }

    public function test_each_document_keeps_its_own_format_and_other_accounts_stay_out(): void
    {
        $second = $this->format('Second format');
        $first = $this->invoice('INV-1', '2026-11-01');
        $changed = $this->invoice('INV-2', '2026-11-02', ['document_template_id' => $second->id]);
        $void = $this->invoice('INV-3', '2026-11-03', ['status' => 'void']);
        $foreign = $this->invoice('INV-4', '2026-11-04', ['lease_id' => $this->otherLease->id]);

        $data = $this->actingAs($this->agent)->postJson(route('admin.invoices.print-documents'),
            ['ids' => [$first->id, $changed->id, $void->id, $foreign->id]])->assertOk()->json();

        $documents = collect($data['documents'])->keyBy('id');
        $this->assertEqualsCanonicalizing([$first->id, $changed->id], $documents->keys()->all());
        $this->assertStringContainsString('My format', $data['templates'][$documents[$first->id]['template']]);
        $this->assertStringContainsString('Second format', $data['templates'][$documents[$changed->id]['template']]);
        $single = $this->getJson(route('admin.invoices.document-data', $first))->json('variables');
        $this->assertSame($single, $documents[$first->id]['variables'], 'The download prints the same details as the preview.');
    }

    public function test_dates_and_batch_size_are_checked(): void
    {
        $this->actingAs($this->agent)->list('2026-11-30', '2026-11-01')->assertUnprocessable()->assertJsonValidationErrors('print_to');
        $this->list('', '')->assertUnprocessable()->assertJsonValidationErrors(['print_from', 'print_to']);
        $ids = array_map(fn () => (string) Str::ulid(), range(0, InvoicePrintService::BATCH_SIZE));
        $this->postJson(route('admin.invoices.print-documents'), ['ids' => $ids])->assertUnprocessable();
    }

    public function test_the_print_and_view_invoice_switches_are_needed(): void
    {
        foreach (['document template.print', 'invoice.view invoice', 'invoice.tab'] as $index => $missing) {
            $viewer = $this->user("Viewer {$index}", User::ROLE_AGENT_ADMIN, array_values(array_diff(AccountPermissionService::names(), [$missing])));
            $this->actingAs($viewer)->list('2026-11-01', '2026-11-30')->assertForbidden();
            $this->postJson(route('admin.invoices.print-documents'), ['ids' => ['x']])->assertForbidden();
        }
        $this->actingAs($viewer = $this->user('No print', User::ROLE_AGENT_ADMIN, array_values(array_diff(AccountPermissionService::names(), ['document template.print']))))
            ->get(route('admin.invoices.index'))->assertOk()->assertDontSee('print-invoices-title');
        $this->actingAs($this->agent)->get(route('admin.invoices.index'))->assertOk()->assertSee('print-invoices-title');
    }

    public function test_a_batch_adds_only_the_letterhead_lookup_for_each_invoice(): void
    {
        $ids = collect(range(1, 10))->map(fn ($n) => $this->invoice("INV-{$n}", '2026-11-01')->id);
        $this->actingAs($this->agent);
        $count = function (array $ids): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->postJson(route('admin.invoices.print-documents'), ['ids' => $ids])->assertOk()->assertJsonCount(count($ids), 'documents');

            return count(DB::getQueryLog());
        };
        $two = $count($ids->take(2)->all());
        $ten = $count($ids->all());
        // The letterhead rule looks up the managing account of each lease: at most 3 small queries.
        $this->assertLessThanOrEqual($two + 8 * 3, $ten);
    }
}
