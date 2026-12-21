<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_home_url_goes_straight_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_login_keeps_pwa_support_without_showing_install_instructions(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('/manifest.webmanifest', false)
            ->assertSee('/pwa/install.js', false)
            ->assertSee('/pwa/navigation.js', false)
            ->assertSee('/pwa/navigation.css', false)
            ->assertSee('/pwa/icons/apple-touch-icon.png', false)
            ->assertDontSee('data-pwa-install-button', false)
            ->assertDontSee('Install Anysio');
    }
}
