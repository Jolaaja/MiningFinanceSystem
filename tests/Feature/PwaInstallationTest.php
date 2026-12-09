<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PwaInstallationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_login_page_offers_installation_controls(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('manifest.webmanifest')
            ->assertSee('data-pwa-install', false)
            ->assertSee('Install aplikasi');

        $finance = User::factory()->create(['role' => 'finance']);

        foreach ([
            route('dashboard'),
            route('work-logs.index'),
            route('deliveries.index'),
        ] as $url) {
            $this->actingAs($finance)
                ->get($url)
                ->assertOk()
                ->assertDontSee('data-pwa-install', false)
                ->assertDontSee('Install aplikasi');
        }
    }
}
