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
use Illuminate\Support\Facades\Storage;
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

    public function test_sign_in_remembers_the_products_the_person_can_open(): void
    {
        $me = $this->me('01NEWAGENT', 'agent@mail.test', subscription: true);
        $this->fakeHub($me + ['products' => [['key' => 'pms', 'name' => 'Anysio PMS', 'url' => 'https://pms.test/auth/hub/redirect', 'current' => true]]]);
        $this->signIn();
        $this->assertCount(1, session('hub.products.list'));

        auth()->logout();
        Http::swap(new \Illuminate\Http\Client\Factory);
        $this->fakeHub($me + ['products' => [['key' => 'pms', 'name' => 'Anysio PMS', 'url' => 'https://pms.test/auth/hub/redirect', 'current' => true], ['key' => 'social', 'name' => 'Anysio Social', 'url' => 'https://smm.test/auth/hub/redirect']]]);
        $this->signIn();
        $this->assertSame('Anysio Social', session('hub.products.list')[1]['name']);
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
        Http::assertSent(fn ($request) => $request->url() === 'https://hub.test/api/v1/accounts/invite' && $request['email'] === 'owner@mail.test' && $request->hasHeader('User-Agent', 'AnysioPMS/1.0'));
    }

    public function test_ticked_invites_for_new_people_skip_placeholders_and_survive_a_hub_failure(): void
    {
        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'client-token', 'expires_in' => 3600]),
            'hub.test/api/v1/accounts/invite' => fn ($request) => $request['email'] === 'down@mail.test'
                ? Http::response(['message' => 'Server error'], 500)
                : Http::response(['user' => ['id' => 'HUB-'.$request['email']], 'created' => true], 201),
        ]);
        $real = $this->user('01REAL', 'real@mail.test', 'tenant');
        $placeholder = $this->user('01PLACE', 'tenant_1@anysio.local', 'tenant');
        $down = $this->user('01DOWN', 'down@mail.test', 'owner');

        $result = app(HubInvitationService::class)->inviteAdded([$real, $placeholder, $down]);

        $this->assertSame(['sent' => 1, 'skipped' => 1, 'failed' => 1], $result);
        $this->assertSame('HUB-real@mail.test', $real->fresh()->hub_user_id);
        $this->assertNull($placeholder->fresh()->hub_user_id);
        $this->assertNotNull($down->fresh(), 'A failed invite never removes the person.');
        Http::assertNotSent(fn ($request) => ($request['email'] ?? null) === 'tenant_1@anysio.local');
        $this->assertSame('Login invites: 1 sent, 1 skipped (no real email), 1 could not be sent.', HubInvitationService::addedSummary($result));
        $this->assertStringContainsString('Share invite link', HubInvitationService::addedSummary(['sent' => 0, 'skipped' => 1, 'failed' => 0]));
        $this->assertStringContainsString('Resend login invite', HubInvitationService::addedSummary(['sent' => 0, 'skipped' => 0, 'failed' => 1]));
        $this->assertNull(HubInvitationService::addedSummary(['sent' => 0, 'skipped' => 0, 'failed' => 0]));
    }

    public function test_hub_invoices_are_copied_and_a_receipt_uploaded_here_goes_to_the_hub(): void
    {
        $this->createBillingTables();
        Storage::fake('local');
        $this->mock(\App\Services\NotificationService::class)->shouldReceive('invoiceCreated')->once(); // the account holder is told
        $agent = $this->user('01AGENT', 'agent@mail.test', 'agentAdmin', hubId: 'HUB-AGENT');
        $invoice = ['id' => '01HUBINV', 'product' => 'pms', 'subscription_id' => '01SUB', 'user_id' => 'HUB-AGENT', 'invoice_no' => 'SUB-0007',
            'description' => 'Anysio PMS - Monthly', 'period' => '2026-12-15', 'due_date' => '2026-12-22', 'total_amount' => 9900,
            'amount_paid' => 0, 'amount_balance' => 9900, 'status' => 'unpaid', 'paid_at' => null, 'created_at' => now()->toIso8601String(), 'payments' => []];

        $this->postWebhook(json_encode(['id' => 'evt-inv-1', 'event' => 'invoice.updated', 'data' => $invoice]))->assertOk();
        $copy = \App\Models\Invoice::findOrFail('01HUBINV');
        $this->assertSame(['subscription', '01AGENT', 'SUB-0007', 9900, 'unpaid'], [$copy->context, $copy->user_id, $copy->invoice_no, $copy->amount_balance, $copy->status]);
        $this->assertSame('Anysio PMS - Monthly', $copy->items()->sole()->description);

        // The receipt reaches the hub first, under the same id as here.
        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'client-token', 'expires_in' => 3600]),
            'hub.test/api/v1/accounts/HUB-AGENT/invoices/01HUBINV/payments' => Http::response(['payment' => ['id' => 'x', 'status' => 'pending']], 201),
        ]);
        $this->actingAs($agent);
        $payment = app(\App\Services\PaymentService::class)->submitReceipt($copy, $agent, [
            'attachment' => \Illuminate\Http\UploadedFile::fake()->createWithContent('receipt.pdf', '%PDF-1.4 receipt'), 'transaction_ref' => 'MBB123',
        ]);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/invoices/01HUBINV/payments')
            && collect($request->data())->contains(fn ($part) => ($part['name'] ?? null) === 'id' && $part['contents'] === $payment->id));
        $this->assertSame('pending', $payment->status);

        // The admin approves it on the hub; the copy and the receipt follow.
        $paid = ['amount_paid' => 9900, 'amount_balance' => 0, 'status' => 'paid', 'payments' => [
            ['id' => $payment->id, 'amount' => 9900, 'method' => 'bank_transfer', 'reference' => 'MBB123', 'status' => 'approved', 'reviewed_at' => now()->toIso8601String(), 'remarks' => null],
        ]] + $invoice;
        $this->postWebhook(json_encode(['id' => 'evt-inv-2', 'event' => 'invoice.updated', 'data' => $paid]))->assertOk();
        $this->assertSame(['paid', 0], [$copy->fresh()->status, $copy->fresh()->amount_balance]);
        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertSame(1, \App\Models\Invoice::count());
    }

    public function test_a_receipt_is_not_kept_when_the_hub_cannot_take_it(): void
    {
        $this->createBillingTables();
        Storage::fake('local');
        $this->mock(\App\Services\NotificationService::class)->shouldIgnoreMissing();
        $agent = $this->user('01AGENT', 'agent@mail.test', 'agentAdmin', hubId: 'HUB-AGENT');
        $copy = new \App\Models\Invoice(['context' => 'subscription', 'type' => 'subscription', 'user_id' => '01AGENT', 'invoice_no' => 'SUB-1',
            'period' => '2026-12-01', 'due_date' => '2026-12-08', 'total_amount' => 9900, 'amount_paid' => 0, 'amount_balance' => 9900, 'status' => 'unpaid']);
        $copy->save();
        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'client-token', 'expires_in' => 3600]),
            'hub.test/api/v1/accounts/*' => Http::response(['message' => 'A receipt for this invoice is already waiting for review.'], 422),
        ]);
        $this->actingAs($agent);

        try {
            app(\App\Services\PaymentService::class)->submitReceipt($copy, $agent, ['attachment' => \Illuminate\Http\UploadedFile::fake()->createWithContent('r.pdf', '%PDF-1.4 receipt')]);
            $this->fail('The receipt must not be kept here when the hub refused it.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('already waiting for review', $exception->errors()['attachment'][0]);
        }
        $this->assertSame(0, \App\Models\Payment::count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_platform_admin_invoice_and_receipt_templates_are_sent_to_the_hub(): void
    {
        $this->createBillingTables();
        $admin = $this->user('01ADMIN', 'admin@anysio.com', 'admin');
        $agent = $this->user('01AGENT', 'agent@mail.test', 'agentAdmin');
        $template = fn (User $owner, string $category, string $html) => \App\Models\DocumentTemplate::create([
            'user_id' => $owner->id, 'category' => $category, 'title' => ucfirst($category), 'version' => '1.0.0', 'html_template' => $html, 'status' => 'active']);

        \Illuminate\Support\Facades\Queue::fake();
        $template($agent, 'invoice', '<p>agent</p>');
        \Illuminate\Support\Facades\Queue::assertNothingPushed();
        $invoice = $template($admin, 'invoice', '<p>{{ invoice_no }}</p>');
        $template($admin, 'agreement', '<p>lease</p>');
        $receipt = $template($admin, 'receipt', '<p>{{ receipt_no }}</p>');
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\PushDocumentTemplatesToHub::class);

        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'client-token', 'expires_in' => 3600]),
            'hub.test/api/v1/document-templates' => Http::response(['active' => ['invoice' => $invoice->id, 'receipt' => $receipt->id]]),
        ]);
        (new \App\Jobs\PushDocumentTemplatesToHub)->handle(app(\App\Services\Hub\HubDocumentTemplates::class));

        Http::assertSent(function ($request) use ($invoice, $receipt) {
            if ($request->method() !== 'PUT') {
                return false;
            }
            $sent = collect($request->data()['templates'])->pluck('html', 'id')->all();

            ksort($sent);
            $expected = [$invoice->id => '<p>{{ invoice_no }}</p>', $receipt->id => '<p>{{ receipt_no }}</p>'];
            ksort($expected);

            return $sent === $expected && $request->data()['issuer']['name'] === \App\Services\InvoiceService::PLATFORM_ISSUER['name'];
        });
        $this->artisan('hub:push-templates')->expectsOutputToContain('Sent 2 template(s) to the hub.')->assertSuccessful();
    }

    public function test_placeholder_emails_cannot_be_invited(): void
    {
        $tenant = $this->user('01TENANT', 'tenant_1@anysio.local', 'tenant');

        $this->expectException(ValidationException::class);
        app(HubInvitationService::class)->invite($tenant);
    }

    public function test_an_ic_number_alone_never_gives_access(): void
    {
        $this->createClaimTables();
        $this->user('01TENANT', 'tenant@mail.test', 'tenant');
        DB::table('tenants')->insert(['id' => '01T', 'user_id' => '01TENANT', 'ic_number' => '900101011234']);
        $attacker = ['name' => 'Attacker', 'email' => 'attacker@mail.test', 'password' => 'password123', 'password_confirmation' => 'password123', 'terms' => '1'];

        $this->post('/register', $attacker + ['role' => 'tenant', 'tenant_ic' => '900101011234'])->assertSessionHasErrors('role');
        $this->post('/register', $attacker + ['role' => 'owner', 'has_agent' => 'yes', 'ic' => '900101011234'])->assertSessionHasErrors('role');

        $this->assertGuest();
        $this->assertSame('tenant@mail.test', User::findOrFail('01TENANT')->email);
        $this->assertDatabaseMissing('users', ['email' => 'attacker@mail.test']);
        Http::assertNothingSent();
    }

    public function test_an_agent_shares_a_one_time_invite_link_and_the_person_enters_their_own_email(): void
    {
        $this->fakeInvite();
        $this->createClaimTables();
        $agent = $this->user('01AGENT', 'agent@mail.test', 'agentAdmin');
        $agent->forceFill(['account_permissions' => ['tenant.edit', 'owner.edit']])->save();
        $this->user('01TENANT', 'tenant_1@anysio.local', 'tenant');
        $this->user('01OTHER', 'tenant_2@anysio.local', 'tenant');
        DB::table('tenants')->insert([
            ['id' => '01J00000000000000000000001', 'user_id' => '01TENANT', 'created_by' => '01AGENT', 'phone' => '012-345 6789', 'ic_number' => '111'],
            ['id' => '01J00000000000000000000002', 'user_id' => '01OTHER', 'created_by' => '01SOMEONE', 'phone' => null, 'ic_number' => '222'],
        ]);

        $this->actingAs($agent)->post('/tenants/01J00000000000000000000002/invite-link')->assertNotFound();
        $invite = $this->actingAs($agent)->post('/tenants/01J00000000000000000000001/invite-link')->assertRedirect()->assertSessionHas('invite_link')->getSession()->get('invite_link');
        $this->assertSame('60123456789', $invite['whatsapp']);
        $path = parse_url($invite['url'], PHP_URL_PATH);
        Auth::logout();

        $this->get($path)->assertOk()->assertSee('Hi Person');
        $this->post($path, ['email' => 'someone@anysio.local'])->assertSessionHasErrors('email');
        $this->post($path, ['email' => 'agent@mail.test'])->assertSessionHasErrors('email');
        $this->post($path, ['email' => 'Tenant@Mail.test'])->assertRedirect($path)->assertSessionHas('invite_sent', 'tenant@mail.test');

        $tenant = User::findOrFail('01TENANT');
        $this->assertSame(['tenant@mail.test', 'HUB-tenant@mail.test', null], [$tenant->email, $tenant->hub_user_id, $tenant->invite_token_hash]);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/accounts/invite') && $request['email'] === 'tenant@mail.test');

        // The link works once.
        $this->post($path, ['email' => 'attacker@mail.test'])->assertRedirect($path)->assertSessionMissing('invite_sent');
        $this->get($path)->assertOk()->assertSee('This link has expired');
        $this->assertSame('tenant@mail.test', $tenant->fresh()->email);
    }

    public function test_an_invite_link_expires_and_a_new_one_cancels_the_old_one(): void
    {
        $this->fakeInvite();
        $tenant = $this->user('01TENANT', 'tenant_1@anysio.local', 'tenant');
        $links = app(\App\Services\AccountInviteLinkService::class);

        $first = parse_url($links->create($tenant), PHP_URL_PATH);
        $second = parse_url($links->create($tenant), PHP_URL_PATH);
        $this->get($first)->assertSee('This link has expired');
        $this->get($second)->assertSee('Hi Person');

        $this->travel(8)->days();
        $this->post($second, ['email' => 'late@mail.test'])->assertSessionMissing('invite_sent');
        $this->assertSame('tenant_1@anysio.local', $tenant->fresh()->email);
        Http::assertNothingSent();
    }

    public function test_hub_owned_edits_are_blocked(): void
    {
        $agent = $this->user('01AGENT', 'agent@mail.test', 'agentAdmin');
        UserManagement::create(['user_id' => $agent->id, 'role' => 'agentAdmin', 'subscription_status' => 'active', 'extra_lease' => 0]);

        $this->actingAs($agent)->withViewErrors([])->view('components.modals.choose-plan', ['account' => $agent])
            ->assertSee('Your demo has ended')->assertSee('Agent')->assertSee('RM 99.00 / month', false);

        $this->actingAs($agent)->from('/dashboard')->post(route('admin.boost.lease'), ['lease_count' => 1])
            ->assertRedirect('/dashboard')->assertSessionHas('error', 'This is now managed in your Anysio account.');
        $this->assertSame(0, UserManagement::where('user_id', $agent->id)->value('extra_lease'));
    }

    public function test_users_and_packages_pages_are_gone_from_pms(): void
    {
        $admin = $this->user('01ADMIN', 'admin@mail.test', 'admin');

        $this->actingAs($admin)->get('/admin/userManagement')->assertNotFound();
        $this->get('/admin/packages')->assertNotFound();
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.userManagement.index'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('admin.packages.index'));
    }

    public function test_smart_scan_follows_the_hub_subscription(): void
    {
        $user = $this->user('01AGENT', 'agent@mail.test', 'agentAdmin', hubId: '01AGENT');
        $sync = app(HubAccountSync::class);

        $sync->syncSubscription($this->subscription('01AGENT') + ['features' => ['smart_scan']]);
        $this->assertTrue(UserManagement::where('user_id', $user->id)->value('smart_scan'));

        $sync->syncSubscription($this->subscription('01AGENT') + ['features' => null]);
        $this->assertTrue(UserManagement::where('user_id', $user->id)->value('smart_scan'), 'An older hub without features leaves the flag alone.');

        $sync->syncSubscription($this->subscription('01AGENT') + ['features' => []]);
        $this->assertFalse(UserManagement::where('user_id', $user->id)->value('smart_scan'));
    }

    public function test_platform_admin_added_on_the_hub_becomes_the_pms_super_admin(): void
    {
        $me = $this->me('01HUBADMIN', 'boss@mail.test');
        $me['user']['is_platform_admin'] = true;
        $this->fakeHub($me);

        $this->signIn()->assertRedirect('/dashboard');

        $user = User::findOrFail('01HUBADMIN');
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['admin', '01HUBADMIN'], [$user->role, $user->hub_user_id]);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::forUser($user)->allows('super-admin'));
    }

    public function test_logout_also_ends_the_hub_session(): void
    {
        $this->actingAs($this->user('01TENANT', 'tenant@mail.test', 'tenant'))->post('/logout')
            ->assertRedirect('https://hub.test/sso/logout?'.http_build_query(['return_to' => route('home')]));
        $this->assertGuest();
    }

    public function test_an_ended_free_demo_asks_for_a_plan_and_a_paid_plan_bills_as_usual(): void
    {
        $this->createBillingTables();
        $this->travelTo('2027-01-05');
        $agent = $this->user('01AGENT', 'agent@mail.test', 'agentAdmin', hubId: 'HUB-AGENT');
        $demo = ['plan' => ['id' => '01DEMO', 'ref_code' => 'DEMO', 'name' => 'Demo', 'price_mode' => 'monthly', 'price' => 0, 'commission_rate' => 0, 'limits' => ['demo' => 1], 'status' => 'active']];
        app(HubAccountSync::class)->syncSubscription($demo + $this->subscription('HUB-AGENT'));
        $management = UserManagement::where('user_id', '01AGENT')->sole();
        $service = app(\App\Services\Hub\DemoPlanService::class);

        $this->assertTrue($service->hasEnded($agent, $management, null));
        $this->travelTo('2026-12-20');
        $this->assertFalse($service->hasEnded($agent, $management->fresh(), null), 'still inside the demo month');
        $this->travelTo('2027-01-05');

        // A paid plan that ran out is the normal unpaid-invoice flow, never the plan chooser.
        app(HubAccountSync::class)->syncSubscription($this->subscription('HUB-AGENT'));
        $this->assertFalse($service->hasEnded($agent, $management->fresh(), null));
        app(HubAccountSync::class)->syncSubscription($demo + $this->subscription('HUB-AGENT'));

        $invoice = ['id' => '01HUBINV', 'product' => 'pms', 'subscription_id' => '01SUB', 'user_id' => 'HUB-AGENT', 'invoice_no' => 'SUB-0008',
            'description' => 'Anysio PMS Agent subscription (monthly)', 'period' => '2027-01-01', 'due_date' => '2027-01-12', 'total_amount' => 9900,
            'amount_paid' => 0, 'amount_balance' => 9900, 'status' => 'unpaid', 'paid_at' => null, 'created_at' => now()->toIso8601String(), 'payments' => []];
        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'client-token', 'expires_in' => 3600]),
            'hub.test/api/v1/accounts/HUB-AGENT/plans' => Http::response(['can_choose' => true, 'plans' => [
                ['id' => '01PLAN', 'ref_code' => 'AG1', 'name' => 'Agent', 'price_mode' => 'monthly', 'price' => 9900, 'commission_rate' => 0, 'limits' => []],
            ]]),
            'hub.test/api/v1/accounts/HUB-AGENT/subscription/plan' => Http::response([
                'subscription' => ['status' => 'pending', 'end_date' => '2027-01-01'] + $this->subscription('HUB-AGENT'),
                'invoice' => $invoice,
            ]),
        ]);
        $this->mock(\App\Services\NotificationService::class)->shouldReceive('invoiceCreated')->once();

        $this->actingAs($agent)->from('/dashboard')->post(route('subscription.plan.store'), ['plan_id' => '01PLAN'])
            ->assertRedirect('/dashboard')->assertSessionHasNoErrors();

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/accounts/HUB-AGENT/subscription/plan') && $request['plan_id'] === '01PLAN');
        $this->assertSame(['pending', 9900], [$management->fresh()->subscription_status, \App\Models\Invoice::findOrFail('01HUBINV')->amount_balance]);
        $this->assertFalse($service->hasEnded($agent, $management->fresh(), \App\Models\Invoice::find('01HUBINV')), 'the unpaid invoice takes over');
    }

    public function test_only_the_account_holder_can_choose_the_plan(): void
    {
        Schema::create('staff', function (Blueprint $t) { $t->ulid('id')->primary(); $t->string('user_id'); $t->string('user_mgnt_id')->nullable(); $t->timestamps(); });
        $staff = $this->user('01STAFF', 'staff@mail.test', 'staff', hubId: 'HUB-STAFF');
        Http::fake();

        $this->actingAs($staff)->postJson(route('subscription.plan.store'), ['plan_id' => '01PLAN'])->assertForbidden();
        Http::assertNothingSent();
    }

    private function signIn(): \Illuminate\Testing\TestResponse
    {
        $this->get('/login');

        return $this->get('/auth/hub/callback?code=abc&state='.session('hub.oauth.state'));
    }

    private function fakeInvite(): void
    {
        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'client-token', 'expires_in' => 3600]),
            'hub.test/api/v1/accounts/invite' => fn ($request) => Http::response(['user' => ['id' => 'HUB-'.$request['email']], 'created' => true], 201),
        ]);
    }

    private function createClaimTables(): void
    {
        Schema::create('tenants', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('user_id'); $t->string('owner_id')->nullable(); $t->string('created_by')->nullable();
            $t->string('phone')->nullable(); $t->string('ic_number')->nullable(); $t->timestamps();
        });
        Schema::create('owners', function (Blueprint $t) {
            $t->string('id')->primary(); $t->string('user_id'); $t->string('agent_id')->nullable(); $t->string('phone')->nullable(); $t->string('ic_number')->nullable(); $t->timestamps();
        });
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

    private function createBillingTables(): void
    {
        Schema::create('document_templates', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->ulid('user_id')->nullable(); $t->string('category'); $t->string('status');
            foreach (['parent_id', 'created_by', 'title', 'version', 'details', 'html_template', 'is_system_default'] as $c) { $t->text($c)->nullable(); }
            $t->softDeletes(); $t->timestamps();
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->ulid('id')->primary();
            foreach (['parent_id', 'context', 'billable_type', 'billable_id', 'lease_id', 'maintenance_id', 'user_id', 'billed_to', 'invoice_no',
                'document_template_id', 'type', 'remarks', 'settlement_refund_id', 'adjustment_reason'] as $c) { $t->string($c)->nullable(); }
            $t->date('period')->nullable(); $t->date('due_date')->nullable();
            foreach (['total_amount', 'amount_paid', 'amount_balance'] as $c) { $t->unsignedBigInteger($c)->default(0); }
            $t->string('status')->default('unpaid'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('invoice_items', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->string('invoice_id'); $t->string('lease_charge_id')->nullable(); $t->string('fee_type_id')->nullable();
            $t->string('description'); $t->unsignedBigInteger('amount'); $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->string('invoice_id'); $t->string('submitted_by'); $t->string('receipt_path'); $t->string('transaction_ref')->nullable();
            $t->string('status')->default('pending'); $t->string('reviewed_by')->nullable(); $t->timestamp('reviewed_at')->nullable(); $t->text('rejection_reason')->nullable(); $t->timestamps();
        });
    }

    private function createTables(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->ulid('id')->primary(); $t->ulid('hub_user_id')->nullable()->unique(); $t->string('name'); $t->string('email')->unique();
            $t->string('password'); $t->string('role')->default('tenant'); $t->string('status')->default('active');
            $t->json('account_permissions')->nullable(); $t->timestamp('passkey_prompted_at')->nullable();
            $t->timestamp('email_verified_at')->nullable(); $t->rememberToken(); $t->softDeletes(); $t->timestamps();
            $t->string('invite_token_hash', 64)->nullable()->unique(); $t->timestamp('invite_expires_at')->nullable();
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
            $t->boolean('smart_scan')->default(false); $t->string('role'); $t->softDeletes(); $t->timestamps();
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
