<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\Gate as AuthorizationGate;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** Top bar Smart Scan button: advert for accounts without the add-on, a guide for accounts with it. */
class SmartScanNavButtonTest extends TestCase
{
    private function render(array $abilities, bool $enabled, ?array $offer = null): string
    {
        Gate::swap(new AuthorizationGate(app(), fn () => new User(['role' => 'staff'])));
        Gate::before(fn ($user, $ability) => in_array($ability, $abilities, true));

        return Blade::render('<x-smart-scan.nav-button :enabled="$enabled" :offer="$offer" />', compact('enabled', 'offer'));
    }

    private function quote(): array
    {
        return ['with_package' => true, 'today' => 4110, 'from' => Carbon::parse('2026-12-20'), 'until' => Carbon::parse('2027-01-15'),
            'days' => 26, 'period_days' => 31, 'monthly_price' => 4900, 'package_price' => 19900, 'monthly_total' => 24800];
    }

    public function test_tenants_owners_and_the_platform_admin_do_not_see_it(): void
    {
        $this->assertStringNotContainsString('smart-scan-info', $this->render(['is-tenant'], false));
        $this->assertStringNotContainsString('smart-scan-info', $this->render(['is-owner', 'owner-portal'], false));
        $this->assertStringNotContainsString('smart-scan-info', $this->render(['owner-admin', 'super-admin'], false));
    }

    public function test_an_account_without_the_add_on_sees_buy_now_and_a_confirmation_box(): void
    {
        $offer = ['state' => 'buy', 'message' => null, 'quote' => $this->quote(), 'invoice' => null, 'package_name' => 'Pro'];
        $html = $this->render(['owner-admin', 'utilities.enter readings'], false, $offer);

        $this->assertStringContainsString('Smart Scan add-on: see what it does', $html);
        $this->assertStringContainsString('Paid add-on', $html);
        $this->assertStringContainsString("\$dispatch('open-modal', 'smart-scan-buy')", $html);
        $this->assertStringContainsString('smart-scan-buy', $html);
        $this->assertStringContainsString('RM 41.10', $html);
        $this->assertStringContainsString(route('smart-scan.add-on.store'), $html);
        $this->assertStringNotContainsString('Open Water Reading Entry', $html);
    }

    public function test_staff_are_told_to_ask_the_account_owner_and_a_waiting_invoice_links_to_payment(): void
    {
        $html = $this->render(['is-staff'], false, ['state' => 'blocked', 'message' => 'Ask your account owner to add Smart Scan.', 'quote' => null, 'invoice' => null, 'package_name' => null]);
        $this->assertStringContainsString('Ask your account owner to add Smart Scan.', $html);
        $this->assertStringNotContainsString(route('smart-scan.add-on.store'), $html);

        $html = $this->render(['owner-admin'], false, ['state' => 'pay', 'message' => null, 'quote' => null, 'invoice' => null, 'package_name' => null]);
        $this->assertStringContainsString(route('smart-scan.add-on', ['pay' => 1]), $html);
    }

    public function test_an_account_with_the_add_on_gets_the_guide_and_a_link_to_readings_when_allowed(): void
    {
        $html = $this->render(['is-staff', 'utilities.enter readings'], true);
        $this->assertStringContainsString('On for your account', $html);
        $this->assertStringContainsString(route('admin.utilities.readings'), $html);
        $this->assertStringNotContainsString('Paid add-on', $html);

        $this->assertStringNotContainsString('Open Water Reading Entry', $this->render(['is-staff'], true));
    }
}
