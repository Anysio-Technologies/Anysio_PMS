<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\RefCodePackage;
use App\Models\User;
use App\Models\UserManagement;
use App\Services\AccountDefaultsService;
use App\Services\Hub\HubAccountSync;
use App\Services\Hub\HubInvitationService;
use App\Services\LoginSessionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** PMS with AUTH_DRIVER=hub: sign-in, webhooks, invitations and blocked edits. */
class HubIntegrationTest extends TestCase
{
    private const SECRET = 'test-webhook-secret-with-enough-length';

    /** Turns hub mode on before the routes load, so each test boots PMS with AUTH_DRIVER=hub. */
    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
        $app->afterBootstrapping(LoadConfiguration::class, function ($app) {
            $app['config']->set([
                'hub.driver' => 'hub',
                'hub.url' => 'https://hub.test',
                'hub.client_id' => 'client-1',
                'hub.client_secret' => 'secret-1',
                'hub.webhook_secret' => self::SECRET,
            ]);
        });
        $app->make(Kernel::class)->bootstrap();

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->createTables();

        $this->app->instance(AccountDefaultsService::class, new class extends AccountDefaultsService {
            public function __construct() {}

            public function initialize(User $user): void {}
        });
        $this->app->instance(LoginSessionService::class, new class extends LoginSessionService {
            public function complete(Request $request, bool $passwordAuthenticated = false): \Illuminate\Http\RedirectResponse
            {
                $request->session()->regenerate();

                return redirect('/dashboard');
            }
        });
    }

    public function test_login_sends_people_to_the_hub_with_pkce(): void
    {
        $response = $this->get('/login');

        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://hub.test/oauth/authorize?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('client-1', $query['client_id']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame(session('hub.oauth.state'), $query['state']);
    }

    public function test_new_hub_customer_gets_a_pms_management_account_on_first_sign_in(): void
    {
        $this->fakeHub($this->me('01NEWAGENT', 'agent@mail.test', subscription: true));

        $this->signIn()->assertRedirect('/dashboard');

        $user = User::findOrFail('01NEWAGENT');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['agentAdmin', '01NEWAGENT'], [$user->role, $user->hub_user_id]);
        $management = UserManagement::where('user_id', $user->id)->sole();
        $this->assertSame(['01SUB', '01PLAN', 'active', 3], [$management->id, $management->package_id, $management->subscription_status, $management->extra_lease]);
        $this->assertSame(40, RefCodePackage::findOrFail('01PLAN')->base_lease);
        $this->assertSame('Lee Realty', Company::findOrFail('01ORG')->name);
    }

    public function test_imported_user_signs_in_to_their_existing_account(): void
    {
        $user = $this->user('01TENANT', 'tenant@mail.test', 'tenant');
        $this->fakeHub($this->me('01TENANT', 'tenant@mail.test', name: 'Renamed Tenant'));

        $this->signIn()->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $this->assertSame(['Renamed Tenant', '01TENANT'], [$user->fresh()->name, $user->fresh()->hub_user_id]);
    }

    public function test_hub_account_without_pms_access_sees_a_message_not_a_login_loop(): void
    {
        $this->fakeHub($this->me('01STRANGER', 'stranger@mail.test'));

        $this->signIn()->assertForbidden()->assertSee('does not have access to Anysio PMS');
        $this->assertGuest();
    }

    public function test_inactive_pms_user_cannot_sign_in(): void
    {
        $this->user('01TENANT', 'tenant@mail.test', 'tenant', 'inactive');
        $this->fakeHub($this->me('01TENANT', 'tenant@mail.test'));

        $this->signIn()->assertForbidden();
        $this->assertGuest();
    }

    public function test_callback_with_a_wrong_state_is_refused(): void
    {
        $this->get('/login');
        $this->get('/auth/hub/callback?code=abc&state=wrong')->assertForbidden()->assertSee('sign-in expired');
        $this->assertGuest();
    }

    public function test_signed_webhook_updates_the_local_copy_once(): void
    {
        $user = $this->user('01TENANT', 'tenant@mail.test', 'tenant', hubId: '01TENANT');
        $body = json_encode(['id' => 'evt-1', 'event' => 'user.updated', 'data' => [
            'id' => '01TENANT', 'name' => 'New Name', 'email' => 'new@mail.test', 'email_verified_at' => now()->toIso8601String(), 'status' => 'inactive',
        ]]);

        $this->postWebhook($body, 'v1=deadbeef')->assertUnauthorized();
        $this->postWebhook($body)->assertOk()->assertJsonPath('message', 'OK');
        $this->postWebhook($body)->assertOk()->assertJsonPath('message', 'Already processed.');

        $user->refresh();
        $this->assertSame(['New Name', 'new@mail.test', 'inactive'], [$user->name, $user->email, $user->status]);
    }

    public function test_old_webhooks_are_refused(): void
    {
        $body = json_encode(['id' => 'evt-2', 'event' => 'user.updated', 'data' => []]);
        $this->postWebhook($body, timestamp: time() - 3600)->assertUnauthorized();
    }

    public function test_subscription_webhook_keeps_usage_count(): void
    {
        $user = $this->user('01AGENT', 'agent@mail.test', 'agentAdmin', hubId: '01AGENT');
        UserManagement::create(['user_id' => $user->id, 'role' => 'agentAdmin', 'subscription_status' => 'active', 'usage_count' => 7]);

        app(HubAccountSync::class)->syncSubscription($this->subscription('01AGENT', status: 'pending'));

        $management = UserManagement::where('user_id', $user->id)->sole();
        $this->assertSame(['pending', 7, '01PLAN'], [$management->subscription_status, $management->usage_count, $management->package_id]);
    }

    public function test_invitation_links_the_person_to_their_hub_account(): void
    {
        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'client-token', 'expires_in' => 3600]),
            'hub.test/api/v1/accounts/invite' => Http::response(['user' => ['id' => '01HUBID', 'email' => 'owner@mail.test'], 'created' => true], 201),
        ]);
        $owner = $this->user('01OWNER', 'owner@mail.test', 'owner');

        app(HubInvitationService::class)->invite($owner);

        $this->assertSame('01HUBID', $owner->fresh()->hub_user_id);
        Http::assertSent(fn ($request) => $request->url() === 'https://hub.test/api/v1/accounts/invite' && $request['email'] === 'owner@mail.test');
    }

    public function test_placeholder_emails_cannot_be_invited(): void
    {
        $tenant = $this->user('01TENANT', 'tenant_1@anysio.local', 'tenant');

        $this->expectException(ValidationException::class);
        app(HubInvitationService::class)->invite($tenant);
    }

    public function test_hub_owned_edits_are_blocked(): void
    {
        $admin = $this->user('01ADMIN', 'admin@mail.test', 'admin');

        $this->actingAs($admin)->from('/admin/packages')->post('/admin/packages', ['name' => 'X'])
            ->assertRedirect('/admin/packages')->assertSessionHas('error', 'This is now managed in your Anysio account.');
        $this->assertSame(0, RefCodePackage::count());
    }

    public function test_logout_also_ends_the_hub_session(): void
    {
        $this->actingAs($this->user('01TENANT', 'tenant@mail.test', 'tenant'))->post('/logout')
            ->assertRedirect('https://hub.test/sso/logout?'.http_build_query(['return_to' => route('welcome')]));
        $this->assertGuest();
    }

    private function signIn(): \Illuminate\Testing\TestResponse
    {
        $this->get('/login');

        return $this->get('/auth/hub/callback?code=abc&state='.session('hub.oauth.state'));
    }

    private function fakeHub(array $me): void
    {
        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'person-token', 'expires_in' => 3600]),
            'hub.test/api/v1/me' => Http::response($me),
        ]);
    }

    private function me(string $id, string $email, string $name = 'Person', bool $subscription = false): array
    {
        return [
            'user' => ['id' => $id, 'name' => $name, 'email' => $email, 'email_verified_at' => now()->toIso8601String(), 'status' => 'active'],
            'subscription' => $subscription ? $this->subscription($id) : null,
            'organisation' => $subscription ? ['id' => '01ORG', 'name' => 'Lee Realty', 'ssm_old_number' => null, 'ssm_new_number' => '2020', 'address' => 'KL', 'phone' => null, 'email' => null, 'members' => [['user_id' => $id, 'role' => 'owner']]] : null,
        ];
    }

    private function subscription(string $userId, string $status = 'active'): array
    {
        return [
            'id' => '01SUB', 'product' => 'pms', 'user_id' => $userId, 'account_role' => 'agentAdmin', 'status' => $status,
            'start_date' => '2026-12-01', 'end_date' => '2027-01-01', 'discount_rate' => 0, 'extra_quantity' => 3,
            'plan' => ['id' => '01PLAN', 'ref_code' => 'AG1', 'name' => 'Agent', 'price_mode' => 'monthly', 'price' => 9900, 'commission_rate' => 0,
                'limits' => ['base_lease' => 40, 'max_lease_limit' => 10, 'extra_lease_price' => 500], 'status' => 'active'],
        ];
    }

    private function postWebhook(string $body, ?string $signature = null, ?int $timestamp = null): \Illuminate\Testing\TestResponse
    {
        $timestamp ??= time();
        $signature ??= 'v1='.hash_hmac('sha256', $timestamp.'.'.$body, self::SECRET);

        return $this->call('POST', '/hub/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_ANYSIO_SIGNATURE' => 't='.$timestamp.','.$signature,
        ], $body);
    }

    private function user(string $id, string $email, string $role, string $status = 'active', ?string $hubId = null): User
    {
        return User::withoutEvents(function () use ($id, $email, $role, $status, $hubId) {
            $user = new User;
            $user->forceFill(['id' => $id, 'hub_user_id' => $hubId, 'name' => 'Person', 'email' => $email, 'password' => Hash::make('x'),
                'role' => $role, 'status' => $status, 'email_verified_at' => now()])->save();

            return $user;
        });
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->ulid('hub_user_id')->nullable()->unique(); $t->string('name'); $t->string('email')->unique();
            $t->string('password'); $t->string('role')->default('tenant'); $t->string('status')->default('active');
            $t->json('account_permissions')->nullable(); $t->timestamp('passkey_prompted_at')->nullable();
            $t->timestamp('email_verified_at')->nullable(); $t->rememberToken(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('ref_code_packages', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->string('ref_code')->unique(); $t->string('name'); $t->string('price_mode');
            foreach (['price', 'commission_rate', 'base_lease', 'max_lease_limit', 'extra_lease_price'] as $c) { $t->integer($c)->default(0); }
            $t->string('status'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('user_management', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->ulid('user_id'); $t->ulid('package_id')->nullable(); $t->string('subscription_status');
            $t->date('start_date')->nullable(); $t->date('end_date')->nullable();
            foreach (['extra_lease', 'tot_price', 'discount_rate', 'usage_count'] as $c) { $t->integer($c)->nullable(); }
            $t->string('role'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('companies', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->string('name'); foreach (['logo_path', 'ssm_old_number', 'ssm_new_number', 'ssm_cert_path', 'address', 'phone', 'email'] as $c) { $t->string($c)->nullable(); } $t->timestamps();
        });
        Schema::create('company_user', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->ulid('company_id'); $t->ulid('user_id'); $t->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->ulid('user_id')->nullable(); $t->string('event'); $t->string('auditable_type');
            $t->string('auditable_id')->nullable(); $t->longText('old_values')->nullable(); $t->longText('new_values')->nullable();
            $t->string('ip_address', 45)->nullable(); $t->text('user_agent')->nullable(); $t->timestamps();
        });
    }
}
