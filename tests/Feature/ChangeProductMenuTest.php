<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** "Change Product" in the user menu, for people who can open more than one Anysio product. */
class ChangeProductMenuTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.driver' => 'hub', 'hub.url' => 'https://hub.test']);
    }

    private const PMS = ['key' => 'pms', 'name' => 'Anysio PMS', 'url' => 'https://pms.test/auth/hub/redirect', 'current' => true];

    private const SOCIAL = ['key' => 'social', 'name' => 'Anysio Social', 'url' => 'https://smm.test/auth/hub/redirect', 'current' => false];

    public function test_menu_lists_the_products_and_links_to_the_others(): void
    {
        $this->actingAs(User::factory()->create())->withSession(['hub.products' => ['at' => time(), 'list' => [self::PMS, self::SOCIAL]]])
            ->get('/profile')->assertOk()
            ->assertSee('Change Product')->assertSee('Anysio Social')
            ->assertSee('href="https://smm.test/auth/hub/redirect"', false)
            ->assertDontSee('href="https://pms.test/auth/hub/redirect"', false)
            ->assertSee('>PMS</span>', false);
    }

    public function test_a_session_from_before_sign_in_tracking_asks_the_hub_once(): void
    {
        Http::fake([
            'hub.test/oauth/token' => Http::response(['access_token' => 'client-token', 'expires_in' => 3600]),
            'hub.test/api/v1/accounts/*' => Http::response(['user' => ['id' => '01HUB'], 'products' => [self::PMS, self::SOCIAL, ['name' => 'Bad', 'url' => 'javascript:alert(1)']]]),
        ]);
        $user = User::factory()->create(['hub_user_id' => '01HUB0000000000000000000AA']);

        $this->actingAs($user)->get('/profile')->assertOk()->assertSee('Anysio Social')->assertDontSee('javascript:alert', false);
        $this->assertCount(2, session('hub.products.list'));
        $this->get('/profile')->assertOk()->assertSee('Anysio Social');
        Http::assertSentCount(2);

        $this->travel(11)->minutes();
        $this->get('/profile')->assertOk();
        Http::assertSentCount(3);
    }

    public function test_menu_hides_it_with_one_product_or_without_the_hub(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->withSession(['hub.products' => ['at' => time(), 'list' => [self::PMS]]])
            ->get('/profile')->assertOk()->assertDontSee('Change Product');

        config(['hub.driver' => 'local']);
        $this->actingAs($user)->withSession(['hub.products' => ['at' => time(), 'list' => [self::PMS, self::SOCIAL]]])
            ->get('/profile')->assertOk()->assertDontSee('Change Product');
    }
}
