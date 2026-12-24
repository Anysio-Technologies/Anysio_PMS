<?php

namespace Tests\Feature;

use App\Jobs\SendNotificationPush;
use App\Models\{Notification, NotificationRecipient, PushSubscription, User};
use App\Services\{NotificationService, PushDeviceService, WebPushService};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{Blade, Bus, DB, Schema};
use Tests\TestCase;

class WebPushTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['tenants' => 'created_by', 'owners' => 'agent_id'] as $name => $column) {
            Schema::create($name, function (Blueprint $table) use ($column) {
                $table->string('id')->primary(); $table->string('user_id'); $table->string($column);
            });
        }
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('user_id'); $table->string('key'); $table->json('value'); $table->boolean('is_active')->default(true); $table->timestamps();
        });
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        Schema::create('users', function (Blueprint $table) {
            $table->ulid('id')->primary(); $table->string('name'); $table->string('email');
            $table->string('role'); $table->timestamp('email_verified_at')->nullable(); $table->timestamps();
            $table->string('password')->nullable(); $table->string('status')->default('active');
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->ulid('id')->primary(); $table->string('created_by')->nullable();
            $table->string('type'); $table->string('title'); $table->json('data')->nullable(); $table->timestamps();
        });
        Schema::create('notification_recipients', function (Blueprint $table) {
            $table->ulid('id')->primary(); $table->string('notification_id'); $table->string('user_id');
            $table->timestamp('read_at')->nullable(); $table->timestamps();
        });
        (require database_path('migrations/2026_11_23_000001_create_push_subscriptions_table.php'))->up();
        (require database_path('migrations/2026_11_23_000002_add_logged_out_at_to_push_subscriptions_table.php'))->up();
        config(['webpush.public_key' => 'public', 'webpush.private_key' => 'private']);
    }

    private function user(): User
    {
        return User::withoutEvents(fn () => User::create([
            'name' => 'User', 'email' => uniqid().'@example.test', 'role' => 'tenant', 'email_verified_at' => now(),
            'password' => \Illuminate\Support\Facades\Hash::make('password'), 'status' => 'active',
        ]));
    }

    private function payload(string $suffix = 'device'): array
    {
        $encode = fn ($value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        return [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$suffix,
            'keys' => ['p256dh' => $encode("\x04".str_repeat('x', 64)), 'auth' => $encode(str_repeat('a', 16))],
        ];
    }

    public function test_only_authenticated_verified_users_can_subscribe(): void
    {
        $this->postJson('/push-subscriptions', $this->payload())->assertUnauthorized();
        $user = $this->user();
        $user->email_verified_at = null;
        $this->actingAs($user)->postJson('/push-subscriptions', $this->payload())->assertForbidden();
    }

    public function test_subscription_is_idempotent_and_secrets_are_encrypted(): void
    {
        $this->actingAs($this->user());
        $this->postJson('/push-subscriptions', $this->payload())->assertOk()
            ->assertSessionHas('success', 'Notifications enabled successfully on this device.')
            ->assertJsonPath('session_status.type', 'success')
            ->assertJsonPath('session_status.message', 'Notifications enabled successfully on this device.');
        $this->postJson('/push-subscriptions', $this->payload())->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertSame($this->payload()['endpoint'], PushSubscription::first()->endpoint);
        $this->assertNotSame($this->payload()['endpoint'], DB::table('push_subscriptions')->value('endpoint'));
        $this->postJson('/push-subscriptions/status', $this->payload())->assertJson(['enabled' => true]);
    }

    public function test_another_account_cannot_read_overwrite_test_or_delete_a_subscription(): void
    {
        $this->actingAs($this->user())->postJson('/push-subscriptions', $this->payload())->assertOk();
        $this->actingAs($this->user());
        $this->postJson('/push-subscriptions/status', $this->payload())->assertJson(['enabled' => false]);
        $this->postJson('/push-subscriptions', $this->payload())->assertConflict();
        $this->postJson('/push-subscriptions/test', $this->payload())->assertNotFound();
        $this->deleteJson('/push-subscriptions', $this->payload())->assertOk();
        $this->assertDatabaseCount('push_subscriptions', 1);
    }

    public function test_internal_endpoints_redirect_targets_and_invalid_keys_are_rejected(): void
    {
        $this->actingAs($this->user());
        foreach (['https://127.0.0.1/push', 'https://example.test/push', 'http://fcm.googleapis.com/push',
            'https://fcm.googleapis.com.evil.test/push', 'https://fcm.googleapis.com:8443/push',
            'https://user@fcm.googleapis.com/push'] as $endpoint) {
            $this->assertFalse(WebPushService::validEndpoint($endpoint));
        }
        $this->postJson('/push-subscriptions', ['endpoint' => 'https://127.0.0.1/push'])->assertUnprocessable();
        $payload = $this->payload();
        $payload['keys']['auth'] = 'invalid';
        $this->postJson('/push-subscriptions', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_no_push_is_queued_until_the_business_transaction_commits(): void
    {
        Bus::fake();
        $user = $this->user();
        $this->actingAs($user)->postJson('/push-subscriptions', $this->payload())->assertOk();
        DB::beginTransaction();
        Notification::withoutEvents(fn () => app(NotificationService::class)->send($user->id, 'invoice', 'Private amount', [], [$user->id]));
        Bus::assertNothingDispatched();
        DB::commit();
        Bus::assertDispatched(SendNotificationPush::class, 1);

        Bus::fake();
        DB::beginTransaction();
        Notification::withoutEvents(fn () => app(NotificationService::class)->send($user->id, 'invoice', 'Rolled back', [], [$user->id]));
        DB::rollBack();
        Bus::assertNothingDispatched();
    }

    public function test_only_unread_recipients_with_subscribed_devices_are_queued_and_rechecked(): void
    {
        Bus::fake();
        $recipient = $this->user();
        $other = $this->user();
        $this->actingAs($recipient)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $this->actingAs($other)->postJson('/push-subscriptions', $this->payload('other'))->assertOk();
        $notification = Notification::withoutEvents(fn () => app(NotificationService::class)->send($recipient->id, 'invoice', 'New invoice', [], [$recipient->id]));
        $subscription = PushSubscription::where('user_id', $recipient->id)->first();
        Bus::assertDispatched(SendNotificationPush::class, fn ($job) => $job->subscriptionId === $subscription->id);
        Bus::assertDispatchedTimes(SendNotificationPush::class, 1);

        /** @var WebPushService&\Mockery\MockInterface $push */
        $push = $this->partialMock(WebPushService::class);
        $push->shouldReceive('sendToSubscription')->never();
        $push->sendNotification($notification->id, PushSubscription::where('user_id', $other->id)->value('id'));
        DB::table('notification_recipients')->update(['read_at' => now()]);
        $push->sendNotification($notification->id, $subscription->id);
    }

    public function test_queued_delivery_rechecks_portal_notification_preferences(): void
    {
        Bus::fake();
        $recipient = $this->user();
        $manager = $this->user();
        DB::table('users')->where('id', $manager->id)->update(['role' => 'ownerAdmin']);
        $this->actingAs($recipient)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $notification = Notification::withoutEvents(fn () => app(NotificationService::class)->send($manager->id, 'invoice', 'New invoice',
            ['management_user_id' => $manager->id], [$recipient->id]));
        Bus::assertDispatched(SendNotificationPush::class, 1);
        DB::table('settings')->insert(['user_id' => $manager->id, 'key' => \App\Services\PortalNotificationSettings::KEY,
            'value' => json_encode(['tenant' => ['enabled' => false]])]);
        DB::table('tenants')->insert(['id' => $recipient->id, 'user_id' => $recipient->id, 'created_by' => $manager->id]);
        $push = $this->partialMock(WebPushService::class);
        $push->shouldNotReceive('sendToSubscription');
        $push->sendNotification($notification->id, PushSubscription::firstOrFail()->id);
        (new SendNotificationPush(null, PushSubscription::firstOrFail()->id))->handle($push);
        $this->actingAs($recipient)->postJson('/push-subscriptions/test', ['endpoint' => $this->payload()['endpoint']])->assertForbidden();
        $this->assertDatabaseCount('notification_recipients', 1);
        $this->assertDatabaseCount('push_subscriptions', 1);
    }

    public function test_super_admin_can_test_selected_users_devices_but_other_users_cannot(): void
    {
        Bus::fake();
        $recipient = $this->user();
        $admin = $this->user();
        DB::table('users')->where('id', $admin->id)->update(['role' => 'admin']);
        $admin = $admin->fresh();
        $this->actingAs($admin)->postJson('/push-subscriptions/test', ['account_id' => $recipient->id])->assertStatus(422);
        $this->actingAs($recipient)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $targetDevice = PushSubscription::firstOrFail();
        $this->actingAs($admin)->postJson('/push-subscriptions/test', ['account_id' => $recipient->id])->assertOk()->assertJsonPath('queued', true);
        Bus::assertDispatchedTimes(SendNotificationPush::class, 1);
        Bus::assertDispatched(SendNotificationPush::class, fn ($job) => $job->subscriptionId === $targetDevice->id && $job->notificationId === null);
        Bus::fake();
        $other = $this->user();
        $this->actingAs($other)->postJson('/push-subscriptions/test', ['account_id' => $recipient->id])->assertForbidden();
        Bus::assertNothingDispatched();
        DB::table('settings')->insert(['user_id' => $recipient->id, 'key' => \App\Services\PortalNotificationSettings::PERSONAL_KEY, 'value' => '{"enabled":false}']);
        $this->actingAs($admin)->postJson('/push-subscriptions/test', ['account_id' => $recipient->id])->assertForbidden();
        Bus::assertNothingDispatched();
    }

    public function test_super_admin_cannot_test_an_unverified_selected_user(): void
    {
        Bus::fake();
        $admin = $this->user();
        DB::table('users')->where('id', $admin->id)->update(['role' => 'admin']);
        $unverified = $this->user();
        DB::table('users')->where('id', $unverified->id)->update(['email_verified_at' => null]);
        $this->actingAs($admin->fresh())->postJson('/push-subscriptions/test', ['account_id' => $unverified->id])->assertNotFound();
        Bus::assertNothingDispatched();
    }

    public function test_logout_keeps_delivery_enabled_and_marks_only_this_login_signed_out(): void
    {
        $this->withSession(['push_test' => true]);
        $this->actingAs($this->user())->postJson('/push-subscriptions', $this->payload())->assertOk();
        $subscription = PushSubscription::first();
        $other = $subscription->replicate();
        $other->endpoint_hash = hash('sha256', 'other');
        $other->session_hash = hash('sha256', 'another-session');
        $other->save();
        $this->assertSame($subscription->session_hash, hash('sha256', session()->getId()));
        $this->withCookie(config('session.cookie'), session()->getId())->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotNull($subscription->fresh()->logged_out_at);
        $this->assertNull($other->fresh()->logged_out_at);
        $this->assertDatabaseHas('push_subscriptions', ['id' => $other->id]);
    }

    public function test_account_login_switches_only_the_cookie_device_and_invalidates_old_queued_jobs(): void
    {
        Bus::fake();
        $first = $this->user();
        $second = $this->user();
        $this->actingAs($first)->postJson('/push-subscriptions', $this->payload())->assertOk()->assertCookie(PushDeviceService::COOKIE);
        $device = PushSubscription::firstOrFail();
        $otherDevice = $device->replicate();
        $otherDevice->endpoint_hash = hash('sha256', 'other-device');
        $otherDevice->session_hash = hash('sha256', 'other-session');
        $otherDevice->save();
        $notification = Notification::withoutEvents(fn () => app(NotificationService::class)->send(
            $first->id, 'invoice_received', 'Private invoice', ['name' => 'INV01'], [$first->id]));
        $oldJob = new SendNotificationPush($notification->id, $device->id);
        $oldTestJob = new SendNotificationPush(null, $device->id);
        $this->withCookie(PushDeviceService::COOKIE, $device->id)->post('/logout')->assertRedirect('/login');
        $this->withCookie(PushDeviceService::COOKIE, $device->id)->post('/login', [
            'email' => $second->email, 'password' => 'password',
        ])->assertRedirect(route('tenants.dashboard'))->assertCookie(PushDeviceService::COOKIE);
        $this->assertAuthenticatedAs($second);
        $this->assertDatabaseMissing('push_subscriptions', ['id' => $device->id]);
        $newDevice = PushSubscription::where('endpoint_hash', $device->endpoint_hash)->firstOrFail();
        $this->assertSame($second->id, $newDevice->user_id);
        $this->assertNull($newDevice->logged_out_at);
        $this->assertSame($first->id, $otherDevice->fresh()->user_id);
        $this->assertSame($device->endpoint, $newDevice->endpoint);
        /** @var WebPushService&\Mockery\MockInterface $push */
        $push = $this->partialMock(WebPushService::class);
        $push->shouldNotReceive('sendToSubscription');
        $oldJob->handle($push);
        $oldTestJob->handle($push);
        $this->actingAs($second)->postJson('/push-subscriptions/status', $this->payload())->assertJson(['enabled' => true]);
    }

    public function test_same_account_login_restores_its_subscription_without_reenabling(): void
    {
        $user = $this->user();
        $this->actingAs($user)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $device = PushSubscription::firstOrFail();
        $this->withCookie(PushDeviceService::COOKIE, $device->id)->post('/logout')->assertRedirect('/login');
        $this->withCookie(PushDeviceService::COOKIE, $device->id)->post('/login', [
            'email' => $user->email, 'password' => 'password',
        ])->assertRedirect(route('tenants.dashboard'));
        $this->assertNull($device->fresh()->logged_out_at);
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->assertSame($user->id, $device->fresh()->user_id);
    }

    public function test_failed_login_does_not_switch_a_signed_out_device(): void
    {
        $first = $this->user();
        $second = $this->user();
        $this->actingAs($first)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $device = PushSubscription::firstOrFail();
        $this->withCookie(PushDeviceService::COOKIE, $device->id)->post('/logout')->assertRedirect('/login');
        $this->withCookie(PushDeviceService::COOKIE, $device->id)->post('/login', [
            'email' => $second->email, 'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');
        $this->assertSame($first->id, $device->fresh()->user_id);
        $this->assertNotNull($device->fresh()->logged_out_at);
    }

    public function test_plaintext_device_id_cannot_claim_another_accounts_subscription(): void
    {
        $first = $this->user();
        $second = $this->user();
        $this->actingAs($first)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $device = PushSubscription::firstOrFail();
        $this->withCookie(PushDeviceService::COOKIE, $device->id)->post('/logout')->assertRedirect('/login');
        $this->withUnencryptedCookie(PushDeviceService::COOKIE, $device->id)->post('/login', [
            'email' => $second->email, 'password' => 'password',
        ])->assertRedirect(route('tenants.dashboard'));
        $this->assertSame($first->id, $device->fresh()->user_id);
        $this->assertNotNull($device->fresh()->logged_out_at);
    }

    public function test_automatic_subscription_refresh_does_not_flash_a_success_banner(): void
    {
        $this->actingAs($this->user())->postJson('/push-subscriptions', [...$this->payload(), 'silent' => true])
            ->assertOk()->assertJsonMissingPath('session_status')->assertSessionMissing('success')
            ->assertCookie(PushDeviceService::COOKIE);
    }

    public function test_signed_out_devices_still_receive_generic_notifications(): void
    {
        Bus::fake();
        $user = $this->user();
        $this->actingAs($user)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $device = PushSubscription::firstOrFail();
        $this->withCookie(PushDeviceService::COOKIE, $device->id)->post('/logout')->assertRedirect('/login');
        $notification = Notification::withoutEvents(fn () => app(NotificationService::class)->send(
            $user->id, 'invoice_received', 'Private invoice', ['name' => 'INV01'], [$user->id]));
        Bus::assertDispatched(SendNotificationPush::class, fn ($job) => $job->subscriptionId === $device->id);
        /** @var WebPushService&\Mockery\MockInterface $push */
        $push = $this->partialMock(WebPushService::class);
        $push->shouldReceive('sendToSubscription')->once()->withArgs(function ($subscription, $tag, $message) use ($device) {
            return $subscription->id === $device->id && $message === config('notification-messages.default');
        });
        $push->sendNotification($notification->id, $device->id);
    }

    public function test_ticket_push_shows_clean_subject_and_message_even_on_a_signed_out_device(): void
    {
        Bus::fake();
        $user = $this->user();
        $this->actingAs($user)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $device = PushSubscription::firstOrFail();
        $notification = Notification::withoutEvents(fn () => app(NotificationService::class)->send(
            $user->id, 'ticket_reply', 'In-app reply', ['name' => '<b>Light Bulb Rosak</b>',
                'message_preview' => "<p>abc</p>\n\0"], [$user->id]));
        /** @var WebPushService&\Mockery\MockInterface $push */
        $push = $this->partialMock(WebPushService::class);
        $push->shouldReceive('sendToSubscription')->twice()->withArgs(function ($subscription, $tag, $message) use ($device) {
            return $subscription->id === $device->id && $message === ['title' => 'Light Bulb Rosak', 'body' => 'abc'];
        });
        $push->sendNotification($notification->id, $device->id);
        $device->update(['logged_out_at' => now()]);
        $push->sendNotification($notification->id, $device->id);
    }

    public function test_ticket_preview_is_bounded_and_old_notifications_without_a_preview_use_the_fallback(): void
    {
        $service = app(NotificationService::class);
        $message = $service->pushMessage(new Notification(['type' => 'ticket_received', 'data' => [
            'name' => str_repeat('a', 150), 'message_preview' => str_repeat('b', 300),
        ]]));
        $this->assertSame(100, mb_strlen($message['title']));
        $this->assertSame(240, mb_strlen($message['body']));
        $this->assertSame(config('notification-messages.default'), $service->pushMessage(new Notification([
            'type' => 'ticket_reply', 'data' => ['name' => 'Old ticket'],
        ])));
    }

    public function test_shared_push_catalog_formats_existing_types_and_supports_new_types(): void
    {
        $service = app(NotificationService::class);
        foreach (['lease_created', 'lease_pending_renewal', 'lease_pending_renewal_notice', 'invoice_received', 'invoice_generated'] as $type) {
            $name = str_starts_with($type, 'invoice_') ? 'INV00159' : 'O41';
            $notification = new Notification(['type' => $type, 'title' => 'Private title',
                'data' => ['name' => $name, 'status' => 'New', 'details' => 'Private amount RM1000']]);
            $message = $service->pushMessage($notification);
            $this->assertStringStartsWith('Anysio - ', $message['title']);
            $this->assertStringContainsString($name, $message['body']);
            $this->assertStringNotContainsString('Private', json_encode($message));
            $this->assertStringNotContainsString('RM1000', json_encode($message));
        }
        config(['notification-messages.types.maintenance_updated' => [
            'title' => 'Maintenance :status', 'body' => ':name has been updated.',
        ]]);
        $message = $service->pushMessage(new Notification(['type' => 'maintenance_updated',
            'data' => ['name' => '<b>Ticket 123</b>'."\n", 'status' => 'Completed']]));
        $this->assertSame(['title' => 'Maintenance Completed', 'body' => 'Ticket 123 has been updated.'], $message);
        foreach (['unknown', 'lease_created'] as $type) {
            $this->assertSame(config('notification-messages.default'), $service->pushMessage(new Notification([
                'type' => $type, 'title' => 'Sensitive title', 'data' => ['details' => 'Private details'],
            ])));
        }
        $this->assertSame(config('notification-messages.test'), $service->pushMessage());
    }

    public function test_authorized_unread_notifications_send_the_catalog_message_to_the_provider(): void
    {
        Bus::fake();
        $user = $this->user();
        $this->actingAs($user)->postJson('/push-subscriptions', $this->payload())->assertOk();
        $notification = Notification::withoutEvents(fn () => app(NotificationService::class)->send(
            $user->id, 'invoice_received', 'Existing in-app title', ['name' => 'INV00159', 'details' => 'Private amount'], [$user->id]));
        $subscription = PushSubscription::firstOrFail();
        $report = new \Minishlink\WebPush\MessageSentReport(
            new \GuzzleHttp\Psr7\Request('POST', $subscription->endpoint), new \GuzzleHttp\Psr7\Response(201));
        $client = \Mockery::mock(\Minishlink\WebPush\WebPush::class);
        $client->shouldReceive('sendOneNotification')->once()->withArgs(function ($target, $json) use ($notification) {
            $payload = json_decode($json, true);
            $this->assertSame('Anysio - New invoice', $payload['title']);
            $this->assertSame('Invoice INV00159 is ready. Open Anysio to view the charges and due date.', $payload['body']);
            $this->assertSame('notification-'.$notification->id, $payload['tag']);
            $this->assertSame(1, $payload['unread_count']);
            $this->assertStringNotContainsString('Private', $json);
            return true;
        })->andReturn($report);
        /** @var WebPushService&\Mockery\MockInterface $service */
        $service = \Mockery::mock(WebPushService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('client')->once()->andReturn($client);
        $service->sendNotification($notification->id, $subscription->id);
        $this->assertSame('Existing in-app title', $notification->fresh()->title);
    }

    public function test_notification_read_actions_are_scoped_to_the_logged_in_recipient(): void
    {
        config(['webpush.public_key' => null]);
        $user = $this->user();
        $notification = Notification::withoutEvents(fn () => app(NotificationService::class)->send($user->id, 'invoice', 'New invoice', [], [$user->id]));
        $recipientId = NotificationRecipient::where('notification_id', $notification->id)->value('id');
        $this->actingAs($this->user())->patchJson('/admin/notifications/'.$recipientId.'/read')->assertNotFound();
        $this->assertNull(NotificationRecipient::find($recipientId)->read_at);
    }

    public function test_bell_uses_saved_ticket_preview_and_current_site_links_without_rewriting_history(): void
    {
        config(['webpush.public_key' => null]);
        $user = $this->user();
        $notification = Notification::withoutEvents(fn () => app(NotificationService::class)->send(
            $user->id, 'ticket_reply', 'New reply', ['id' => 'ticket-id', 'name' => 'Light Bulb Rosak',
                'message_preview' => 'abc', 'details' => 'Old generic details', 'url' => 'https://old-host.test/broken'], [$user->id]));
        $this->actingAs($user)->getJson('/admin/notifications')->assertOk()
            ->assertJsonPath('0.data.details', 'abc')
            ->assertJsonPath('0.data.url', route('tenants.customerService.index', ['ticket' => 'ticket-id'], false));
        $this->assertSame('Old generic details', $notification->fresh()->data['details']);
        $this->actingAs($this->user())->getJson('/admin/notifications')->assertOk()->assertExactJson([]);
    }

    public function test_bell_rebuilds_management_ticket_links_for_current_host(): void
    {
        config(['webpush.public_key' => null]);
        $manager = $this->user();
        DB::table('users')->where('id', $manager->id)->update(['role' => 'agentAdmin']);
        Notification::withoutEvents(fn () => app(NotificationService::class)->send($manager->id,
            'ticket_received', 'New ticket', ['id' => 'ticket-id', 'url' => 'http://localhost/broken'], [$manager->id]));
        $this->actingAs($manager->fresh())->getJson('/admin/notifications')->assertOk()
            ->assertJsonPath('0.data.url', route('admin.maintenance.index', ['ticket' => 'ticket-id'], false));
    }

    public function test_tick_read_endpoint_updates_only_the_recipient_without_redirecting(): void
    {
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->string('id')->primary();
            foreach (['user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'] as $column) $t->text($column)->nullable();
            $t->timestamps();
        });
        config(['webpush.public_key' => null]);
        $user = $this->user();
        $other = $this->user();
        Notification::withoutEvents(fn () => app(NotificationService::class)->send(
            $user->id, 'invoice_received', 'New invoice', ['id' => 'invoice'], [$user->id, $other->id]));
        $recipient = NotificationRecipient::where('user_id', $user->id)->sole();
        $this->actingAs($user)->patchJson('/admin/notifications/'.$recipient->id.'/read')->assertOk()->assertExactJson(['success' => true]);
        $this->assertNotNull($recipient->fresh()->read_at);
        $this->assertNull(NotificationRecipient::where('user_id', $other->id)->sole()->read_at);
    }

    public function test_read_all_updates_only_authenticated_users_unread_notifications(): void
    {
        $this->patchJson('/admin/notifications/read-all')->assertUnauthorized();
        config(['webpush.public_key' => null]);
        $user = $this->user();
        $other = $this->user();
        Notification::withoutEvents(fn () => app(NotificationService::class)->send(
            $user->id, 'invoice_received', 'New invoice', [], [$user->id, $other->id]));
        $read = Notification::withoutEvents(fn () => app(NotificationService::class)->send(
            $user->id, 'invoice_received', 'Already read', [], [$user->id]));
        $readAt = now()->subDay()->format('Y-m-d H:i:s');
        DB::table('notification_recipients')->where('notification_id', $read->id)->update(['read_at' => $readAt]);
        $this->actingAs($user)->patchJson('/admin/notifications/read-all', ['user_id' => $other->id])
            ->assertOk()->assertJson(['success' => true, 'updated' => 1]);
        $this->assertSame(0, NotificationRecipient::where('user_id', $user->id)->whereNull('read_at')->count());
        $this->assertNull(NotificationRecipient::where('user_id', $other->id)->sole()->read_at);
        $this->assertSame($readAt, DB::table('notification_recipients')->where('notification_id', $read->id)->value('read_at'));
        $this->patchJson('/admin/notifications/read-all')->assertOk()->assertJsonPath('updated', 0);
    }

    public function test_enable_prompt_is_in_the_notice_and_profile_only_has_management_controls(): void
    {
        $html = Blade::render('<x-push-notifications :notice="true" />');
        $this->assertStringContainsString('Turn on alerts', $html);
        $this->assertStringContainsString('Remind me later', $html);
        $this->assertStringNotContainsString('private', $html);
        $profile = Blade::render('<x-push-notifications />');
        $this->assertStringNotContainsString('Enable notifications', $profile);
        $this->assertStringContainsString('Disable notifications', $profile);
        $this->assertStringContainsString('Send test notification', $profile);
    }

    public function test_test_notifications_are_queued_only_for_this_users_device(): void
    {
        Bus::fake();
        $this->actingAs($this->user())->postJson('/push-subscriptions', $this->payload())->assertOk();
        $this->postJson('/push-subscriptions/test', $this->payload())->assertOk()->assertJson(['queued' => true]);
        Bus::assertDispatched(SendNotificationPush::class, fn ($job) => $job->notificationId === null
            && $job->subscriptionId === PushSubscription::first()->id);
    }

    public function test_advance_payment_notice_is_a_reminder_card(): void
    {
        $html = Blade::render('<x-ui.advance-payment-notice :expires-at="$date" invoice-id="invoice" />',
            ['date' => \Carbon\Carbon::parse('2026-12-01')]);
        $this->assertStringContainsString('01/12/2026', $html);
        $this->assertStringNotContainsString('class="fixed', $html);
        $this->assertStringContainsString('Make Advance Payment', $html);
    }

    public function test_expired_subscriptions_are_removed_after_provider_rejection(): void
    {
        $this->actingAs($this->user())->postJson('/push-subscriptions', $this->payload())->assertOk();
        $subscription = PushSubscription::first();
        $report = new \Minishlink\WebPush\MessageSentReport(
            new \GuzzleHttp\Psr7\Request('POST', $subscription->endpoint), new \GuzzleHttp\Psr7\Response(410), false);
        $client = \Mockery::mock(\Minishlink\WebPush\WebPush::class);
        $client->shouldReceive('sendOneNotification')->once()->andReturn($report);
        /** @var WebPushService&\Mockery\MockInterface $service */
        $service = \Mockery::mock(WebPushService::class)->makePartial()->shouldAllowMockingProtectedMethods();
        $service->shouldReceive('client')->once()->andReturn($client);
        $this->assertFalse($service->sendToSubscription($subscription));
        $this->assertDatabaseCount('push_subscriptions', 0);
    }
}
