<?php

namespace Tests\Feature;

use App\Models\{Invoice, PaymentReminder, Unit, User};
use App\Services\{NotificationService, PaymentReminderService};
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Tests\Support\NotificationSchema;
use Tests\TestCase;

class PaymentReminderTest extends TestCase
{
    private const SEND = 'invoice.send payment reminder';
    private const EDIT = 'invoice.edit reminder templates';
    // Pages opened by lease ID need a real ULID.
    private const LEASE = '01KBM000000000000000000TAN';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        foreach ([
            'users' => ['name', 'role', 'email', 'created_by', 'account_permissions', 'email_verified_at'],
            'owners' => ['user_id', 'agent_id'], 'tenants' => ['user_id', 'created_by', 'phone'],
            'properties' => ['owner_id', 'created_by', 'name'],
            'units' => ['owner_id', 'property_id', 'unit_no', 'created_by'],
            'rooms' => ['owner_id', 'unit_id', 'room_no', 'created_by'],
            'leases' => ['tenant_id', 'leasable_type', 'leasable_id', 'status', 'checked_out_at'],
            'invoices' => ['parent_id', 'lease_id', 'user_id', 'context', 'type', 'billable_type', 'billable_id', 'invoice_no', 'period', 'due_date', 'status', 'remarks'],
            'payments' => ['invoice_id', 'submitted_by', 'status'], 'refunds' => ['lease_id', 'status'],
            'user_management' => ['user_id', 'deleted_at'], 'staff' => ['user_id', 'user_mgnt_id'],
            'audit_logs' => ['user_id', 'event', 'auditable_type', 'auditable_id', 'old_values', 'new_values', 'ip_address', 'user_agent'],
        ] as $table => $columns) {
            Schema::create($table, function (Blueprint $t) use ($table, $columns) {
                $t->string('id')->primary(); $t->timestamps();
                foreach ($columns as $column) $t->text($column)->nullable();
                if ($table === 'invoices') {
                    $t->softDeletes();
                    foreach (['total_amount', 'amount_paid', 'amount_balance'] as $column) $t->bigInteger($column)->default(0);
                }
            });
        }
        NotificationSchema::create();
        (require database_path('migrations/2026_12_22_000001_create_payment_reminders_table.php'))->up();

