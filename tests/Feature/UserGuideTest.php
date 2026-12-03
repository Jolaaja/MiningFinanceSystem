<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_users_see_instructions_for_their_role(): void
    {
        $roleGuides = [
            'operator' => ['Operator lapangan', 'Catat aktivitas alat', route('work-logs.create')],
            'finance' => ['Keuangan', 'Kelola Dana Operasional', route('fund-requests.index')],
            'owner' => ['Pemilik', 'Bandingkan laporan usaha', route('reports.index')],
            'admin' => ['Administrator', 'Buat akun staf', route('users.index')],
        ];

        foreach ($roleGuides as $role => [$roleLabel, $stepTitle, $destination]) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get(route('user-guide.index'))
                ->assertOk()
                ->assertSee($roleLabel)
                ->assertSee($stepTitle)
                ->assertSee($destination)
                ->assertSee('Langkah singkat sesuai peran Anda');
        }
    }

    public function test_unauthenticated_users_are_redirected_to_login(): void
    {
        $this->get(route('user-guide.index'))
            ->assertRedirect(route('login'));
    }
}
