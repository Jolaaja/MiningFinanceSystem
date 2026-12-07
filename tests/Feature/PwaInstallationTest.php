<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaInstallationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_and_authenticated_pages_offer_installation_controls(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('manifest.webmanifest')
            ->assertSee('data-pwa-install', false)
            ->assertSee('Install aplikasi');

        $this->actingAs(User::factory()->create(['role' => 'finance']))
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('manifest.webmanifest')
            ->assertSee('data-pwa-install', false)
            ->assertSee('Install aplikasi');
    }
}
