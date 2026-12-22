<?php

namespace Tests\Feature;

use Anysio\Chatbot\Contracts\Embedder;
use Anysio\Chatbot\Models\Document;
use App\Chatbot\{ChatbotAllowance, ChatbotTools, TenantWhatsAppUsers};
use App\Chatbot\Tools\{ChatbotRecords, EndingLeasesTool, FindLeaseTool, InvoiceVoidCheckTool, LeaseBalanceTool, UnpaidInvoicesTool, VacantPlacesTool};
use App\Models\{HandbookChapter, Property, User};
use App\Services\HandbookService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The chatbot's PMS side: its record lookups only ever show what the signed-in user may see,
 * the handbook is synced into the knowledge base when a chapter changes, and WhatsApp finds
 * tenants by phone.
 */
class ChatbotIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        config(['chatbot.system' => 'pms']);

        Schema::create('users', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('name')->nullable(); $table->string('email')->nullable();
            $table->string('password')->nullable(); $table->string('role'); $table->text('account_permissions')->nullable();
            $table->timestamp('email_verified_at')->nullable(); $table->rememberToken(); $table->timestamps();
        });
        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('user_id'); $table->string('key'); $table->json('value')->nullable();
            $table->boolean('is_active')->default(true); $table->timestamps();
        });
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->string('event');
            $table->string('auditable_type'); $table->string('auditable_id')->nullable(); $table->longText('old_values')->nullable();
            $table->longText('new_values')->nullable(); $table->string('ip_address')->nullable(); $table->text('user_agent')->nullable();
            $table->timestamps();
        });
        Schema::create('owners', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->string('agent_id')->nullable(); $table->timestamps();
        });
        Schema::create('tenants', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('user_id')->nullable(); $table->string('phone')->nullable(); $table->string('created_by')->nullable();
            $table->softDeletes(); $table->timestamps();
        });
        Schema::create('properties', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('name'); $table->string('address')->nullable(); $table->string('status')->default('Occupied'); $table->string('owner_id')->nullable(); $table->string('created_by')->nullable(); $table->timestamps();
        });
        Schema::create('units', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('unit_no'); $table->string('property_id')->nullable(); $table->string('created_by')->nullable(); $table->string('address')->nullable(); $table->string('status')->default('Occupied'); $table->string('owner_id')->nullable(); $table->timestamps();
        });
        Schema::create('rooms', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('room_no'); $table->string('unit_id')->nullable(); $table->string('status')->default('Occupied'); $table->timestamps();
        });
        Schema::create('leases', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('tenant_id')->nullable(); $table->string('leasable_type')->nullable();
            $table->string('leasable_id')->nullable(); $table->string('status')->default('New'); $table->boolean('is_current')->default(true);
            $table->date('start_date')->nullable(); $table->date('end_date')->nullable(); $table->string('parent_lease_id')->nullable();
            $table->string('owner_id')->nullable(); $table->timestamps();
        });
        Schema::create('invoices', function (Blueprint $table) {
            $table->string('id')->primary(); $table->string('lease_id')->nullable(); $table->string('invoice_no'); $table->string('status');
            $table->string('type')->nullable(); $table->date('due_date')->nullable(); $table->integer('total_amount')->default(0);
            $table->integer('amount_paid')->default(0); $table->integer('amount_balance')->default(0); $table->string('user_id')->nullable();
            $table->string('context')->nullable(); $table->nullableMorphs('billable'); $table->softDeletes(); $table->timestamps();
        });
        (require database_path('migrations/2026_12_05_000001_create_handbook_tables.php'))->up();
        foreach (glob(base_path('vendor/anysio/chatbot/database/migrations/*.php')) as $migration) {
            (require $migration)->up();
        }

        foreach (['admin' => 'admin', 'ali' => 'tenant', 'siti' => 'tenant', 'owner' => 'owner'] as $id => $role) {
            DB::table('users')->insert(['id' => $id, 'name' => ucfirst($id).' Tan', 'role' => $role, 'email_verified_at' => now()]);
        }
        DB::table('properties')->insert([['id' => 'p1', 'name' => 'Sunrise Court'], ['id' => 'p2', 'name' => 'Palm Villa']]);
        DB::table('tenants')->insert([['id' => 't-ali', 'user_id' => 'ali', 'phone' => '012-345 6789'], ['id' => 't-siti', 'user_id' => 'siti', 'phone' => '+60 19 888 7777']]);
        $this->lease('lease-ali', 't-ali', 'p1');
        $this->lease('lease-siti', 't-siti', 'p2');
        DB::table('invoices')->insert([
            ['id' => 'inv-ali', 'lease_id' => 'lease-ali', 'invoice_no' => 'INV00011', 'status' => 'unpaid', 'total_amount' => 71600, 'amount_balance' => 71600, 'created_at' => now()],
            ['id' => 'inv-siti', 'lease_id' => 'lease-siti', 'invoice_no' => 'INV00022', 'status' => 'unpaid', 'total_amount' => 50000, 'amount_balance' => 50000, 'created_at' => now()],
        ]);
        HandbookService::flush();
    }

    private function lease(string $id, string $tenant, string $property, string $start = '2026-01-01'): void
    {
        DB::table('leases')->insert(['id' => $id, 'tenant_id' => $tenant, 'leasable_type' => Property::class, 'leasable_id' => $property,
            'start_date' => $start, 'end_date' => '2026-12-31', 'created_at' => now()]);
    }

    private function as(string $id): static
    {
        $this->actingAs(User::findOrFail($id));

        return $this;
    }

    private function run_(string $tool, array $input, array $context = []): array|string
    {
        return app($tool)->run($input, $context);
    }

    public function test_a_tenant_finds_only_their_own_lease(): void
    {
        $this->as('ali');

        $this->assertSame('lease-ali', $this->run_(FindLeaseTool::class, ['query' => 'sunrise'])['matches'][0]['lease_id']);
        $this->assertSame('lease-ali', $this->run_(FindLeaseTool::class, ['query' => 'INV00011'])['matches'][0]['lease_id']);
        $this->assertSame('No lease this user may see matches "palm".', $this->run_(FindLeaseTool::class, ['query' => 'palm']));
        $this->assertSame('No lease this user may see matches "siti".', $this->run_(FindLeaseTool::class, ['query' => 'siti']));
        $this->assertSame('No lease this user may see matches "inv00022".', $this->run_(FindLeaseTool::class, ['query' => 'INV00022']));
    }

    public function test_a_tenant_cannot_read_another_tenants_balance_or_invoice(): void
    {
        $this->as('ali');

        $this->assertSame(ChatbotRecords::DENIED, $this->run_(LeaseBalanceTool::class, ['lease_id' => 'lease-siti']));
        $this->assertSame(ChatbotRecords::DENIED, $this->run_(LeaseBalanceTool::class, [], ['lease_id' => 'lease-siti']), 'the page context is only a hint');
        $this->assertSame(ChatbotRecords::DENIED, $this->run_(InvoiceVoidCheckTool::class, ['invoice_no' => 'INV00022']));

        $own = $this->run_(LeaseBalanceTool::class, ['lease_id' => 'lease-ali']);
        $this->assertSame('RM 716.00', $own['total_owed']);
        $this->assertSame('INV00011', $own['open_invoices'][0]['invoice_no']);
    }

    public function test_an_owner_sees_no_lease_through_the_chatbot(): void
    {
        $this->as('owner');

        foreach ([LeaseBalanceTool::class => ['lease_id' => 'lease-ali'], FindLeaseTool::class => ['query' => 'sunrise'], InvoiceVoidCheckTool::class => ['invoice_no' => 'INV00011'],
            UnpaidInvoicesTool::class => [], EndingLeasesTool::class => [], VacantPlacesTool::class => []] as $tool => $input) {
            $this->assertStringContainsString('My Properties', $this->run_($tool, $input), 'their own pages show it');
        }
    }

    public function test_a_name_written_almost_right_is_asked_about_and_not_taken_for_granted(): void
    {
        $this->as('admin');
        foreach (['alli tan', 'Sunrize'] as $query) {
            $this->assertStringContainsString('Written almost the same: ', $this->run_(FindLeaseTool::class, ['query' => $query]));
        }
        $this->assertStringNotContainsString('almost', $this->run_(FindLeaseTool::class, ['query' => 'Kumar']));

        DB::table('users')->where('id', 'siti')->update(['name' => 'Siti a/p Raju']);
        DB::table('properties')->where('id', 'p2')->update(['name' => 'L-5']);
        foreach (['siti raju', 'L5', 'l 5'] as $query) {
            $this->assertSame(['lease-siti'], array_column($this->run_(FindLeaseTool::class, ['query' => $query])['matches'], 'lease_id'), $query);
        }

        $this->as('ali');
        $this->assertStringNotContainsString('Siti', $this->run_(FindLeaseTool::class, ['query' => 'sitti']), 'no hint that another tenant exists');
    }

    public function test_the_right_to_see_invoices_is_enough_for_who_owes_and_missing_rights_are_said(): void
    {
        foreach (['billing' => ['invoice.tab'], 'front-desk' => ['leases.show']] as $id => $permissions) {
            DB::table('users')->insert(['id' => $id, 'name' => $id, 'role' => 'agentAdmin', 'account_permissions' => json_encode($permissions), 'email_verified_at' => now()]);
        }
        DB::table('tenants')->where('id', 't-ali')->update(['created_by' => 'billing']);

        $this->as('billing');
        $this->assertSame(['Ali Tan'], array_column($this->run_(UnpaidInvoicesTool::class, [])['shown'], 'tenant'), 'as on the invoice list');
        $this->assertSame(ChatbotRecords::NO_LEASE_ACCESS, $this->run_(EndingLeasesTool::class, []), 'not: no lease ends');

        $this->as('front-desk');
        $this->assertSame(ChatbotRecords::NO_INVOICE_ACCESS, $this->run_(UnpaidInvoicesTool::class, []));
        $this->assertSame(0, $this->run_(EndingLeasesTool::class, [])['leases_ending'], 'may see leases, has none');
    }

    public function test_who_owes_money_is_counted_over_all_leases_the_user_may_see_and_shown_as_cards(): void
    {
        $this->travelTo('2026-12-23');
        DB::table('invoices')->where('id', 'inv-ali')->update(['due_date' => '2026-12-08', 'type' => 'rent']);
        DB::table('invoices')->where('id', 'inv-siti')->update(['due_date' => '2027-01-07', 'type' => 'rent']);
        DB::table('invoices')->insert(['id' => 'inv-paid', 'lease_id' => 'lease-ali', 'invoice_no' => 'INV00033', 'status' => 'paid', 'total_amount' => 900, 'due_date' => '2026-12-01']);
        $this->as('admin');

        $all = $this->run_(UnpaidInvoicesTool::class, []);
        $this->assertSame([2, 2, 'RM 1,216.00'], [$all['open_invoices'], $all['tenants'], $all['total_owed']]);
        $this->assertSame(['INV00011', 'INV00022'], array_column($all['shown'], 'invoice_no'), 'the longest due first');
        $this->assertSame(1, $this->run_(UnpaidInvoicesTool::class, ['late_only' => true])['open_invoices']);
        $this->assertStringStartsWith('No open invoice of type water', $this->run_(UnpaidInvoicesTool::class, ['type' => 'water']));

        [$late, $due] = app(UnpaidInvoicesTool::class)->cards($all);
        $this->assertSame(['Ali Tan', 'RM 716.00', '15 days late', true, '/admin/invoices?search=INV00011'], [$late['title'], $late['value'], $late['note'], $late['alert'], $late['url']]);
        $this->assertSame(['Due 7 Jan 2027', false], [$due['note'], $due['alert']]);
        $this->assertSame('15 days late', app(LeaseBalanceTool::class)->cards($this->run_(LeaseBalanceTool::class, ['lease_id' => 'lease-ali']))[0]['note']);

        // A tenant: only their own, and the button goes to their own page.
        $own = $this->as('ali')->run_(UnpaidInvoicesTool::class, []);
        $this->assertSame(['INV00011'], array_column($own['shown'], 'invoice_no'));
        $this->assertSame(route('tenants.invoices.index', absolute: false), app(UnpaidInvoicesTool::class)->cards($own)[0]['url']);
    }

    public function test_leases_that_end_soon_leave_out_those_that_are_over(): void
    {
        $this->travelTo('2026-12-23');
        $this->lease('lease-later', 't-siti', 'p2');
        DB::table('leases')->where('id', 'lease-later')->update(['end_date' => '2027-06-30']);
        foreach (['Cancelled' => true, 'Check Out' => true, 'New' => false] as $status => $current) {
            $this->lease('lease-'.$status, 't-siti', 'p2');
            DB::table('leases')->where('id', 'lease-'.$status)->update(['status' => $status, 'is_current' => $current]);
        }
        $this->lease('lease-passed', 't-siti', 'p2');
        DB::table('leases')->where('id', 'lease-passed')->update(['end_date' => '2026-12-20']);
        $this->as('admin');

        $soon = $this->run_(EndingLeasesTool::class, []);
        $this->assertEqualsCanonicalizing(['lease-ali', 'lease-siti'], array_column($soon['shown'], 'lease_id'));
        $this->assertSame([2, 1], [$soon['leases_ending'], $soon['end_date_passed_but_not_renewed_or_checked_out']]);
        $card = app(EndingLeasesTool::class)->cards($soon)[0];
        $this->assertSame(['31 Dec 2026', '8 days left', true, '/admin/leases/'.$soon['shown'][0]['lease_id']], [$card['value'], $card['note'], $card['alert'], $card['url']]);

        $passed = $this->run_(EndingLeasesTool::class, ['overdue_only' => true]);
        $this->assertSame(['lease-passed'], array_column($passed['shown'], 'lease_id'));
        $this->assertSame('Ended 3 days ago', app(EndingLeasesTool::class)->cards($passed)[0]['note']);

        $june = $this->run_(EndingLeasesTool::class, ['from' => '2027-06-01', 'to' => '2027-06-30']);
        $this->assertSame(['lease-later'], array_column($june['shown'], 'lease_id'));
        $this->assertSame('Give the dates as YYYY-MM-DD.', $this->run_(EndingLeasesTool::class, ['from' => 'next month']));

        $this->as('ali');
        $this->assertSame(['lease-ali'], array_column($this->run_(EndingLeasesTool::class, [])['shown'], 'lease_id'));
    }

    public function test_opening_the_chat_lists_what_needs_staff_today(): void
    {
        $this->travelTo('2026-12-23');
        DB::table('invoices')->where('id', 'inv-ali')->update(['due_date' => '2026-12-08']);
        DB::table('invoices')->where('id', 'inv-siti')->update(['due_date' => '2027-01-07']);
        $this->lease('lease-passed', 't-siti', 'p2');
        DB::table('leases')->where('id', 'lease-passed')->update(['end_date' => '2026-12-20']);
        $today = fn () => $this->getJson(route('chatbot.today'))->assertOk()->json('items');

        [$late, $ended, $ending] = $this->as('admin')->getJson(route('chatbot.today'))->assertOk()->json('items');
        $this->assertSame(['1 invoice is late', 'Longest: 15 days', 'RM 716.00', true], [$late['title'], $late['note'], $late['value'], $late['alert']]);
        $this->assertSame(['/admin/invoices?search=INV00011'], array_column($late['cards'], 'url'));
        $this->assertSame(['1 lease has ended', ['/admin/leases/lease-passed']], [$ended['title'], array_column($ended['cards'], 'url')]);
        $this->assertSame(['2 leases end in the next 60 days', 'First: 31 Dec 2026', false], [$ending['title'], $ending['note'], $ending['alert']]);
        $this->assertCount(2, $ending['cards']);
        $this->assertSame(0, DB::table('chatbot_conversations')->count(), 'no question was asked');

        // A lookup that is off is left out, and the list has its own switch.
        app(ChatbotTools::class)->switch('unpaid_invoices', false);
        $this->assertSame(['1 lease has ended', '2 leases end in the next 60 days'], array_column($today(), 'title'));
        app(ChatbotTools::class)->switch(ChatbotTools::TODAY, false);
        $this->assertSame([], $today());
        app(ChatbotTools::class)->switch(ChatbotTools::TODAY, true);

        // Not for tenants and owners, and not on Basic.
        $this->as('ali');
        $this->assertSame([], $today());
        $this->as('owner');
        $this->assertSame([], $today());
        DB::table('users')->insert(['id' => 'agent', 'name' => 'Agent', 'role' => 'agentAdmin', 'account_permissions' => json_encode(['leases.show', 'invoice.tab']), 'email_verified_at' => now()]);
        DB::table('tenants')->where('id', 't-siti')->update(['created_by' => 'agent']);
        $this->as('agent');
        $this->assertSame([], $today());
        app(ChatbotAllowance::class)->setPlan('agent', ChatbotAllowance::AGENT);
        app(ChatbotTools::class)->switch('unpaid_invoices', true);
        $this->assertSame(['1 lease has ended', '1 lease ends in the next 60 days'], array_column($today(), 'title'), 'only its own tenants, who are not late');
    }

    public function test_vacant_places_are_counted_once_and_only_in_the_own_account(): void
    {
        foreach (['agent' => ['property.tab', 'room.show'], 'other' => ['property.tab'], 'no-access' => []] as $id => $permissions) {
            DB::table('users')->insert(['id' => $id, 'name' => $id, 'role' => 'agentAdmin', 'account_permissions' => json_encode($permissions), 'email_verified_at' => now()]);
        }
        DB::table('owners')->insert(['id' => 'o1', 'user_id' => 'owner', 'agent_id' => 'agent']);
        DB::table('properties')->insert([
            ['id' => 'p3', 'name' => 'Garden', 'status' => 'Vacant', 'owner_id' => 'owner', 'created_by' => 'agent'],
            ['id' => 'p4', 'name' => 'Bungalow', 'status' => 'Vacant', 'owner_id' => 'owner', 'created_by' => 'agent'],
        ]);
        DB::table('units')->insert([
            ['id' => 'u1', 'unit_no' => 'G-1', 'property_id' => 'p3', 'status' => 'Vacant', 'owner_id' => 'owner'],
            ['id' => 'u2', 'unit_no' => 'G-2', 'property_id' => 'p3', 'status' => 'vacant', 'owner_id' => 'owner'],
            ['id' => 'u3', 'unit_no' => 'G-3', 'property_id' => 'p3', 'status' => 'Maintenance', 'owner_id' => 'owner'],
        ]);
        DB::table('rooms')->insert([['id' => 'r1', 'room_no' => 'R1', 'unit_id' => 'u1', 'status' => 'Vacant'], ['id' => 'r2', 'room_no' => 'R2', 'unit_id' => 'u1', 'status' => 'Occupied']]);

        $this->as('agent');
        $vacant = $this->run_(VacantPlacesTool::class, []);
        $this->assertSame([1, 1, 1], [$vacant['vacant_rooms'], $vacant['vacant_units_without_rooms'], $vacant['vacant_properties_without_units']]);
        $this->assertSame(['R1', 'G-2', 'Bungalow'], array_column($vacant['shown'], 'name'), 'G-1 is only there through its room');
        $this->assertSame(['Garden, G-1', '/admin/rooms/r1'], [app(VacantPlacesTool::class)->cards($vacant)[0]['subtitle'], app(VacantPlacesTool::class)->cards($vacant)[0]['url']]);
        $this->assertNull(app(VacantPlacesTool::class)->cards($vacant)[1]['url'], 'no button to a page this user may not open');
        $this->assertSame(['Bungalow'], array_column($this->run_(VacantPlacesTool::class, ['property' => 'bunga'])['shown'], 'name'));

        $this->as('other');
        $this->assertSame([], $this->run_(VacantPlacesTool::class, [])['shown']);
        foreach (['ali', 'owner', 'no-access'] as $user) {
            $this->as($user);
            $this->assertIsString($this->run_(VacantPlacesTool::class, []));
        }
    }

    public function test_nobody_signed_in_sees_nothing(): void
    {
        $this->assertSame(ChatbotRecords::DENIED, $this->run_(LeaseBalanceTool::class, ['lease_id' => 'lease-ali']));
    }

    public function test_finding_a_lease_is_not_limited_to_the_newest_500(): void
    {
        $this->as('admin');
        DB::table('properties')->insert(['id' => 'p-busy', 'name' => 'Busy Tower']);
        DB::table('tenants')->insert(['id' => 't-many', 'user_id' => 'siti', 'phone' => '0']);
        $rows = [];
        foreach (range(1, 520) as $i) {
            $rows[] = ['id' => 'lease-new-'.$i, 'tenant_id' => 't-many', 'leasable_type' => Property::class, 'leasable_id' => 'p-busy',
                'start_date' => '2026-06-01', 'end_date' => '2026-12-31', 'status' => 'New', 'is_current' => true];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('leases')->insert($chunk);
        }
        DB::table('leases')->where('id', 'lease-ali')->update(['start_date' => '2020-01-01']);

        $this->assertSame('lease-ali', $this->run_(FindLeaseTool::class, ['query' => 'sunrise'])['matches'][0]['lease_id']);
    }

    public function test_a_published_chapter_is_synced_with_its_link_and_removed_when_unpublished(): void
    {
        config(['chatbot.embeddings.api_key' => 'test-key']);
        $this->app->instance(Embedder::class, new class implements Embedder
        {
            public function embed(array $texts, string $type = 'document'): array
            {
                return array_map(fn ($text) => [1.0, (float) strlen($text)], $texts);
            }
        });

        $chapter = HandbookChapter::create([
            'book' => 'staff', 'slug' => 'void-an-invoice', 'title' => 'Void an invoice', 'area' => 'Billing', 'sort_order' => 1,
            'summary' => 'Cancel an invoice.', 'body' => 'Click **Void**.', 'status' => 'published', 'sections' => [], 'routes' => [],
        ]);
        $this->app->terminate();

        $document = Document::where('system', 'pms:staff')->where('source', 'handbook:staff/void-an-invoice')->firstOrFail();
        $this->assertSame('/handbook/staff/void-an-invoice', $document->metadata['url']);

        $chapter->update(['book' => 'management']);
        $this->app->terminate();
        $this->assertFalse(Document::where('system', 'pms:staff')->exists());
        $this->assertTrue(Document::where('system', 'pms:management')->where('source', 'handbook:management/void-an-invoice')->exists());

        $chapter->update(['status' => 'draft']);
        $this->app->terminate();
        $this->assertSame(0, Document::count());
    }

    public function test_without_an_embeddings_key_saving_a_chapter_calls_nothing(): void
    {
        config(['chatbot.embeddings.api_key' => null]);
        HandbookChapter::create([
            'book' => 'staff', 'slug' => 'x', 'title' => 'X', 'area' => 'A', 'sort_order' => 1,
            'summary' => '', 'body' => 'x', 'status' => 'published', 'sections' => [], 'routes' => [],
        ]);
        $this->app->terminate();

        $this->assertSame(0, Document::count());
    }

    public function test_whatsapp_finds_a_tenant_by_phone_in_any_format(): void
    {
        $resolver = new TenantWhatsAppUsers;

        $this->assertSame('ali', $resolver->user('60123456789')?->getAuthIdentifier());
        $this->assertSame('siti', $resolver->user('60198887777')?->getAuthIdentifier());
        $this->assertNull($resolver->user('60111111111'));

        // Ali's account is switched off on Chatbot Tools: no answer.
        $allowance = app(\App\Chatbot\ChatbotAllowance::class);
        $company = $allowance->companyOf(\App\Models\User::find('ali'));
        $allowance->setPlan($company, 'off');
        $this->assertNull($resolver->user('60123456789'));
        $allowance->setPlan($company, 'basic');
        $this->assertSame('ali', $resolver->user('60123456789')?->getAuthIdentifier());

        DB::table('tenants')->insert(['id' => 't-shared', 'user_id' => 'admin', 'phone' => '0123456789']);
        $this->assertNull($resolver->user('60123456789'), 'a number two users share answers no one');
    }

    public function test_renewed_terms_are_one_tenancy_but_two_tenants_are_a_choice(): void
    {
        $this->as('ali');
        DB::table('leases')->where('id', 'lease-ali')->update(['is_current' => false]);
        $this->lease('lease-ali-2', 't-ali', 'p1', '2027-01-01');

        $found = $this->run_(FindLeaseTool::class, ['query' => 'ali']);
        $this->assertCount(2, $found['matches']);
        $this->assertStringContainsString('one renewed tenancy', $found['note']);

        DB::table('leases')->where('id', 'lease-ali-2')->update(['leasable_id' => 'p2']);
        $this->assertArrayNotHasKey('note', $this->run_(FindLeaseTool::class, ['query' => 'ali']));
    }

    public function test_a_void_invoice_is_reported_as_done_without_steps(): void
    {
        $this->as('ali');
        DB::table('invoices')->where('id', 'inv-ali')->update(['status' => 'void']);

        $check = $this->run_(InvoiceVoidCheckTool::class, ['invoice_no' => 'INV00011']);
        $this->assertFalse($check['can_be_voided_now']);
        $this->assertCount(1, $check['blockers']);
        $this->assertArrayNotHasKey('balance', $check);
        $this->assertArrayNotHasKey('reason_rule', $check);
    }
}
