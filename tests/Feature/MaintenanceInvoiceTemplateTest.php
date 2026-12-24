<?php

namespace Tests\Feature;

use App\Models\DocumentTemplate;
use App\Models\FeeType;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Maintenance;
use App\Models\Owners;
use App\Models\Property;
use App\Models\Tenants;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountPermissionService;
use App\Services\InvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Maintenance invoices print with their own template, quantity, remark and preparer. */
class MaintenanceInvoiceTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private User $other;

    private Lease $lease;

    private FeeType $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->agent = $this->user('Anitha', User::ROLE_AGENT_ADMIN);
        $this->other = $this->user('Other', User::ROLE_AGENT_ADMIN);
        $owner = $this->user('Owner', 'owner');
        $tenant = $this->user('Tenant', 'tenant');
        $this->lease = \Illuminate\Database\Eloquent\Model::withoutEvents(function () use ($owner, $tenant) {
            Owners::forceCreate(['id' => (string) Str::ulid(), 'user_id' => $owner->id, 'agent_id' => $this->agent->id, 'ic_number' => '1', 'phone' => '1', 'gender' => 'male']);
            $property = Property::forceCreate(['id' => (string) Str::ulid(), 'name' => 'Taman Kampar', 'address' => 'Jalan Kampar Barat 6', 'city' => 'Kampar',
                'postcode' => '31900', 'state' => 'Perak', 'type' => 'Condo', 'owner_id' => $owner->id, 'road_no' => '6']);
            $unit = Unit::forceCreate(['id' => (string) Str::ulid(), 'property_id' => $property->id, 'owner_id' => $owner->id, 'unit_no' => '61-1-8', 'road_no' => '6']);
            $profile = Tenants::forceCreate(['id' => (string) Str::ulid(), 'user_id' => $tenant->id, 'phone' => '2', 'nationality' => 'MY', 'gender' => 'male', 'created_by' => $this->agent->id]);

            return Lease::forceCreate(['id' => (string) Str::ulid(), 'leasable_type' => Unit::class, 'leasable_id' => $unit->id, 'tenant_id' => $profile->id,
                'start_date' => today()->subMonth(), 'end_date' => today()->addYear(), 'status' => 'New']);
        });
        $this->item = FeeType::forceCreate(['id' => (string) Str::ulid(), 'user_id' => $this->agent->id, 'name' => 'Main door handle', 'category' => 'item',
            'original_price' => 0, 'sell_price' => 0, 'is_system' => false, 'is_active' => true]);
    }

    /** RefreshDatabase empties the database, so stop unless it is the throwaway test one. */
    protected function beforeRefreshingDatabase(): void
    {
        $connection = config('database.connections.'.config('database.default'));
        if ($connection['driver'] !== 'sqlite' || $connection['database'] !== ':memory:') {
            $this->fail('Run this test with the in-memory SQLite database from phpunit.xml.');
        }
    }

    private function user(string $name, string $role): User
    {
        return User::withoutEvents(fn () => User::forceCreate(['name' => $name, 'email' => Str::slug($name).'@example.test', 'password' => 'secret',
            'role' => $role, 'account_permissions' => AccountPermissionService::names(), 'email_verified_at' => now()]));
    }

    private function template(?User $owner, string $category): DocumentTemplate
    {
        return DocumentTemplate::withoutEvents(fn () => DocumentTemplate::create(['user_id' => $owner?->id, 'category' => $category, 'title' => $category,
            'version' => '1.0.0', 'details' => '', 'html_template' => "<p>{$category}</p>", 'status' => 'active']));
    }

    private function job(int $qty, int $cents, string $payer = 'tenant'): Maintenance
    {
        return Maintenance::withoutEvents(fn () => Maintenance::forceCreate(['id' => (string) Str::ulid(), 'maintenance_number' => 'MNT-'.random_int(1000, 9999),
            'source_type' => 'manual', 'management_user_id' => $this->agent->id, 'leasable_type' => Unit::class, 'leasable_id' => $this->lease->leasable_id,
            'customer_type' => 'managed', 'fee_type_id' => $this->item->id, 'qty' => $qty, 'title' => 'Main door handle', 'desc' => 'Broken', 'status' => 'completed',
            'paid_by' => $payer, 'cost' => $cents, 'charge_cents' => $cents, 'charged_lease_id' => $payer === 'tenant' ? $this->lease->id : null,
            'created_by' => $this->agent->id, 'version' => 1]));
    }

    private function invoice(array $jobs, array $extra = []): Invoice
    {
        $this->actingAs($this->agent)->post(route('admin.maintenance.work-orders.invoice'), $extra + [
            'request_key' => (string) Str::uuid(), 'maintenance_ids' => array_map(fn ($job) => $job->id, $jobs),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        return $jobs[0]->fresh()->invoice;
    }

    public function test_the_account_template_is_chosen_and_never_another_accounts(): void
    {
        $this->template($this->other, 'maintenance_invoice');
        $this->template($this->other, 'invoice');
        $this->assertNull(DocumentTemplate::forMaintenanceInvoice($this->agent->id));

        $system = $this->template(null, 'invoice');
        $this->assertSame($system->id, DocumentTemplate::forMaintenanceInvoice($this->agent->id)->id);
        $own = $this->template($this->agent, 'invoice');
        $this->assertSame($own->id, DocumentTemplate::forMaintenanceInvoice($this->agent->id)->id, 'Without its own maintenance template, the normal invoice is used.');
        $maintenance = $this->template($this->agent, 'maintenance_invoice');
        $this->assertSame($maintenance->id, DocumentTemplate::forMaintenanceInvoice($this->agent->id)->id);
        $this->assertSame($own->id, DocumentTemplate::activeFor($this->agent->id, 'invoice')->id, 'Other invoices keep the normal template.');
    }

    public function test_a_tenant_invoice_prints_place_quantity_remark_and_preparer(): void
    {
        $this->template($this->agent, 'invoice');
        $template = $this->template($this->agent, 'maintenance_invoice');
        $invoice = $this->invoice([$this->job(2, 16000), $this->job(3, 10000)], ['invoice_remarks' => 'DEPOSIT REFUND']);

        $this->assertSame([$template->id, 'maintenance', 26000], [$invoice->document_template_id, $invoice->type, (int) $invoice->total_amount]);
        $data = $this->getJson(route('admin.invoices.document-data', $invoice))->assertOk()->json();
        $this->assertSame(['6', '61-1-8', 'Anitha', 'DEPOSIT REFUND', now()->format('d/m/Y')],
            array_map(fn ($name) => $data['variables'][$name], ['road_number', 'unit_number', 'prepared_by', 'remarks', 'invoice_date']));
        // RM 100 does not divide by 3, so it is billed as one and the lines still add up.
        $lines = collect($data['items'])->map(fn ($item) => [$item['job'], $item['qty'], $item['unit_price'], $item['amount']])->sortBy(0)->values()->all();
        $this->assertSame([['Main door handle', 2, '80.00', '160.00'], ['Main door handle x 3', 1, '100.00', '100.00']], $lines);

        // The invoice keeps what was billed when the job or the staff name changes later.
        Maintenance::query()->update(['qty' => 9]);
        $this->agent->forceFill(['name' => 'Someone Else'])->saveQuietly();
        $items = app(InvoiceService::class)->documentItems($invoice->fresh())->pluck('qty')->sort()->values()->all();
        $this->assertSame([1, 2], $items);
        $this->assertSame('Anitha', $invoice->fresh()->prepared_by);
    }

    public function test_an_owner_invoice_uses_the_same_template_and_the_job_number_without_a_remark(): void
    {
        $template = $this->template($this->agent, 'maintenance_invoice');
        $job = $this->job(1, 8000, 'owner');
        $invoice = $this->invoice([$job]);

        $this->assertSame([$template->id, 'Anitha'], [$invoice->document_template_id, $invoice->prepared_by]);
        $this->assertStringContainsString($job->maintenance_number, $invoice->remarks);
        $variables = app(InvoiceService::class)->getInvoiceVariables($invoice);
        $this->assertSame(['6', '61-1-8'], [$variables['road_number'], $variables['unit_number']]);
    }

    public function test_a_long_remark_is_refused(): void
    {
        $job = $this->job(1, 8000);
        $this->actingAs($this->agent)->post(route('admin.maintenance.work-orders.invoice'), ['request_key' => (string) Str::uuid(),
            'maintenance_ids' => [$job->id], 'invoice_remarks' => str_repeat('a', 256)])->assertSessionHasErrors('invoice_remarks');
        $this->assertNull($job->fresh()->invoice);
    }

    public function test_an_existing_invoice_can_change_format_without_changing_its_data(): void
    {
        $normal = $this->template($this->agent, 'invoice');
        $system = $this->template(null, 'invoice');
        $foreign = $this->template($this->other, 'invoice');
        $invoice = $this->invoice([$this->job(2, 5000)]);
        $this->assertSame($normal->id, $invoice->document_template_id);
        $maintenance = $this->template($this->agent, 'maintenance_invoice');

        $url = route('admin.invoices.document-data', $invoice);
        $format = $this->getJson($url)->assertOk()->json('format');
        $this->assertSame($normal->id, $format['options'][0]['value'], 'The format in use comes first.');
        $this->assertEqualsCanonicalizing([$normal->id, $system->id, $maintenance->id], array_column($format['options'], 'value'));

        // Looking at another format saves nothing.
        $preview = $this->getJson($url.'?format='.$maintenance->id)->assertOk()->json();
        $this->assertSame('<p>maintenance_invoice</p>', $preview['content']);
        $this->assertSame('61-1-8', $preview['variables']['unit_number']);
        $this->assertSame([$normal->id, $maintenance->id], [$preview['format']['saved'], $preview['format']['selected']]);
        $this->assertSame($normal->id, $invoice->fresh()->document_template_id);

        $before = \Illuminate\Support\Arr::except($invoice->fresh()->getAttributes(), ['document_template_id', 'updated_at']);
        $items = $invoice->items()->get()->toArray();
        $this->patchJson(route('admin.invoices.format', $invoice), ['format' => $maintenance->id])->assertOk();
        $this->assertSame($maintenance->id, $invoice->fresh()->document_template_id);
        $this->assertSame($before, \Illuminate\Support\Arr::except($invoice->fresh()->getAttributes(), ['document_template_id', 'updated_at']));
        $this->assertSame($items, $invoice->items()->get()->toArray());

        $this->patchJson(route('admin.invoices.format', $invoice), ['format' => $foreign->id])->assertStatus(422);
        $this->getJson($url.'?format='.$foreign->id)->assertStatus(422);
        $this->assertSame($maintenance->id, $invoice->fresh()->document_template_id);
    }

    public function test_formats_offer_the_newest_version_and_maintenance_only_for_maintenance(): void
    {
        $first = $this->template($this->agent, 'invoice');
        $invoice = $this->invoice([$this->job(1, 5000)]);
        $second = DocumentTemplate::withoutEvents(fn () => DocumentTemplate::create(['parent_id' => $first->id, 'user_id' => $this->agent->id, 'category' => 'invoice',
            'title' => 'invoice', 'version' => '1.1.0', 'details' => '', 'html_template' => '<p>2</p>', 'status' => 'inactive']));
        $third = DocumentTemplate::withoutEvents(fn () => DocumentTemplate::create(['parent_id' => $first->id, 'user_id' => $this->agent->id, 'category' => 'invoice',
            'title' => 'invoice', 'version' => '1.2.0', 'details' => '', 'html_template' => '<p>3</p>', 'status' => 'active']));
        $maintenance = $this->template($this->agent, 'maintenance_invoice');
        $formats = app(\App\Services\InvoiceFormatService::class);

        $values = array_column($formats->options($invoice->fresh()), 'value');
        $this->assertEqualsCanonicalizing([$first->id, $third->id, $maintenance->id], $values);
        $this->assertNotContains($second->id, $values);

        $rent = Invoice::withoutEvents(fn () => Invoice::forceCreate(['id' => (string) Str::ulid(), 'invoice_no' => 'INV-RENT', 'type' => 'rent', 'context' => 'lease',
            'lease_id' => $this->lease->id, 'document_template_id' => $first->id, 'total_amount' => 1000, 'amount_paid' => 0, 'amount_balance' => 1000, 'status' => 'unpaid', 'period' => today(), 'due_date' => today()]));
        $this->assertEqualsCanonicalizing([$first->id, $third->id], array_column($formats->options($rent), 'value'));
        $package = new Invoice(['type' => 'subscription', 'context' => 'subscription', 'document_template_id' => $first->id]);
        $this->assertSame([], $formats->options($package));
    }

    public function test_changing_the_format_needs_permission_and_the_accounts_own_invoice(): void
    {
        $normal = $this->template($this->agent, 'invoice');
        $invoice = $this->invoice([$this->job(1, 5000)]);
        $maintenance = $this->template($this->agent, 'maintenance_invoice');
        $change = route('admin.invoices.format', $invoice);

        $this->actingAs($this->other)->patchJson($change, ['format' => $maintenance->id])->assertForbidden();

        User::withoutEvents(fn () => $this->agent->forceFill(['account_permissions' => array_values(array_diff(AccountPermissionService::names(), ['document template.set active document']))])->save());
        app()->forgetInstance(\App\Services\AccountPermissionService::class);
        $this->actingAs($this->agent->fresh())->patchJson($change, ['format' => $maintenance->id])->assertForbidden()->assertJson(['message' => 'You have no permission.']);
        $url = route('admin.invoices.document-data', $invoice);
        $this->getJson($url.'?format='.$maintenance->id)->assertOk()->assertJson(['format' => null, 'content' => '<p>invoice</p>']);
        $this->assertSame($normal->id, $invoice->fresh()->document_template_id);
    }
}
