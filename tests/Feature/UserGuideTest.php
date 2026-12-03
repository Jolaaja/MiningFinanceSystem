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

    public function test_operator_guide_explains_maintenance_reporting_and_links_to_all_submission_statuses(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('user-guide.index'))
            ->assertOk()
            ->assertSee('Pengajuan servis belum tersedia untuk Operator di website')
            ->assertSee(route('work-logs.index'))
            ->assertSee(route('deliveries.index'))
            ->assertSee(route('expenses.index'))
            ->assertSee(route('fund-requests.index'));
    }
}
