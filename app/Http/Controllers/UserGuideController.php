<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UserGuideController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $guide = match ($user->role) {
            'operator' => [
                'roleLabel' => 'Manager Lapangan',
                'intro' => 'Kelola pesanan, pembayaran pelanggan, dan kegiatan lapangan dari ponsel. Tanggal aktivitas, pengeluaran, dan awal perjalanan mengikuti tanggal server sehingga tidak dapat dimundurkan. Setiap perjalanan kendaraan dicatat tersendiri beserta sopirnya.',
                'notice' => 'Koneksi internet diperlukan untuk mengirim catatan dan foto. Foto aktivitas wajib dikirim saat shift diselesaikan. Foto perjalanan harus JPG, PNG, atau WebP maksimal 5 MB. Waktu server menunjukkan kapan bukti diterima, bukan lokasi atau waktu foto diambil. Shift aktivitas yang sudah dimulai dapat diselesaikan setelah tengah malam tanpa mengubah tanggal mulai. Tahap tiba dan bongkar juga boleh dikirim setelah tengah malam untuk perjalanan yang sudah dimulai. Untuk kebutuhan dana mendadak seperti ban bocor, sopir/operator menghubungi Manager Lapangan; Manager mengajukan dana ke Keuangan dan mengisi nama pelapor serta kendaraan terkait. Jika pengajuan perlu diperbaiki, baca catatan Keuangan lalu kirim ulang pada hari pencatatan dengan bukti foto baru.',
                'steps' => [
                    [
                        'title' => 'Catat aktivitas alat',
                        'description' => 'Pilih unit, jelaskan kegiatan, lalu tekan Mulai aktivitas. Tanggal dan jam mulai dicatat otomatis oleh server. Saat shift berakhir, buka aktivitas yang sedang berjalan, catat hour meter selesai jika diminta, unggah foto, lalu tekan Selesaikan shift. Shift yang berakhir setelah tengah malam tetap memakai tanggal mulai.',
                        'links' => [
                            ['label' => 'Catat aktivitas', 'url' => route('work-logs.create')],
                            ['label' => 'Lihat riwayat saya', 'url' => route('work-logs.index')],
                        ],
                    ],
                    [
                        'title' => 'Catat pengeluaran',
                        'description' => 'Isi kategori, jumlah, dan keterangan untuk pengeluaran hari ini. Tanggal mengikuti server, dan foto nota atau bukti transaksi wajib diunggah.',
                        'links' => [
                            ['label' => 'Catat pengeluaran', 'url' => route('expenses.create')],
                            ['label' => 'Lihat pengeluaran saya', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'title' => 'Laporkan muat-bongkar',
                        'description' => 'Buat satu catatan untuk setiap kendaraan/perjalanan, termasuk bila beberapa kendaraan berangkat pada hari yang sama. Pilih pesanan, jenis kendaraan Dump Truck (DT) atau Colt Diesel (CD), nomor kendaraan, dan nama sopir/operator; akun Manager Lapangan tetap tercatat sebagai penginput. Tanggal mulai ditetapkan otomatis. Saat mulai, kirim foto tiket dan muatan sebelum berangkat. Setelah muatan diterima, unggah foto saat tiba dan setelah serah-terima dalam satu formulir, lalu selesaikan perjalanan. Sistem menghitung pemasukan sesuai pesanan dan Keuangan hanya menerima akses melihat empat foto bukti.',
                        'links' => [
                            ['label' => 'Catat perjalanan', 'url' => route('deliveries.create')],
                            ['label' => 'Lihat perjalanan', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'title' => 'Ajukan dan pertanggungjawabkan dana',
                        'description' => 'Untuk kebutuhan mendadak, sopir/operator menghubungi Manager Lapangan. Pilih jenis pengeluaran, isi keterangan dan data pelapor/kendaraan bila perlu. Nomor PG dibuat otomatis; setelah dana dicairkan, kirim jumlah pemakaian dan foto nota sebagai LPJ.',
                        'links' => [
                            ['label' => 'Ajukan dana', 'url' => route('fund-requests.create')],
                            ['label' => 'Isi rekening pencairan', 'url' => route('payout-account.edit')],
                            ['label' => 'Lihat status dana', 'url' => route('fund-requests.index')],
                        ],
                    ],
                    [
                        'title' => 'Periksa status pengajuan',
                        'description' => 'Buka Notifikasi atau daftar aktivitas, perjalanan, pengeluaran, dan dana untuk melihat status. Jika catatan perlu diperbaiki, baca komentar Keuangan sebelum mengirim ulang.',
                        'links' => [
                            ['label' => 'Buka notifikasi', 'url' => route('notifications.index')],
                            ['label' => 'Aktivitas alat', 'url' => route('work-logs.index')],
                            ['label' => 'Muat-bongkar', 'url' => route('deliveries.index')],
                            ['label' => 'Lihat pengeluaran', 'url' => route('expenses.index')],
                            ['label' => 'Dana operasional', 'url' => route('fund-requests.index')],
                        ],
                    ],
                ],
            ],
            'finance' => [
                'roleLabel' => 'Keuangan',
                'intro' => 'Kelola akun pengguna dan pengajuan keuangan. Pesanan serta pembayaran pelanggan dikelola Manager Lapangan; pada menu Muat-bongkar, Keuangan hanya dapat melihat bukti foto perjalanan.',
                'notice' => 'Lihat foto tiket/surat jalan, muatan sebelum berangkat, saat tiba, dan setelah serah-terima beserta waktu penerimaan yang dicatat server. Keuangan tidak mengubah atau menyetujui catatan perjalanan. Pengajuan pengeluaran Direktur tersedia melalui bagian dan filter khusus pada halaman Pengeluaran. Saat meminta perbaikan pengajuan lain, tulis catatan yang jelas agar pengaju tahu apa yang perlu dilengkapi.',
                'steps' => [
                    [
                        'title' => 'Periksa pengajuan yang masuk',
                        'description' => 'Pada menu Muat-bongkar, lihat foto bukti yang sudah lengkap dan waktu penerimaan server; rincian pesanan, jumlah, dan keputusan perjalanan ditangani Manager Lapangan. Saat memeriksa aktivitas alat, pastikan angka hour meter benar karena angka itu memperbarui meter unit. Setujui atau minta perbaikan dengan catatan yang mudah dipahami.',
                        'links' => [
                            ['label' => 'Pengeluaran', 'url' => route('expenses.index')],
                            ['label' => 'Aktivitas alat', 'url' => route('work-logs.index')],
                            ['label' => 'Muat-bongkar', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'title' => 'Setujui pengajuan dan periksa LPJ',
                        'description' => 'Setujui atau tolak pengajuan dari Direktur/Manager Lapangan, lalu catat satu kali pencairan. Untuk audit bulanan, pilih bulan pada Monitoring LPJ. Periksa foto nota, cocokkan pemakaian dan sisa dana, catat pengembalian sebagai uang masuk, lalu tutup LPJ yang valid.',
                        'links' => [
                            ['label' => 'Buka permintaan dana', 'url' => route('fund-requests.index')],
                        ],
                    ],
                    [
                        'title' => 'Catat pembayaran pengeluaran',
                        'description' => 'Setelah pengeluaran disetujui dan dibayar, catat tanggal serta referensi agar status pembayarannya jelas.',
                        'links' => [
                            ['label' => 'Periksa pembayaran', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'title' => 'Tinjau pengeluaran Direktur',
                        'description' => 'Gunakan bagian Pengeluaran Operasional Direktur atau filter jenis pengeluaran untuk memisahkan pengajuan Direktur dari biaya operasional tambang.',
                        'links' => [
                            ['label' => 'Buka pengeluaran Direktur', 'url' => route('expenses.index', ['expense_type' => Expense::TYPE_DIRECTOR_OPERATIONAL])],
                        ],
                    ],
                    [
                        'title' => 'Jaga data operasional',
                        'description' => 'Perbarui data unit, kategori biaya, dan anggaran bulanan. Untuk banyak unit baru, unduh template CSV dari Data unit, unggah, periksa pratinjau, lalu konfirmasi import. Kode duplikat ditolak dan data lama tidak ditimpa.',
                        'links' => [
                            ['label' => 'Data unit', 'url' => route('equipment.index')],
                            ['label' => 'Kategori biaya', 'url' => route('expense-categories.index')],
                            ['label' => 'Anggaran', 'url' => route('budgets.index')],
                        ],
                    ],
                    [
                        'title' => 'Pantau dan unduh laporan',
                        'description' => 'Pilih periode mingguan atau bulanan untuk melihat pemasukan, biaya, pembayaran, pencairan, pemakaian LPJ, dan pengembalian sisa dana. Pengembalian yang diverifikasi masuk ke total uang masuk.',
                        'links' => [
                            ['label' => 'Buka laporan usaha', 'url' => route('reports.index')],
                        ],
                    ],
                    [
                        'title' => 'Kelola akun pengguna',
                        'description' => 'Buat akun, ubah peran atau status, dan atur ulang kata sandi. Nama/email hanya dapat diubah jika akun belum memiliki riwayat. Jika personel berganti pada akun yang sudah memiliki aktivitas, nonaktifkan akun lama dan buat akun baru agar riwayat tetap akurat. Hapus hanya akun tanpa riwayat keuangan atau operasional. Jangan bagikan kata sandi sementara melalui kanal publik.',
                        'links' => [
                            ['label' => 'Buka pengelolaan pengguna', 'url' => route('users.index')],
                        ],
                    ],
                ],
            ],
            'owner' => [
                'roleLabel' => 'Direktur',
                'intro' => 'Lihat ringkasan pemasukan dan pengeluaran usaha, serta ajukan pengeluaran dan kirim LPJ melalui akun Direktur.',
                'notice' => 'Laporan bersifat baca-saja. Persetujuan, transfer, dan penutupan LPJ ditangani Keuangan. Setiap pengajuan memiliki nomor PG otomatis untuk memudahkan pelacakan.',
                'steps' => [
                    [
                        'title' => 'Lihat laporan usaha',
                        'description' => 'Pantau seluruh pemasukan dan pengeluaran melalui laporan mingguan atau bulanan. Direktur dapat melihat data, tetapi tidak menyetujui transaksi atau mengelola akun.',
                        'links' => [
                            ['label' => 'Buka laporan usaha', 'url' => route('reports.index')],
                            ['label' => 'Lihat pengeluaran', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'title' => 'Ajukan pengeluaran',
                        'description' => 'Pilih Operasional Lapangan atau Pengeluaran Lainnya. Isi keterangan yang jelas; sistem memberikan nomor PG berurutan.',
                        'links' => [
                            ['label' => 'Buat pengajuan', 'url' => route('fund-requests.create')],
                            ['label' => 'Lihat pengajuan dan LPJ', 'url' => route('fund-requests.index')],
                            ['label' => 'Atur rekening pencairan', 'url' => route('payout-account.edit')],
                        ],
                    ],
                    [
                        'title' => 'Kirim LPJ',
                        'description' => 'Setelah dana dicairkan, unggah foto nota/bukti dan isi jumlah yang benar-benar dipakai pada pengajuan bernomor sama. Jika ada sisa, Keuangan mencatat pengembaliannya.',
                        'links' => [
                            ['label' => 'Buka pengajuan dan LPJ', 'url' => route('fund-requests.index')],
                        ],
                    ],
                    [
                        'title' => 'Pantau status pengajuan',
                        'description' => 'Lihat status persetujuan dan verifikasi LPJ melalui nomor PG atau notifikasi.',
                        'links' => [
                            ['label' => 'Buka notifikasi', 'url' => route('notifications.index')],
                        ],
                    ],
                ],
            ],
            default => abort(403, 'Panduan untuk peran akun ini belum tersedia.'),
        };

        return view('user-guide.index', $guide);
    }
}
