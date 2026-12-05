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
                'intro' => 'Catat kegiatan dari ponsel pada hari pelaksanaan. Tanggal aktivitas, pengeluaran, dan awal perjalanan mengikuti tanggal server sehingga tidak dapat dimundurkan. Setiap perjalanan kendaraan dicatat tersendiri beserta sopirnya.',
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
                        'description' => 'Buat satu catatan untuk setiap kendaraan/perjalanan, termasuk bila beberapa kendaraan berangkat pada hari yang sama. Pilih pesanan, jenis kendaraan Dump Truck (DT) atau Colt Diesel (CD), nomor kendaraan, dan nama sopir/operator; akun Manager Lapangan tetap tercatat sebagai penginput. Tanggal mulai ditetapkan otomatis. Kirim foto tiket dan muatan sebelum berangkat, foto saat tiba, lalu foto setelah bongkar/serah terima. Tahap berikutnya dapat dikirim setelah tengah malam; Keuangan menerima catatan setelah keempat foto lengkap.',
                        'links' => [
                            ['label' => 'Catat perjalanan', 'url' => route('deliveries.create')],
                            ['label' => 'Lihat perjalanan', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'title' => 'Ajukan dan pertanggungjawabkan dana',
                        'description' => 'Untuk kebutuhan mendadak, sopir/operator terlebih dahulu menghubungi Manager Lapangan. Manager membuat permintaan ke Keuangan melalui akun ini, mengisi nama sopir/operator pelapor dan jenis serta nomor kendaraan bila terkait. Setelah dana dicairkan, kirim jumlah pemakaian, foto bukti, dan sisa dana untuk diverifikasi.',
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
                'intro' => 'Gunakan daftar pengajuan untuk memeriksa bukti, memberi keputusan, mencatat pembayaran, dan menutup pertanggungjawaban dana. Catatan perjalanan baru muncul setelah Manager Lapangan melengkapi empat foto.',
                'notice' => 'Periksa foto tiket/surat jalan, muatan sebelum berangkat, saat tiba, dan setelah bongkar beserta waktu penerimaan yang dicatat server. Pengajuan pengeluaran Direktur tersedia melalui bagian dan filter khusus pada halaman Pengeluaran. Saat meminta perbaikan, tulis catatan yang jelas agar pengaju tahu apa yang perlu dilengkapi.',
                'steps' => [
                    [
                        'title' => 'Periksa pengajuan yang masuk',
                        'description' => 'Untuk muat-bongkar, periksa jenis kendaraan, empat foto, dan waktu server pada setiap tahap. Perjalanan yang buktinya belum lengkap tidak ditampilkan untuk ditinjau. Saat menyetujui aktivitas alat, pastikan angka hour meter benar karena angka itu memperbarui meter unit. Setujui atau minta perbaikan dengan catatan yang mudah dipahami.',
                        'links' => [
                            ['label' => 'Pengeluaran', 'url' => route('expenses.index')],
                            ['label' => 'Aktivitas alat', 'url' => route('work-logs.index')],
                            ['label' => 'Muat-bongkar', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'title' => 'Kelola Dana Operasional',
                        'description' => 'Bedakan Manager Lapangan sebagai pengaju dari sopir/operator sebagai pelapor kebutuhan. Untuk permintaan terkait kendaraan, periksa nama pelapor, jenis dan nomor kendaraan, serta rincian kebutuhan. Tinjau permintaan, catat pencairan setelah disetujui, lalu verifikasi bukti pemakaian dan pengembalian sisa dana.',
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
                        'description' => 'Pilih periode mingguan atau bulanan untuk membandingkan pemasukan, biaya, pembayaran, dan aktivitas Dana Operasional.',
                        'links' => [
                            ['label' => 'Buka laporan usaha', 'url' => route('reports.index')],
                        ],
                    ],
                ],
            ],
            'owner' => [
                'roleLabel' => 'Direktur',
                'intro' => 'Gunakan halaman Pengeluaran untuk mengajukan dan memantau pengeluaran operasional Direktur.',
                'notice' => 'Pengeluaran yang diajukan Direktur masuk ke bagian khusus Keuangan. Periksa notifikasi untuk melihat status dan catatan pemeriksaan.',
                'steps' => [
                    [
                        'title' => 'Ajukan pengeluaran operasional',
                        'description' => 'Catat kategori, jumlah, tanggal transaksi, dan keterangan. Foto bukti dapat disertakan jika tersedia.',
                        'links' => [
                            ['label' => 'Catat pengeluaran', 'url' => route('expenses.create')],
                            ['label' => 'Lihat pengeluaran saya', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'title' => 'Pantau status pengajuan',
                        'description' => 'Lihat status persetujuan, pembayaran, dan catatan Keuangan pada daftar pengeluaran. Pengeluaran Direktur hanya ditampilkan pada akun Direktur dan bagian khusus Keuangan.',
                        'links' => [
                            ['label' => 'Buka notifikasi', 'url' => route('notifications.index')],
                        ],
                    ],
                ],
            ],
            'admin' => [
                'roleLabel' => 'Administrator',
                'intro' => 'Fokus pada akses pengguna dan dukungan operasional. Menu yang terlihat menyesuaikan tugas akun Anda.',
                'notice' => 'Persetujuan pengeluaran, pemeriksaan aktivitas, pencairan dana, serta pengelolaan unit dan anggaran dilakukan oleh Keuangan.',
                'steps' => [
                    [
                        'title' => 'Buat akun staf',
                        'description' => 'Tambahkan nama, email, dan peran yang tepat. Sampaikan kata sandi awal secara pribadi. Jika lupa, admin dapat mengatur ulang dari halaman Pengguna.',
                        'links' => [
                            ['label' => 'Kelola pengguna', 'url' => route('users.index')],
                        ],
                    ],
                    [
                        'title' => 'Bantu staf masuk',
                        'description' => 'Pastikan akun berstatus aktif dan perannya sesuai pekerjaan. Jika perlu, perbarui peran atau atur ulang kata sandi dari halaman Pengguna.',
                        'links' => [
                            ['label' => 'Periksa daftar pengguna', 'url' => route('users.index')],
                        ],
                    ],
                    [
                        'title' => 'Pantau aktivitas usaha',
                        'description' => 'Gunakan Ringkasan dan Laporan Usaha untuk melihat data yang sudah dicatat. Keuangan tetap menangani pemeriksaan dan tindak lanjutnya.',
                        'links' => [
                            ['label' => 'Buka Ringkasan', 'url' => route('dashboard')],
                            ['label' => 'Buka laporan usaha', 'url' => route('reports.index')],
                        ],
                    ],
                    [
                        'title' => 'Bantu pencatatan pesanan',
                        'description' => 'Jika mendapat tugas operasional, buat pesanan pelanggan dan pantau catatan perjalanannya.',
                        'links' => [
                            ['label' => 'Lihat pesanan', 'url' => route('delivery-orders.index')],
                            ['label' => 'Buat pesanan', 'url' => route('delivery-orders.create')],
                        ],
                    ],
                ],
            ],
            default => abort(403, 'Panduan untuk peran akun ini belum tersedia.'),
        };

        return view('user-guide.index', $guide);
    }
}
