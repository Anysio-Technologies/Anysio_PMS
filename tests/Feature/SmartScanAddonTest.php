<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\SubscriptionAddon;
use App\Models\User;
use App\Models\UserManagement;
use App\Services\InvoiceService;
use App\Services\PaymentProcessor;
use App\Services\SmartScan\SmartScan;
use App\Services\SmartScan\SmartScanAddon;
use App\Services\SubscriptionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Buying Smart Scan in PMS: invoice, switch on when paid, package + Smart Scan renewals, turning off. */
class SmartScanAddonTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $manager;
    private UserManagement $management;
    private SmartScanAddon $addons;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-20 10:00:00'));
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email' => 'admin@anysio.com']);
        $this->manager = User::factory()->create(['role' => User::ROLE_AGENT_ADMIN]);
        $package = $this->package('monthly', 19900);
        // Package period 15/12/2026 to 15/01/2027 (31 days).
        $this->management = UserManagement::create([
            'user_id' => $this->manager->id, 'package_id' => $package, 'role' => User::ROLE_AGENT_ADMIN,
            'subscription_status' => 'active', 'start_date' => '2026-12-15', 'end_date' => '2027-01-15',
            'extra_lease' => 0, 'tot_price' => 19900,
        ]);
        foreach (['invoice', 'receipt'] as $category) {
            DB::table('document_templates')->insert([
                'id' => (string) Str::ulid(), 'user_id' => $this->admin->id, 'category' => $category, 'title' => $category,
                'details' => '{}', 'html_template' => '<p></p>', 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->addons = app(SmartScanAddon::class);
        $this->addons->savePrice(4900);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function package(string $mode, int $price, int $commission = 0): string
    {
        $id = (string) Str::ulid();
        DB::table('ref_code_packages')->insert([
            'id' => $id, 'ref_code' => 'PKG-'.Str::random(6), 'name' => 'Pro', 'price_mode' => $mode,
            'price' => $price, 'commission_rate' => $commission, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function pay(Invoice $invoice): void
    {
        $this->actingAs($this->admin);
        app(PaymentProcessor::class)->process($invoice->fresh(), [
            'amount_paid' => $invoice->fresh()->amount_balance / 100, 'payment_method' => 'Bank Transfer',
            'payment_date' => today()->toDateString(), 'transaction_ref' => 'REF1',
        ], app(InvoiceService::class), issuer: $this->admin);
    }

    public function test_first_invoice_charges_the_days_left_until_the_package_renews(): void
    {
        $quote = $this->addons->quote($this->management);
        $this->assertTrue($quote['with_package']);
        $this->assertSame(26, $quote['days']);
        $this->assertSame(31, $quote['period_days']);
        $this->assertSame(4110, $quote['today']); // RM49.00 x 26 / 31 = RM41.10
        $this->assertSame(24800, $quote['monthly_total']);

        $invoice = $this->addons->purchase($this->manager, $this->manager);
        $this->assertSame(Invoice::CONTEXT_SUBSCRIPTION, $invoice->context);
        $this->assertSame(Invoice::TYPE_SMART_SCAN, $invoice->type);
        $this->assertSame(4110, $invoice->total_amount);
        $line = $invoice->items()->sole();
        $this->assertSame('2027-01-15', $line->paid_until->toDateString());
        $this->assertStringContainsString('20/12/2026 to 14/01/2027', $line->description);
        $this->assertFalse(SmartScan::enabledFor($this->manager));

        // Confirming again opens the same invoice.
        $this->assertSame($invoice->id, $this->addons->purchase($this->manager, $this->manager)->id);
        $this->assertSame(1, Invoice::where('type', Invoice::TYPE_SMART_SCAN)->count());
    }

    public function test_paying_switches_it_on_and_the_package_renewal_has_both_lines(): void
    {
        $invoice = $this->addons->purchase($this->manager, $this->manager);
        $this->pay($invoice);

        $addon = SubscriptionAddon::sole();
        $this->assertSame(SubscriptionAddon::STATUS_ACTIVE, $addon->status);
        $this->assertSame('2027-01-15', $addon->ends_on->toDateString());
        $this->assertTrue(SmartScan::enabledFor($this->manager));
        // Paying the add-on does not extend the package.
        $this->assertSame('2027-01-15', $this->management->fresh()->end_date->toDateString());

        Carbon::setTestNow(Carbon::parse('2027-01-14 10:00:00'));
        $renewal = app(SubscriptionService::class)->ensureRenewalInvoice($this->manager->fresh());
        $this->assertSame(Invoice::TYPE_SUBSCRIPTION, $renewal->type);
        $this->assertSame(24800, $renewal->total_amount);
        $this->assertEqualsCanonicalizing([19900, 4900], $renewal->items()->pluck('amount')->all());

        $this->pay($renewal);
        $end = $this->management->fresh()->end_date;
        $this->assertTrue($end->gt(Carbon::parse('2027-02-01')));
        $this->assertSame($end->toDateString(), $addon->fresh()->ends_on->toDateString());
    }

    public function test_turning_off_keeps_it_until_the_paid_period_ends_and_leaves_it_off_the_renewal(): void
    {
        $this->pay($this->addons->purchase($this->manager, $this->manager));
        $this->addons->cancel($this->manager);
        $this->assertTrue(SmartScan::enabledFor($this->manager));

        Carbon::setTestNow(Carbon::parse('2027-01-14 10:00:00'));
        $renewal = app(SubscriptionService::class)->ensureRenewalInvoice($this->manager->fresh());
        $this->assertSame(19900, $renewal->total_amount);

        $this->pay($renewal);
        Carbon::setTestNow(Carbon::parse('2027-01-16 10:00:00'));
        $this->assertFalse(SmartScan::enabledFor($this->manager));

        // It can be bought again later, at the price of that day.
        $this->addons->savePrice(5900);
        $again = $this->addons->purchase($this->manager, $this->manager);
        $this->assertSame(5900, SubscriptionAddon::sole()->monthly_price);
        $this->assertSame(Invoice::TYPE_SMART_SCAN, $again->type);
    }

    public function test_buying_while_the_renewal_is_open_adds_smart_scan_to_that_invoice(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-10 10:00:00'));
        $renewal = app(SubscriptionService::class)->ensureRenewalInvoice($this->manager->fresh());
        $invoice = $this->addons->purchase($this->manager, $this->manager);

        $this->assertSame($renewal->id, $invoice->id);
        // 5 of 31 days this month (RM7.90) + next month (RM49.00) on top of the package.
        $this->assertSame(19900 + 790 + 4900, $invoice->total_amount);
        $this->assertSame(3, $invoice->items()->count());

        $this->pay($invoice);
        $this->assertSame($this->management->fresh()->end_date->toDateString(), SubscriptionAddon::sole()->ends_on->toDateString());
        $this->assertTrue(SmartScan::enabledFor($this->manager));
    }

    public function test_yearly_package_bills_smart_scan_monthly_on_its_own_invoice(): void
    {
        $this->management->update(['package_id' => $this->package('yearly', 199000), 'end_date' => '2027-12-15']);
        $invoice = $this->addons->purchase($this->manager, $this->manager);
        $this->assertSame(4900, $invoice->total_amount);
        $this->pay($invoice);
        $this->assertSame('2027-01-20', SubscriptionAddon::sole()->ends_on->toDateString());

        Carbon::setTestNow(Carbon::parse('2027-01-18 10:00:00'));
        app(SubscriptionService::class)->ensureRenewalInvoice($this->manager->fresh());
        $next = Invoice::where('type', Invoice::TYPE_SMART_SCAN)->latest('created_at')->latest('id')->firstOrFail();
        $this->assertNotSame($invoice->id, $next->id);
        $this->assertSame(4900, $next->total_amount);
        $this->assertSame('2027-02-20', $next->items()->sole()->paid_until->toDateString());
    }

    public function test_with_hub_sign_in_smart_scan_is_still_bought_in_pms_on_its_own_monthly_invoice(): void
    {
        config(['hub.driver' => 'hub']);
        $this->assertSame('buy', $this->addons->offer($this->manager, $this->manager)['state']);
        $invoice = $this->addons->purchase($this->manager, $this->manager);
        $this->assertSame(Invoice::TYPE_SMART_SCAN, $invoice->type);
        $this->assertSame(4900, $invoice->total_amount);
        $this->assertSame('pay', $this->addons->offer($this->manager, $this->manager)['state']);
        $this->pay($invoice);
        $this->assertSame('on', $this->addons->offer($this->manager, $this->manager)['state']);

        Carbon::setTestNow(Carbon::parse('2027-01-18 10:00:00'));
        app(SubscriptionService::class)->ensureRenewalInvoice($this->manager->fresh());
        $this->assertSame(2, Invoice::where('type', Invoice::TYPE_SMART_SCAN)->count());
    }

    public function test_only_the_account_admin_can_buy_and_a_price_must_be_set(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_STAFF]);
        $this->assertSame('Ask your account owner to add Smart Scan.', $this->addons->blocker($staff, $this->manager, $this->management));
        $this->assertSame('blocked', $this->addons->offer($staff, $this->manager)['state']);

        $this->addons->savePrice(4900);
        DB::table('settings')->where('key', SmartScanAddon::SETTING)->delete();
        $this->assertNull($this->addons->price());
        $this->expectException(ValidationException::class);
        $this->addons->purchase($this->manager, $this->manager);
    }

    public function test_pages_show_the_offer_and_confirming_needs_the_tick(): void
    {
        $this->withoutVite();
        $this->actingAs($this->manager)->get(route('smart-scan.add-on'))
            ->assertOk()->assertSee('RM 41.10')->assertSee('RM 248.00')->assertSee('Confirm and get invoice');
        $this->actingAs($this->manager)->post(route('smart-scan.add-on.store'))->assertSessionHas('error');
        $this->actingAs($this->manager)->post(route('smart-scan.add-on.store'), ['agree' => '1'])
            ->assertRedirect(route('smart-scan.add-on'))->assertSessionHas('success');
        $this->assertSame(1, Invoice::where('type', Invoice::TYPE_SMART_SCAN)->count());

        $tenant = User::factory()->create(['role' => User::ROLE_TENANT]);
        $this->actingAs($tenant)->get(route('smart-scan.add-on'))->assertForbidden();
        $this->actingAs($this->manager)->patch(route('smart-scan.price.update'), ['monthly_price' => '10'])->assertSessionHas('error');
    }
}
