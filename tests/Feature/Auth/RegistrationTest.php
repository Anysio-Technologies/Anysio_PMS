<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        // Only agents and self-managing owners register, with a package code and the terms accepted.
        // The subscription is set up under the platform admin account.
        \App\Models\User::factory()->create(['role' => 'admin']);
        \App\Models\RefCodePackage::create([
            'ref_code' => 'STARTER', 'name' => 'Starter', 'price' => 0,
            'price_mode' => 'monthly', 'commission_rate' => 0, 'status' => 'active',
        ]);
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'role' => 'agent',
            'ref_code' => 'STARTER',
            'terms' => '1',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('login', absolute: false));
    }
}
