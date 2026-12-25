<?php

namespace Tests\Feature\Auth;

use App\Models\DocumentTemplate;
use App\Models\FeeType;
use App\Models\RefCodePackage;
use App\Models\Report;
use App\Models\User;
use App\Services\AccountDefaultsService;
use App\Services\AccountPermissionService;
use App\Services\Reports\DefaultReports;
use Database\Seeders\FeeTypeSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationDefaultsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_01_03_144036_create_document_templates_table.php',
            '2026_04_12_074232_add_new_column_to_users_table.php',
            '2026_06_21_233437_create_audit_logs_table.php',
            '2026_01_03_042335_create_ref_code_packages_table.php',
            '0002_01_07_042334_create_user_management_table.php',
            '2026_02_23_134219_add_soft_deletes_to_user_management_table.php',
            '2026_01_03_144458_create_fee_type_table.php',
            '2026_11_07_000001_add_account_permissions_to_users_table.php',
            '2026_12_25_000002_create_reports_table.php',
        ] as $migration) {
            (require database_path('migrations/'.$migration))->up();
        }

        Notification::fake();
        User::factory()->create(['role' => 'admin']);
        RefCodePackage::create([
            'ref_code' => 'STARTER', 'name' => 'Starter', 'price' => 0,
            'price_mode' => 'monthly', 'commission_rate' => 0, 'status' => 'active',
        ]);
    }

    public function test_demo_role_prefill_accepts_only_owner_and_agent(): void
    {
        foreach (['owner' => 'owner', 'agent' => 'agent', 'tenant' => '', 'admin' => '', '' => ''] as $role => $expected) {
            $response = $this->get('/register?'.http_build_query(['role' => $role]))
                ->assertOk()->assertViewHas('demoRole', $expected);

            $document = new \DOMDocument();
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);
            $selected = $xpath->query('//input[@name="role" and @checked]');
            $this->assertSame($expected === '' ? 0 : 1, $selected->length);
            if ($expected !== '') {
                $this->assertSame($expected, $selected->item(0)->getAttribute('value'));
                $state = $xpath->query('//div[@x-data and .//input[@name="role"]]')->item(0)->getAttribute('x-data');
                $this->assertStringContainsString("role: '".$expected."'", $state);
            }
            if ($expected === 'owner') {
                $this->assertSame(1, $xpath->query('//input[@name="has_agent" and @value="no" and @checked]')->length);
            }
        }

        $this->get('/register?'.http_build_query(['role' => ['owner']]))
            ->assertOk()->assertViewHas('demoRole', '');
    }

    public function test_validation_old_input_takes_priority_over_demo_role(): void
    {
        $response = $this->withSession(['_old_input' => ['role' => 'owner', 'has_agent' => 'yes']])
            ->get('/register?role=agent')->assertOk();

        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query('//input[@name="role" and @value="owner" and @checked]')->length);
        $this->assertSame(0, $xpath->query('//input[@name="role" and @value="agent" and @checked]')->length);
        $this->assertSame(1, $xpath->query('//input[@name="has_agent" and @value="yes" and @checked]')->length);
    }

    public function test_demo_reference_code_is_prefilled_and_old_input_is_preserved(): void
    {
        foreach (['owner', 'agent'] as $role) {
            $response = $this->get('/register?role='.$role.'&ref_code=FORDE-MXQ4')
                ->assertOk()->assertViewHas('referenceCode', 'FORDE-MXQ4');
            $document = new \DOMDocument();
            @$document->loadHTML($response->getContent());
            $xpath = new \DOMXPath($document);
            $this->assertSame('FORDE-MXQ4', $xpath->query('//input[@name="ref_code"]')->item(0)->getAttribute('value'));
        }

        $response = $this->withSession(['_old_input' => ['role' => 'agent', 'ref_code' => 'STARTER']])
            ->get('/register?role=agent&ref_code=FORDE-MXQ4')->assertOk();
        $document = new \DOMDocument();
        @$document->loadHTML($response->getContent());
        $xpath = new \DOMXPath($document);
        $this->assertSame('STARTER', $xpath->query('//input[@name="ref_code"]')->item(0)->getAttribute('value'));
    }

    public function test_demo_reference_prefill_ignores_malformed_or_oversized_values(): void
    {
        foreach ([['code'], str_repeat('x', 101)] as $code) {
            $this->get('/register?'.http_build_query(['role' => 'agent', 'ref_code' => $code]))
                ->assertOk()->assertViewHas('referenceCode', '');
        }
    }

    public function test_registration_attempts_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/register', [])->assertUnprocessable();
        }

        $this->postJson('/register', [])->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_an_ic_number_cannot_take_over_a_tenant_and_an_invite_link_sends_a_password_email(): void
    {
        (require database_path('migrations/2026_12_15_000001_add_invite_link_to_users_table.php'))->up();
        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('user_id'); $t->string('ic_number'); $t->timestamps();
        });
        $tenant = User::factory()->create(['email' => 'tenant_1@anysio.local', 'role' => 'tenant', 'status' => 'active']);
        $password = $tenant->password;
        DB::table('tenants')->insert(['id' => '01T', 'user_id' => $tenant->id, 'ic_number' => '900101011234']);

        $this->post('/register', [
            'name' => 'Attacker', 'email' => 'attacker@mail.test', 'password' => 'password', 'password_confirmation' => 'password',
            'role' => 'tenant', 'tenant_ic' => '900101011234', 'terms' => '1',
        ])->assertSessionHasErrors('role');
        $this->assertGuest();
        $this->assertSame(['tenant_1@anysio.local', $password], [$tenant->fresh()->email, $tenant->fresh()->password]);

        $path = parse_url(app(\App\Services\AccountInviteLinkService::class)->create($tenant), PHP_URL_PATH);
        $this->post($path, ['email' => 'tenant@mail.test'])->assertRedirect($path)->assertSessionHas('invite_sent');

        $this->assertSame(['tenant@mail.test', $password], [$tenant->fresh()->email, $tenant->fresh()->password]);
        Notification::assertSentTo($tenant->fresh(), ResetPassword::class);
    }

    public static function adminRoles(): array
    {
        return [
            'agent' => ['agent', null, 'agentAdmin'],
            'self-managing owner' => ['owner', 'no', 'ownerAdmin'],
        ];
    }

    #[DataProvider('adminRoles')]
    public function test_registration_creates_private_templates_and_makes_standard_fees_available(
        string $role, ?string $hasAgent, string $expectedRole
    ): void {
        $response = $this->post('/register', $this->registrationData($role, $hasAgent));

        $response->assertSessionHasNoErrors()->assertRedirect(route('login'));
        $this->assertAuthenticated();
        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertSame($expectedRole, $user->role);
        $this->assertSame(AccountPermissionService::names(), $user->account_permissions);
        foreach (AccountPermissionService::names() as $permission) {
            // The System tab holds platform controls: only the super admin may open it.
            $this->assertSame($permission !== 'settings.system tab', Gate::forUser($user)->allows($permission), $permission);
        }
        $this->assertFalse(Gate::forUser($user)->allows('super-admin'));
        $templates = DocumentTemplate::where('user_id', $user->id)->get()->keyBy('category');
        $this->assertCount(5, $templates);
        foreach (['invoice', 'receipt', 'refund', 'statement', 'report'] as $category) {
            $this->assertSame('active', $templates[$category]->status);
            $this->assertSame($user->id, $templates[$category]->created_by);
            $this->assertFalse((bool) $templates[$category]->is_system_default);
            $this->assertSame(File::get(resource_path("document-templates/defaults/{$category}.html")), $templates[$category]->html_template);
        }
        $this->assertDatabaseMissing('document_templates', ['user_id' => $user->id, 'category' => 'agreement']);
        $this->assertSame(array_keys(DefaultReports::all()), Report::where('user_id', $user->id)->where('is_shared', true)->orderBy('id')->pluck('default_key')->all());
        $this->assertDatabaseHas('user_management', ['user_id' => $user->id, 'subscription_status' => 'active']);
        $this->assertSame(10, FeeType::where('is_system', true)->where('is_active', true)->count());
    }

    public function test_repeated_setup_preserves_edits_and_does_not_duplicate_shared_fees(): void
    {
        $user = User::factory()->create(['role' => 'agentAdmin']);
        $service = app(AccountDefaultsService::class);
        $service->initialize($user);
        $template = DocumentTemplate::where('user_id', $user->id)->where('category', 'invoice')->firstOrFail();
        $template->update(['html_template' => '<p>My invoice</p>', 'status' => 'inactive']);
        FeeType::where('name', 'Monthly Rental')->update(['is_active' => false]);

        $service->initialize($user);
        $this->seed(FeeTypeSeeder::class);
        $otherUser = User::factory()->create(['role' => 'ownerAdmin']);
        $service->initialize($otherUser);

        $this->assertSame(5, DocumentTemplate::where('user_id', $user->id)->count());
        $this->assertSame(5, DocumentTemplate::where('user_id', $otherUser->id)->count());
        $this->assertSame('<p>My invoice</p>', $template->fresh()->html_template);
        $this->assertSame('inactive', $template->fresh()->status);
        $this->assertSame(10, FeeType::count());
        $this->assertDatabaseHas('fee_types', ['name' => 'Monthly Rental', 'is_active' => false]);
        $this->assertNotSame($template->id, DocumentTemplate::where('user_id', $otherUser->id)->where('category', 'invoice')->value('id'));
    }

    public function test_existing_accounts_get_an_editable_standard_statement_once(): void
    {
        $agent = User::factory()->create(['role' => 'agentAdmin']);
        $owner = User::factory()->create(['role' => 'ownerAdmin']);
        $tenant = User::factory()->create(['role' => 'tenant']);
        $migration = require database_path('migrations/2026_12_24_000001_add_standard_statement_templates.php');
        $migration->up();
        $statement = DocumentTemplate::where('user_id', $agent->id)->where('category', 'statement')->sole();
        $statement->update(['html_template' => '<p>Mine</p>', 'status' => 'inactive']);
        $migration->up();

        $this->assertSame(['<p>Mine</p>', 'inactive', 'Standard Statement'], [$statement->fresh()->html_template, $statement->fresh()->status, $statement->title]);
        $this->assertSame([1, 1, 0], array_map(fn ($user) => DocumentTemplate::where('user_id', $user->id)->count(), [$agent, $owner, $tenant]));
        $this->assertStringContainsString('dynamic-statement-tbody', DocumentTemplate::where('user_id', $owner->id)->value('html_template'));
    }

    public function test_existing_accounts_get_the_default_reports_and_an_editable_standard_report_once(): void
    {
        $agent = User::factory()->create(['role' => 'agentAdmin']);
        $tenant = User::factory()->create(['role' => 'tenant']);
        $migration = require database_path('migrations/2026_12_25_000003_give_accounts_default_reports.php');
        $migration->up();
        $template = DocumentTemplate::where('user_id', $agent->id)->where('category', 'report')->sole();
        $template->update(['html_template' => '<p>Mine</p>']);
        Report::where('user_id', $agent->id)->where('default_key', 'vacant_units')->sole()->delete();
        $migration->up();

        $this->assertSame(['Standard Report', '<p>Mine</p>'], [$template->title, $template->fresh()->html_template]);
        $this->assertSame([5, 0], array_map(fn ($user) => Report::where('user_id', $user->id)->count(), [$agent, $tenant]));
        $this->assertSame(1, DocumentTemplate::count());
    }

    public function test_registration_preserves_existing_account_permission_restrictions(): void
    {
        $user = User::factory()->create([
            'email' => 'new@example.com', 'role' => 'agentAdmin', 'status' => 'inactive',
        ]);
        $user->forceFill(['account_permissions' => ['dashboard.tab']])->save();

        $response = $this->post('/register', $this->registrationData('agent'));

        $response->assertSessionHasNoErrors()->assertRedirect(route('login'));
        $this->assertSame(['dashboard.tab'], $user->fresh()->account_permissions);
        $this->assertFalse(Gate::forUser($user->fresh())->allows('invoice.record payment'));
    }

    public function test_invalid_registration_creates_no_defaults(): void
    {
        $response = $this->post('/register', array_merge($this->registrationData('agent'), ['ref_code' => 'INVALID']));

        $response->assertSessionHasErrors('ref_code');
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertSame(0, DocumentTemplate::count());
        $this->assertSame(0, FeeType::count());
    }

    public function test_setup_failure_rolls_back_account_subscription_and_templates(): void
    {
        $this->withoutExceptionHandling();
        File::shouldReceive('get')->once()->andThrow(new \RuntimeException('Template unavailable'));

        try {
            $this->post('/register', $this->registrationData('agent'));
            $this->fail('Registration should fail when a required template cannot be loaded.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Template unavailable', $exception->getMessage());
        }

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertSame(0, DB::table('user_management')->count());
        $this->assertSame(0, DocumentTemplate::count());
        $this->assertGuest();
        Notification::assertNothingSent();
    }

    private function registrationData(string $role, ?string $hasAgent = null): array
    {
        return array_filter([
            'name' => 'New Manager', 'email' => 'new@example.com',
            'password' => 'password', 'password_confirmation' => 'password',
            'role' => $role, 'has_agent' => $hasAgent, 'ref_code' => 'STARTER', 'terms' => '1',
        ], fn ($value) => $value !== null);
    }
}
