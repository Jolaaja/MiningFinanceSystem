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
            'operator' => ['Manager Lapangan', 'Catat aktivitas alat', route('work-logs.create')],
            'finance' => ['Keuangan', 'Kelola Dana Operasional', route('fund-requests.index')],
            'owner' => ['Direktur', 'Ajukan pengeluaran operasional', route('expenses.create')],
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

    public function test_field_manager_guide_explains_server_dates_and_submission_statuses(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('user-guide.index'))
            ->assertOk()
            ->assertSee('tanggal server')
            ->assertSee('Tahap tiba dan bongkar juga boleh dikirim setelah tengah malam')
            ->assertSee('tekan Mulai aktivitas')
            ->assertSee('tekan Selesaikan shift')
            ->assertSee('satu catatan untuk setiap kendaraan/perjalanan')
            ->assertSee('unggah foto saat tiba dan setelah serah-terima dalam satu formulir')
            ->assertSee('sopir/operator terlebih dahulu menghubungi Manager Lapangan')
            ->assertSee('nama sopir/operator pelapor')
            ->assertSee(route('work-logs.index'))
            ->assertSee(route('deliveries.index'))
            ->assertSee(route('expenses.index'))
            ->assertSee(route('fund-requests.index'));
    }

    public function test_director_guide_only_links_to_director_expenses_and_notifications(): void
    {
        $director = User::factory()->create(['role' => 'owner']);

        $this->actingAs($director)
            ->get(route('user-guide.index'))
            ->assertOk()
            ->assertSee(route('expenses.create'))
            ->assertSee(route('expenses.index'))
            ->assertSee(route('notifications.index'))
            ->assertDontSee(route('reports.index'))
            ->assertDontSee(route('deliveries.index'))
            ->assertDontSee(route('fund-requests.index'));
    }

    public function test_finance_guide_explains_user_management(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get(route('user-guide.index'))
            ->assertOk()
            ->assertSee('Kelola akun pengguna')
            ->assertSee('Nama/email hanya dapat diubah jika akun belum memiliki riwayat')
            ->assertSee('nonaktifkan akun lama dan buat akun baru')
            ->assertSee(route('users.index'))
            ->assertSee('Keuangan tidak mengubah atau menyetujui catatan perjalanan')
            ->assertSee(route('deliveries.index'))
            ->assertDontSee(route('delivery-orders.index'));
    }
}
