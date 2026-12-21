<?php

namespace Tests\Feature;

use App\Models\{Lease, Unit, User};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Blade, DB, Gate, Route, Schema};
use Tests\TestCase;

/** Lease lists load the agreement on demand, so the endpoint must guard it like the lease page does. */
class LeaseAgreementContentTest extends TestCase
{
    private const LEASE = '01kd0000000000000000000000'; // Route binding only accepts a ULID.

    private array $abilities = ['leases.view agreement', 'leases.upload stamping'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach ([
            'users' => ['name', 'role', 'email', 'created_by', 'owner_id'],
            'tenants' => ['user_id', 'created_by'],
            'owners' => ['user_id', 'agent_id'],
            'properties' => ['owner_id', 'created_by', 'name', 'type'],
            'units' => ['owner_id', 'created_by', 'property_id', 'unit_no', 'type'],
            'rooms' => ['owner_id', 'unit_id', 'room_no'],
            'leases' => ['tenant_id', 'leasable_type', 'leasable_id', 'status', 'document_id', 'refund_document_id', 'stamping_status', 'stamping_cert_path'],
            'lease_charges' => ['lease_id', 'fee_type_id', 'description', 'charge_type', 'frequency', 'amount', 'sort_order'],
            'fee_types' => ['user_id', 'name', 'category'],
            'document_templates' => ['user_id', 'title', 'category', 'status', 'html_template'],
            'refunds' => ['lease_id', 'status'],
            'companies' => ['name', 'address', 'phone', 'email', 'logo_path'],
            'company_user' => ['user_id', 'company_id'],
            'bank_users' => ['user_id', 'bank_id', 'is_default'],
            'banks' => ['name', 'code'],
            'settings' => ['user_id', 'key', 'value', 'is_active'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($table, $columns) {
                $t->string('id')->primary();
                foreach ($columns as $column) $t->text($column)->nullable();
                if ($table === 'leases') {
                    foreach (['start_date', 'end_date', 'checked_out_at', 'agreement_ended_at'] as $column) $t->date($column)->nullable();
                    $t->boolean('is_current')->default(true);
                    $t->boolean('is_pending_renewal')->default(false);
                }
                $t->timestamps();
                $t->softDeletes();
            });
        }
        DB::table('users')->insert([
            ['id' => 'manager', 'role' => 'ownerAdmin', 'name' => 'Manager'],
            ['id' => 'stranger', 'role' => 'ownerAdmin', 'name' => 'Stranger'],
        ]);
        DB::table('tenants')->insert(['id' => 'tenant', 'created_by' => 'manager']);
        DB::table('properties')->insert(['id' => 'property', 'owner_id' => 'manager', 'name' => 'Property']);
        DB::table('units')->insert(['id' => 'unit', 'property_id' => 'property', 'owner_id' => 'manager', 'unit_no' => 'A-1']);
        DB::table('document_templates')->insert(['id' => 'template', 'user_id' => 'manager', 'title' => 'Agreement', 'html_template' => '<p>PRIVATE AGREEMENT TEXT</p>']);
        DB::table('leases')->insert(['id' => self::LEASE, 'tenant_id' => 'tenant', 'leasable_type' => Unit::class, 'leasable_id' => 'unit',
            'status' => 'New', 'document_id' => 'template', 'start_date' => '2026-11-01', 'end_date' => '2027-10-31']);

        Gate::swap(new \Illuminate\Auth\Access\Gate(app(), fn () => auth()->user()));
        Gate::before(fn ($user, $ability) => in_array($ability, $this->abilities, true));
        $this->withoutMiddleware(\Illuminate\Auth\Middleware\EnsureEmailIsVerified::class); // Fixture users have no verification column.
    }

    public function test_only_a_permitted_user_of_the_same_account_can_load_an_agreement(): void
    {
        $url = route('admin.leases.agreement-content', self::LEASE);
        $this->getJson($url)->assertUnauthorized();

        $this->actingAs(User::findOrFail('stranger'));
        $this->assertStringNotContainsString('PRIVATE AGREEMENT TEXT', $this->getJson($url)->assertForbidden()->getContent());

        $this->actingAs(User::findOrFail('manager'));
        $response = $this->getJson($url)->assertOk()
            ->assertJson(['title' => 'Agreement', 'content' => '<p>PRIVATE AGREEMENT TEXT</p>', 'rental_breakdown' => true])
            ->assertJsonStructure(['replacements', 'rental_basis' => ['cents', 'frequency', 'error']]);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->abilities = [];
        $this->getJson($url)->assertForbidden()->assertJson(['message' => 'You have no permission.']);
    }

    public function test_lease_list_does_not_print_agreements_and_shares_one_stamping_window(): void
    {
        $this->actingAs(User::findOrFail('manager'));
        $route = Route::getRoutes()->getByName('admin.leases.index'); // Table headers link to the current page.
        $route->bind(request());
        request()->setRouteResolver(fn () => $route);
        DB::table('leases')->insert(['id' => '01kd0000000000000000000001'] + (array) DB::table('leases')->first());

        view()->share('errors', new \Illuminate\Support\ViewErrorBag);
        $html = Blade::render(
            '<x-table.lease-table :leases="$leases" :showLeaseable="false" :showOwner="false" :showTenant="false" />',
            ['leases' => Lease::all()],
        );

        $this->assertStringNotContainsString('PRIVATE AGREEMENT TEXT', $html);
        $this->assertStringContainsString(route('admin.leases.agreement-content', self::LEASE), $html);
        $this->assertSame(2, substr_count($html, "\$dispatch('open-stamping-upload', JSON.parse("));
        $this->assertSame(1, substr_count($html, 'LHDN Stamping'));
    }

    public function test_roles_have_no_page_routes_without_a_controller_action(): void
    {
        foreach (['index', 'create', 'show', 'edit', 'update'] as $action) {
            $this->assertFalse(Route::has("admin.roles.{$action}"));
        }
        $this->assertTrue(Route::has('admin.roles.store'));
        $this->assertTrue(Route::has('admin.roles.destroy'));
    }
}
