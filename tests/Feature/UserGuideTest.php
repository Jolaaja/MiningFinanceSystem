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
            } else {
                $response->assertSee('BIAYA DAN DANA');
            }
        }
    }

    public function test_role_guides_show_avatars_and_their_core_feature_links(): void
    {
        $roleGuides = [
            'operator' => [
                '🚜',
                [
                    route('work-logs.create'),
                    route('expenses.create'),
                    route('delivery-orders.create'),
                    route('delivery-orders.index'),
                    route('vehicles.index'),
                    route('equipment.index'),
                    route('other-incomes.create'),
                    route('other-incomes.index'),
                    route('deliveries.create'),
                    route('fund-requests.create'),
                    route('payout-account.edit'),
                ],
            ],
            'finance' => [
                '💼',
                [
                    route('expenses.index'),
                    route('customer-invoices.index'),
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
                $response->assertDontSee(route('expenses.create'));
            }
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
            ->assertSee('tombol penggantian tidak tersedia')
            ->assertSee('Tahap tiba dan bongkar juga boleh dikirim setelah tengah malam')
            ->assertSee('tekan Mulai aktivitas')
            ->assertSee('tekan Selesaikan shift')
            ->assertSee('satu catatan untuk setiap kendaraan/perjalanan')
            ->assertSee('kendaraan terdaftar')
            ->assertSee('Manager Lapangan mendaftarkan dan mengaktifkan kendaraan serta unit')
            ->assertSee('ambil foto saat tiba dan setelah serah-terima dalam satu formulir')
            ->assertSee('tanggal pertama foto tersebut diunggah')
            ->assertSee('Tanggal batas penggantian ditampilkan di bawah foto')
            ->assertSee('Ajukan dana operasional')
            ->assertSee('sopir/operator menghubungi Manager Lapangan')
            ->assertSee('Manager Lapangan mengisi rincian pesanan termasuk harga serta DP')
            ->assertSee('tidak dapat melihat nominal pembayaran atau bukti transfer')
            ->assertSee('Dasar jumlah tagihan mengikuti pesanan')
            ->assertSee('Anda mengisi harga serta DP dalam pesanan')
            ->assertSee('Pemasukan lainnya')
            ->assertSee('data pelapor/kendaraan')
            ->assertSee('ajukan ulang paling banyak satu kali')
            ->assertSee('sebutkan nomor PM sebelumnya')
            ->assertSee('nomor PG baru')
            ->assertSee(route('work-logs.index'))
            ->assertSee(route('deliveries.index'))
            ->assertSee(route('delivery-orders.index'))
            ->assertSee(route('vehicles.index'))
            ->assertSee(route('equipment.index'))
            ->assertSee(route('delivery-orders.create'))
            ->assertSee(route('expenses.index'))
            ->assertSee(route('fund-requests.index'));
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
            ->assertSee('Keuangan dapat membaca detail aktivitas dan bukti foto, tetapi tidak mengubah atau menyetujuinya')
            ->assertSee('pengembalian Rp0 dikecualikan')
            ->assertSee('Tinjau pemasukan lainnya')
            ->assertSee(route('other-incomes.index'))
            ->assertSee('nomor PM sebelumnya')
            ->assertSee('catatan penolakan lama')
            ->assertSee('kuitansi serah-terima tunai')
            ->assertSee('nama pengunggah terbaru akan diperbarui otomatis')
            ->assertSee('Catat pembayaran pelanggan')
            ->assertSee('alokasikan nominal penerimaan secara manual ke invoice terkait')
            ->assertSee('satu pembayaran dapat dibagi ke beberapa invoice')
            ->assertSee('Buat invoice customer')
            ->assertSee('perjalanan yang sudah disetujui Keuangan dan belum pernah ditagihkan')
            ->assertSee(route('customer-invoices.index'))
            ->assertSee('Manager Lapangan membuat pesanan beserta harga')
            ->assertDontSee(route('delivery-orders.create'))
            ->assertDontSee(route('expenses.create'))
            ->assertDontSee('Catat pengeluaran operasional')
            ->assertSee(route('delivery-orders.index'))
            ->assertSee(route('deliveries.index'))
            ->assertDontSee(route('vehicles.index'))
            ->assertDontSee(route('equipment.index'));
    }
}
