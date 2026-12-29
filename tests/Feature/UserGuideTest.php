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
            'operator' => ['Manager Lapangan', 'Catat kendaraan DT atau CD', route('vehicle-visits.dump-truck.create')],
            'finance' => ['Keuangan', 'Setujui pengajuan dan periksa LPJ', route('fund-requests.index')],
            'owner' => ['Direktur', 'Lihat laporan usaha', route('reports.index')],
        ];

        foreach ($roleGuides as $role => [$roleLabel, $stepTitle, $destination]) {
            $user = User::factory()->create(['role' => $role]);

            $response = $this->actingAs($user)
                ->get(route('user-guide.index'))
                ->assertOk()
                ->assertSee($roleLabel)
                ->assertSee($stepTitle)
                ->assertSee($destination)
                ->assertSeeText('Cara memakai panduan sesuai peran')
                ->assertSeeText('Shortcut cepat sesuai peran')
                ->assertSee('Langkah singkat sesuai peran Anda');

            if ($role === 'finance') {
                $response->assertSee('MENU UTAMA');
            } elseif ($role === 'owner') {
                $response->assertSee('BIAYA DAN DANA');
            } else {
                $response->assertDontSee('BIAYA DAN DANA');
            }
        }
    }

    public function test_role_guides_show_avatars_and_their_core_feature_links(): void
    {
        $roleGuides = [
            'operator' => [
                'ML',
                [
                    route('dashboard'),
                    route('vehicle-visits.dump-truck.create'),
                    route('vehicle-visits.colt-diesel.create'),
                    route('vehicle-revenue.index'),
                    route('vehicle-documentation.index'),
                ],
            ],
            'finance' => [
                '💼',
                [
                    route('expenses.index'),
                    route('customer-invoices.index'),
                    route('vehicle-revenue.index'),
                    route('delivery-orders.index'),
                    route('work-logs.index'),
                    route('deliveries.index'),
                    route('fund-requests.index'),
                    route('budgets.index'),
                    route('reports.index'),
                    route('other-incomes.index'),
                    route('users.index'),
                    route('audit-logs.index'),
                ],
            ],
            'owner' => [
                '📊',
                [
                    route('reports.index'),
                    route('expenses.create'),
                    route('fund-requests.create'),
                    route('fund-requests.index'),
                    route('payout-account.edit'),
                    route('notifications.index'),
                ],
            ],
        ];

        foreach ($roleGuides as $role => [$avatar, $featureLinks]) {
            $response = $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('user-guide.index'))
                ->assertOk()
                ->assertSee('guide-avatar')
                ->assertSee($avatar)
                ->assertSee('guide-step-icon');

            foreach ($featureLinks as $featureLink) {
                $response->assertSee($featureLink);
            }

            if ($role === 'finance') {
                $response->assertSee(route('expenses.create'));
            }
        }
    }

    public function test_unauthenticated_users_are_redirected_to_login(): void
    {
        $this->get(route('user-guide.index'))
            ->assertRedirect(route('login'));
    }

    public function test_field_manager_guide_explains_the_restricted_vehicle_visit_flow(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get(route('user-guide.index'))
            ->assertOk()
            ->assertSee('Catat kendaraan DT atau CD, pantau riwayat catatan sendiri')
            ->assertSee('Catat kendaraan DT atau CD')
            ->assertSee('Jam keluar dicatat otomatis')
            ->assertSee('Riwayat dan dokumentasi yang tersedia hanya milik akun Anda')
            ->assertSee(route('vehicle-visits.dump-truck.create'))
            ->assertSee(route('vehicle-visits.colt-diesel.create'))
            ->assertSee(route('vehicle-revenue.index'))
            ->assertSee(route('vehicle-documentation.index'))
            ->assertDontSee(route('delivery-orders.index'))
            ->assertDontSee(route('expenses.index'))
            ->assertDontSee(route('other-incomes.index'))
            ->assertDontSee(route('fund-requests.index'));
    }

    public function test_director_guide_links_to_reports_and_personal_fund_requests(): void
    {
        $director = User::factory()->create(['role' => 'owner']);

        $this->actingAs($director)
            ->get(route('user-guide.index'))
            ->assertOk()
            ->assertSee(route('expenses.index'))
            ->assertSee(route('reports.index'))
            ->assertSee(route('fund-requests.index'))
            ->assertSee(route('notifications.index'))
            ->assertSee('Ajukan dana operasional')
            ->assertDontSee(route('deliveries.index'))
            ->assertDontSee(route('users.index'));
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
            ->assertSee('Periksa riwayat kendaraan DT/CD, atur tarif umum atau tarif khusus customer')
            ->assertSee('pengembalian Rp0 dikecualikan')
            ->assertSee('Tinjau pemasukan lainnya')
            ->assertSee(route('other-incomes.index'))
            ->assertSee('nomor PM sebelumnya')
            ->assertSee('catatan penolakan lama')
            ->assertSee('kuitansi serah-terima tunai')
            ->assertSee('Tarif diberlakukan berdasarkan tanggal dan jenis kendaraan')
            ->assertSee('Keuangan mengelola data kendaraan dan unit')
            ->assertSee('Catat pembayaran pelanggan')
            ->assertSee('alokasikan nominal penerimaan secara manual ke invoice terkait')
            ->assertSee('satu pembayaran dapat dibagi ke beberapa invoice')
            ->assertSee('Buat invoice customer')
            ->assertSee('perjalanan yang sudah disetujui Keuangan dan belum pernah ditagihkan')
            ->assertSee(route('customer-invoices.index'))
            ->assertSee('Manager Lapangan mencatat kendaraan dan melihat riwayat serta dokumentasi miliknya')
            ->assertDontSee(route('delivery-orders.create'))
            ->assertSee(route('expenses.create'))
            ->assertDontSee('Catat pengeluaran operasional')
            ->assertSee(route('delivery-orders.index'))
            ->assertSee(route('deliveries.index'))
            ->assertSee(route('vehicle-revenue.index'))
            ->assertDontSee(route('vehicles.index'))
            ->assertDontSee(route('equipment.index'));
    }
}