        $grants = json_encode(['invoice.tab', self::SEND, self::EDIT]);
        DB::table('users')->insert([
            ['id' => 'agent', 'role' => 'agentAdmin', 'name' => 'Pearl Property', 'account_permissions' => $grants],
            ['id' => 'other-agent', 'role' => 'agentAdmin', 'name' => 'Other Agent', 'account_permissions' => $grants],
            ['id' => 'owner', 'role' => 'owner', 'name' => 'Olivia', 'account_permissions' => null],
            ['id' => 'other-owner', 'role' => 'owner', 'name' => 'Frank', 'account_permissions' => null],
        ]);
        DB::table('users')->update(['email_verified_at' => now()]);
        DB::table('owners')->insert([['id' => 'o1', 'user_id' => 'owner', 'agent_id' => 'agent'], ['id' => 'o2', 'user_id' => 'other-owner', 'agent_id' => 'other-agent']]);
        DB::table('properties')->insert([
            ['id' => 'p1', 'owner_id' => 'owner', 'created_by' => 'agent', 'name' => 'Sunrise'],
            ['id' => 'p2', 'owner_id' => 'other-owner', 'created_by' => 'other-agent', 'name' => 'Elsewhere'],
        ]);
        $this->travelTo(Carbon::parse('2026-12-22 09:00:00', config('app.timezone')));
        $this->lease('tan', 'Tan Wei Ming', 'A-1');
        $this->lease('aisyah', 'Nur Aisyah', 'A-2');
        $this->lease('foreign', 'Foreign Tenant', 'B-1', 'other-agent');
    }

    private function lease(string $id, string $tenant, string $unit, string $agent = 'agent'): void
    {
        $mine = $agent === 'agent';
        DB::table('users')->insert(['id' => "user-{$id}", 'role' => 'tenant', 'name' => $tenant, 'email_verified_at' => now()]);
        DB::table('tenants')->insert(['id' => "tenant-{$id}", 'user_id' => "user-{$id}", 'created_by' => $agent]);
        DB::table('units')->insert(['id' => "unit-{$id}", 'owner_id' => $mine ? 'owner' : 'other-owner', 'property_id' => $mine ? 'p1' : 'p2', 'unit_no' => $unit, 'created_by' => $agent]);
        DB::table('leases')->insert(['id' => $id, 'tenant_id' => "tenant-{$id}", 'leasable_type' => Unit::class, 'leasable_id' => "unit-{$id}", 'status' => 'Current']);
    }

    private function invoice(string $lease, string $no, string $due, int $balance, array $values = []): void
    {
        DB::table('invoices')->insert($values + ['id' => $no, 'lease_id' => $lease, 'context' => 'tenant', 'type' => 'rent', 'invoice_no' => $no,
            'due_date' => $due, 'status' => 'unpaid', 'total_amount' => $balance, 'amount_balance' => $balance]);
    }

    private function page(array $filters = []): array
    {
        return app(PaymentReminderService::class)->page('agent', 'agent', false, $filters);
    }

    private function as(string $id): static
    {
        return $this->actingAs(User::findOrFail($id));
    }

    private function payload(array $reminders, ?string $batch = null): array
    {
        return ['batch_id' => $batch ?? (string) Str::ulid(), 'reminders' => array_map(fn ($item) => $item + ['language' => 'en', 'message' => 'Please pay.'], $reminders)];
    }

    public function test_lists_overdue_leases_longest_first_with_stage_totals(): void
    {
        $this->invoice('aisyah', 'INV-1', '2026-12-10', 8640, ['type' => 'water']);
        $this->invoice('tan', 'INV-2', '2026-11-05', 160000);
        $this->invoice('tan', 'INV-3', '2026-12-05', 100000, ['status' => 'partial', 'total_amount' => 160000, 'amount_paid' => 60000]);
        // Not chased: due today, future, paid, void, a check-out charge taken from the deposit, and another account's tenant.
        $this->invoice('aisyah', 'TODAY', '2026-12-22', 100);
        $this->invoice('aisyah', 'FUTURE', '2027-01-05', 100);
        $this->invoice('aisyah', 'PAID', '2026-01-05', 0, ['status' => 'paid']);
        $this->invoice('aisyah', 'VOID', '2026-01-05', 100, ['status' => 'void']);
        $this->invoice('aisyah', 'CHECKOUT', '2026-01-05', 100, ['type' => 'checkout']);
        $this->invoice('foreign', 'FOREIGN', '2026-01-05', 100);

        ['rows' => $rows, 'summary' => $summary] = $this->page();

        $this->assertSame([['tan', 260000, 47, 'long'], ['aisyah', 8640, 12, 'late']],
            $rows->map(fn ($row) => [$row->lease_id, $row->balance, $row->days, $row->stage])->all());
        $this->assertSame(['tenants' => 2, 'balance' => 268640], $summary['all']);
        $this->assertSame(['tenants' => 0, 'balance' => 0], $summary['early']);
        $this->assertSame(['tenants' => 1, 'balance' => 8640], $summary['late']);
        $this->assertSame(['aisyah'], $this->page(['stage' => 'late'])['rows']->pluck('lease_id')->all());
        // Finding one invoice still shows everything that lease owes.
        $this->assertSame([260000], $this->page(['search' => 'INV-3'])['rows']->pluck('balance')->all());
        $this->assertSame(['aisyah'], $this->page(['search' => 'Aisyah'])['rows']->pluck('lease_id')->all());
        $this->assertCount(0, $this->page(['search' => 'Foreign'])['rows']);
    }

    public function test_stage_limits(): void
    {
        $service = app(PaymentReminderService::class);
        $this->assertSame(['early', 'early', 'late', 'late', 'long'], array_map($service->stage(...), [1, 7, 8, 30, 31]));
    }

    public function test_starts_unticked_when_there_is_a_reason_to_wait(): void
    {
        foreach (['paid-proof', 'refund', 'recent', 'old', 'off'] as $id) {
            $this->lease($id, $id, 'U-'.$id);
            $this->invoice($id, 'INV-'.$id, '2026-12-10', 1000);
        }
        DB::table('payments')->insert(['id' => 'pay', 'invoice_id' => 'INV-paid-proof', 'submitted_by' => 'user-paid-proof', 'status' => 'pending']);
        DB::table('refunds')->insert(['id' => 'ref', 'lease_id' => 'refund', 'status' => 'draft']);
        foreach (['recent' => 3, 'old' => 8] as $lease => $daysAgo) {
            $this->travel(-$daysAgo)->days();
            PaymentReminder::create(['batch_id' => (string) Str::ulid(), 'lease_id' => $lease, 'stage' => 'early', 'language' => 'zh',
                'days_overdue' => 1, 'amount' => 1000, 'invoice_ids' => ['INV-'.$lease], 'message' => 'Hi']);
            $this->travelTo(Carbon::parse('2026-12-22 09:00:00', config('app.timezone')));
        }
        DB::table('settings')->insert(['user_id' => 'user-off', 'key' => 'notification_preferences', 'value' => json_encode(['enabled' => false])]);

        $rows = $this->page()['rows']->keyBy('lease_id');

        $this->assertSame(['old'], $rows->where('preselected', true)->keys()->all());
        // The manager can still choose the others, except a tenant the reminder could never reach.
        $this->assertSame(['off'], $rows->where('can_remind', false)->keys()->all());
    }

    public function test_drafts_fill_in_the_numbers_and_keep_the_tenants_last_language(): void
    {
        $this->invoice('tan', 'INV-2', '2026-11-05', 160000);
        $this->invoice('tan', 'INV-3', '2026-12-05', 160000);
        $this->invoice('aisyah', 'INV-1', '2026-12-20', 8640);
        PaymentReminder::create(['batch_id' => (string) Str::ulid(), 'lease_id' => 'tan', 'stage' => 'early', 'language' => 'zh',
            'days_overdue' => 1, 'amount' => 1, 'invoice_ids' => [], 'message' => 'Hi']);

        $drafts = collect($this->as('agent')->postJson(route('admin.payment-reminders.drafts'), ['lease_ids' => ['tan', 'aisyah', 'foreign']])
            ->assertOk()->json('drafts'))->keyBy('lease_id');

        $this->assertSame(['tan', 'aisyah'], $drafts->keys()->all());
        $this->assertSame(['zh', 'en'], $drafts->pluck('language')->all());
        foreach (['en', 'zh', 'ms'] as $language) {
            foreach (['Tan Wei Ming', 'A-1', 'RM 3,200.00', '47', 'INV-2, INV-3', 'Pearl Property'] as $value) {
                $this->assertStringContainsString($value, $drafts['tan']['messages'][$language]);
            }
            $this->assertDoesNotMatchRegularExpression('/:[a-z]/', $drafts['tan']['messages'][$language]);
        }
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_sends_only_the_reviewed_message_to_that_tenant_and_records_it(): void
    {
        $this->invoice('tan', 'INV-2', '2026-11-05', 160000);
        $payload = $this->payload([['lease_id' => 'tan', 'balance' => 160000, 'language' => 'ms', 'message' => "Salam,\nSila bayar :amount."]]);

        $this->as('agent')->postJson(route('admin.payment-reminders.send'), $payload)->assertOk()->assertJson(['sent' => 1, 'skipped' => []]);

        $notification = DB::table('notifications')->first();
        $data = json_decode($notification->data, true);
        $this->assertSame(['payment_reminder', 'agent', 'Payment reminder: A-1'], [$notification->type, $notification->created_by, $notification->title]);
        // Exactly what the manager approved, never filled in again after the review.
        $this->assertSame("Salam,\nSila bayar :amount.", $data['details']);
        $this->assertSame(['user-tan'], DB::table('notification_recipients')->pluck('user_id')->all());
        $reminder = PaymentReminder::sole();
        $this->assertSame(['tan', 'agent', 'long', 'ms', 47, 160000, ['INV-2'], $notification->id], [$reminder->lease_id, $reminder->sent_by, $reminder->stage,
            $reminder->language, $reminder->days_overdue, $reminder->amount, $reminder->invoice_ids, $reminder->notification_id]);
        // No amount on a phone's lock screen.
        $push = app(NotificationService::class)->pushMessage(\App\Models\Notification::first());
        $this->assertStringNotContainsString('bayar', implode(' ', $push));

        $this->as('user-tan')->getJson(route('admin.notifications.index'))->assertOk()
            ->assertJsonPath('0.data.url', route('tenants.invoices.index', [], false));

        // The same press again (double click, retry) does not remind the tenant twice.
        $this->as('agent')->postJson(route('admin.payment-reminders.send'), $payload)->assertOk();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseCount('payment_reminders', 1);
    }

    public function test_skips_tenants_whose_situation_changed_without_stopping_the_others(): void
    {
        $this->invoice('tan', 'INV-2', '2026-11-05', 100000, ['status' => 'partial']);
        $this->invoice('aisyah', 'INV-1', '2026-12-10', 8640);
        $this->invoice('foreign', 'INV-9', '2026-12-10', 500);
        $this->lease('off', 'Off', 'A-9');
        $this->invoice('off', 'INV-8', '2026-12-10', 700);
        DB::table('settings')->insert(['user_id' => 'user-off', 'key' => 'notification_preferences', 'value' => json_encode(['enabled' => false])]);

        $response = $this->as('agent')->postJson(route('admin.payment-reminders.send'), $this->payload([
            ['lease_id' => 'tan', 'balance' => 160000], // paid part of it after the review opened
            ['lease_id' => 'foreign', 'balance' => 500],
            ['lease_id' => 'off', 'balance' => 700],
            ['lease_id' => 'aisyah', 'balance' => 8640],
        ]))->assertOk();

        $this->assertSame(1, $response->json('sent'));
        $this->assertSame(['Tan Wei Ming', 'A tenant', 'Off'], array_column($response->json('skipped'), 'tenant'));
        $this->assertSame(['aisyah'], PaymentReminder::pluck('lease_id')->all());
        $this->assertSame(['user-aisyah'], DB::table('notification_recipients')->pluck('user_id')->all());
    }

    public function test_whatsapp_opens_the_reviewed_message_and_sends_nothing(): void
    {
        $this->invoice('tan', 'INV-2', '2026-11-05', 160000);
        DB::table('tenants')->where('id', 'tenant-tan')->update(['phone' => '0123456789']);
        // No app: WhatsApp still reaches them.
        DB::table('settings')->insert(['user_id' => 'user-tan', 'key' => 'notification_preferences', 'value' => json_encode(['enabled' => false])]);
        $row = $this->page()['rows']->first();
        $this->assertSame([false, true, true], [$row->app, $row->can_remind, $row->preselected]);

        $batch = (string) Str::ulid();
        $open = fn (array $values = []) => $this->as('agent')->postJson(route('admin.payment-reminders.whatsapp'), $values
            + ['batch_id' => $batch, 'lease_id' => 'tan', 'language' => 'zh', 'balance' => 160000, 'message' => "陈先生 & Co\n请付款"]);

        $this->assertSame('https://wa.me/60123456789?text='.rawurlencode("陈先生 & Co\n请付款"), $open()->assertOk()->json('url'));
        $open(['message' => 'Edited'])->assertOk();
        $this->assertDatabaseCount('notifications', 0);
        $reminder = PaymentReminder::sole();
        $this->assertSame(['whatsapp', 'Edited', null, 'Opened in WhatsApp'], [$reminder->channel, $reminder->message, $reminder->notification_id, $reminder->channel_label]);

        $open(['balance' => 1])->assertUnprocessable()->assertJsonPath('message', 'WhatsApp was not opened: the amount owed changed, please review it again.');
        $open(['message' => ' '])->assertUnprocessable();
        DB::table('tenants')->where('id', 'tenant-tan')->update(['phone' => null]);
        $open(['batch_id' => (string) Str::ulid()])->assertUnprocessable();
        DB::table('users')->where('id', 'agent')->update(['account_permissions' => json_encode(['invoice.tab'])]);
        $open()->assertForbidden();
        $this->as('other-agent')->postJson(route('admin.payment-reminders.whatsapp'), ['batch_id' => $batch, 'lease_id' => 'tan', 'language' => 'zh', 'balance' => 160000, 'message' => 'x'])->assertUnprocessable();
        $this->assertDatabaseCount('payment_reminders', 1);
    }

    public function test_one_review_never_uses_both_channels_for_a_tenant(): void
    {
        $this->invoice('tan', 'INV-2', '2026-11-05', 160000);
        DB::table('tenants')->where('id', 'tenant-tan')->update(['phone' => '0123456789']);
        $payload = $this->payload([['lease_id' => 'tan', 'balance' => 160000]]);
        $this->as('agent')->postJson(route('admin.payment-reminders.send'), $payload)->assertOk();
        $this->as('agent')->postJson(route('admin.payment-reminders.whatsapp'), ['batch_id' => $payload['batch_id']] + $payload['reminders'][0])->assertUnprocessable();
        $this->assertSame('app', PaymentReminder::sole()->channel);
    }

    public function test_whatsapp_numbers_keep_their_country_code_and_unclear_ones_are_not_guessed(): void
    {
        $service = app(PaymentReminderService::class);
        foreach ([
            '012-345 6789' => '60123456789', '01112345678' => '601112345678', '60123456789' => '60123456789', '+60 12-345 6789' => '60123456789',
            '+65 9123 4567' => '6591234567', '6591234567' => '6591234567', '006591234567' => '6591234567', '6281234567890' => '6281234567890',
        ] as $phone => $number) {
            $this->assertSame(['number' => $number, 'shown' => '+'.$number], $service->whatsApp((string) $phone), (string) $phone);
        }
        // Could be Malaysian without the 0, or another country's: shown as saved.
        foreach (['123456789', '1123456789', '91234567'] as $phone) {
            $this->assertSame(['number' => null, 'shown' => $phone], $service->whatsApp($phone));
        }
        foreach (['12345', '', null] as $phone) $this->assertNull($service->whatsApp($phone));

        $this->invoice('tan', 'INV-2', '2026-11-05', 160000);
        DB::table('tenants')->where('id', 'tenant-tan')->update(['phone' => '123456789']);
        $draft = $this->as('agent')->postJson(route('admin.payment-reminders.drafts'), ['lease_ids' => ['tan']])->json('drafts.0');
        $this->assertSame(['number' => null, 'shown' => '123456789'], $draft['whatsapp']);
        $url = $this->as('agent')->postJson(route('admin.payment-reminders.whatsapp'), ['batch_id' => (string) Str::ulid(), 'lease_id' => 'tan',
            'language' => 'en', 'balance' => 160000, 'message' => 'Hi'])->assertOk()->json('url');
        $this->assertSame('https://wa.me/?text=Hi', $url);
    }

    public function test_an_empty_message_is_refused(): void
    {
        $this->invoice('tan', 'INV-2', '2026-11-05', 160000);
        $this->as('agent')->postJson(route('admin.payment-reminders.send'), $this->payload([['lease_id' => 'tan', 'balance' => 160000, 'message' => ' ']]))
            ->assertUnprocessable();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_permissions_and_account_isolation(): void
    {
        $this->lease(self::LEASE, 'Tan', 'A-3');
        $this->invoice(self::LEASE, 'INV-2', '2026-11-05', 160000);
        $send = $this->payload([['lease_id' => self::LEASE, 'balance' => 160000]]);
        // Seeing invoices is not enough to message tenants.
        DB::table('users')->where('id', 'agent')->update(['account_permissions' => json_encode(['invoice.tab'])]);
        $this->as('agent')->postJson(route('admin.payment-reminders.drafts'), ['lease_ids' => [self::LEASE]])->assertForbidden();
        $this->as('agent')->postJson(route('admin.payment-reminders.send'), $send)->assertForbidden();
        $this->as('agent')->put(route('admin.payment-reminders.templates'), [])->assertSessionHas('error', 'You have no permission.');
        $this->as('agent')->getJson(route('admin.payment-reminders.history', self::LEASE))->assertOk();
        foreach (['user-'.self::LEASE, 'owner'] as $portalUser) {
            $this->as($portalUser)->postJson(route('admin.payment-reminders.send'), $send)->assertForbidden();
            $this->as($portalUser)->getJson(route('admin.payment-reminders.history', self::LEASE))->assertForbidden();
        }
        $this->as('other-agent')->postJson(route('admin.payment-reminders.send'), $send)->assertOk()->assertJson(['sent' => 0]);
        $this->as('other-agent')->getJson(route('admin.payment-reminders.history', self::LEASE))->assertNotFound();
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_an_account_keeps_its_own_templates(): void
    {
        $this->invoice('tan', 'INV-2', '2026-12-20', 160000);
        $this->invoice('foreign', 'INV-9', '2026-12-20', 500);
        $templates = config('payment-reminders.templates');
        $templates['early']['ms'] = 'Hai :tenant, :amount, :place.';

        $this->as('agent')->put(route('admin.payment-reminders.templates'), ['default_language' => 'ms', 'templates' => $templates])->assertSessionHas('success');

        $draft = $this->as('agent')->postJson(route('admin.payment-reminders.drafts'), ['lease_ids' => ['tan']])->json('drafts.0');
        $this->assertSame(['ms', 'Hai Tan Wei Ming, RM 1,600.00, A-1.'], [$draft['language'], $draft['messages']['ms']]);
        $other = $this->as('other-agent')->postJson(route('admin.payment-reminders.drafts'), ['lease_ids' => ['foreign']])->json('drafts.0');
        $this->assertSame('en', $other['language']);
        $this->assertStringStartsWith('Salam Foreign Tenant', $other['messages']['ms']);

        $templates['early']['ms'] = '';
        $this->as('agent')->put(route('admin.payment-reminders.templates'), ['default_language' => 'ms', 'templates' => $templates])->assertSessionHasErrors('templates.early.ms');
    }

    public function test_a_template_with_a_wrong_or_missing_placeholder_is_refused_and_kept_on_screen(): void
    {
        $service = app(PaymentReminderService::class);
        foreach (config('payment-reminders.templates') as $stage => $languages) {
            foreach ($languages as $language => $text) $this->assertNull($service->placeholderProblem($text), "{$stage} {$language}");
        }
        foreach ([':amout for :place, :amount' => ':amout can', ':Amount for :place' => ':Amount can', ':tenants owe :amount for :place' => ':tenants can',
            ':place 欠 :amount，单号：invoices' => '：invoices can', 'You owe :amount' => ':place must stay', 'Please pay' => ':place and :amount must stay'] as $text => $problem) {
            $this->assertStringStartsWith($problem, (string) $service->placeholderProblem($text), $text);
        }
        $this->assertNull($service->placeholderProblem(':place欠:amount未付。时间：5点。https://example.test'));

        $templates = config('payment-reminders.templates');
        $templates['late']['zh'] = ':place 欠 :amout';
        $url = route('admin.payment-reminders.index');
        $this->as('agent')->from($url)->put(route('admin.payment-reminders.templates'), ['default_language' => 'zh', 'templates' => $templates])
            ->assertRedirect($url)->assertSessionHasErrors(['templates.late.zh' => '8 to 30 days, 中文: :amout can\'t be filled in. Use only :tenant, :place, :amount, :days, :invoices, :sender.']);
        $this->assertDatabaseCount('settings', 0);
        $this->bareLayout();
        $this->get($url)->assertOk()->assertSee('8 to 30 days, 中文: :amout')->assertSee('\u6b20 :amout', false);
    }

    public function test_only_people_allowed_to_can_change_the_accounts_wording(): void
    {
        DB::table('users')->where('id', 'agent')->update(['account_permissions' => json_encode(['invoice.tab', self::SEND])]);
        $this->as('agent')->put(route('admin.payment-reminders.templates'), ['default_language' => 'en', 'templates' => config('payment-reminders.templates')])
            ->assertSessionHas('error', 'You have no permission.');
        $this->assertDatabaseCount('settings', 0);
        $this->bareLayout();
        $this->as('agent')->get(route('admin.payment-reminders.index'))->assertOk()->assertSee('Review Reminders')->assertDontSee('Edit Templates');
    }

    /** The full app layout needs the whole schema. */
    private function bareLayout(): void
    {
        $layout = sys_get_temp_dir().'/payment-reminder-layout-'.getmypid();
        @mkdir($layout.'/layouts', 0777, true);
        file_put_contents($layout.'/layouts/app.blade.php', '{{ $slot }}');
        \Illuminate\Support\Facades\View::getFinder()->prependLocation($layout);
    }

    public function test_history_shows_what_is_still_owed(): void
    {
        $this->lease(self::LEASE, 'Tan', 'A-3');
        $this->invoice(self::LEASE, 'INV-2', '2026-11-05', 160000);
        $this->as('agent')->postJson(route('admin.payment-reminders.send'), $this->payload([['lease_id' => self::LEASE, 'balance' => 160000]]))->assertOk();
        $history = fn () => $this->as('agent')->getJson(route('admin.payment-reminders.history', self::LEASE))->json('reminders.0');

        $this->assertSame(['22/12/2026 09:00', 'Pearl Property', 'RM 1,600.00', 'RM 1,600.00'],
            [$history()['sent_at'], $history()['sent_by'], $history()['amount'], $history()['owing']]);
        Invoice::whereKey('INV-2')->toBase()->update(['status' => 'paid', 'amount_balance' => 0]);
        $this->assertNull($history()['owing']);
    }

    public function test_migration_gives_the_permission_to_accounts_that_see_invoices(): void
    {
        DB::table('users')->where('id', 'agent')->update(['account_permissions' => json_encode(['invoice.tab', 'invoice.void'])]);
        DB::table('users')->where('id', 'other-agent')->update(['account_permissions' => json_encode(['tenant.tab'])]);
        $migration = require database_path('migrations/2026_12_22_000001_create_payment_reminders_table.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['invoice.tab', 'invoice.void', self::SEND, self::EDIT], User::find('agent')->account_permissions);
        $this->assertSame(['tenant.tab'], User::find('other-agent')->account_permissions);
    }

    public function test_page_renders_the_list_and_hides_sending_without_the_permission(): void
    {
        $this->invoice('tan', 'INV-2', '2026-11-05', 160000);
        $this->bareLayout();

        $this->as('agent')->get(route('admin.payment-reminders.index'))->assertOk()
            ->assertSee('Tan Wei Ming')->assertSee('47 days')->assertSee('RM 1,600.00')->assertSee('due 05/11/2026')->assertSee('Review Reminders')->assertSee('Edit Templates');
        DB::table('users')->where('id', 'agent')->update(['account_permissions' => json_encode(['invoice.tab'])]);
        $this->as('agent')->get(route('admin.payment-reminders.index'))->assertOk()
            ->assertSee('Tan Wei Ming')->assertDontSee('Review Reminders')->assertDontSee('Edit Templates');
    }
}
