<?php

namespace App\Http\Controllers;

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
                'roleLabel' => 'Operator lapangan',
                'intro' => 'Catat pekerjaan dari ponsel saat kegiatan berlangsung. Untuk perjalanan, upload foto bertahap saat berangkat, tiba, dan selesai bongkar; gunakan kamera langsung atau pilih file foto dari perangkat.',
                'notice' => 'Koneksi internet diperlukan untuk mengirim setiap tahap. Foto perjalanan harus JPG, PNG, atau WebP maksimal 5 MB. Waktu pada catatan adalah waktu server menerima file, bukan bukti lokasi atau waktu pengambilan foto. Jika pengajuan perlu diperbaiki, baca catatan Keuangan lalu kirim ulang dengan bukti foto yang baru. Pengajuan servis belum tersedia untuk Operator di website; laporkan unit, angka hour meter, dan keluhan kepada Keuangan atau penanggung jawab melalui jalur komunikasi internal.',
                'steps' => [
                    [
                        'title' => 'Catat aktivitas alat',
                        'description' => 'Pilih unit, isi tanggal, jam kerja, serta angka hour meter dengan benar, lalu ambil foto aktivitas sebelum mengirim. Setelah Keuangan menyetujui aktivitas, angka meter unit akan diperbarui.',
                        'links' => [
                            ['label' => 'Catat aktivitas', 'url' => route('work-logs.create')],
                            ['label' => 'Lihat riwayat saya', 'url' => route('work-logs.index')],
                        ],
                    ],
                    [
                        'title' => 'Catat pengeluaran',
                        'description' => 'Isi kategori, jumlah, tanggal, dan keterangan. Foto nota atau bukti transaksi wajib diunggah.',
                        'links' => [
                            ['label' => 'Catat pengeluaran', 'url' => route('expenses.create')],
                            ['label' => 'Lihat pengeluaran saya', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'title' => 'Laporkan muat-bongkar',
                        'description' => 'Pilih pesanan dan isi data kendaraan. Mulai perjalanan dengan mengambil atau mengupload foto tiket/surat jalan dan muatan sebelum berangkat. Setelah tiba, buka Muat & bongkar lalu kirim foto saat tiba; setelah bongkar/serah terima, kirim foto terakhir. Keuangan baru menerima catatan setelah keempat foto lengkap.',
                        'links' => [
                            ['label' => 'Catat perjalanan', 'url' => route('deliveries.create')],
                            ['label' => 'Lihat perjalanan', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'title' => 'Ajukan dan pertanggungjawabkan dana',
                        'description' => 'Ajukan kebutuhan sebelum membeli. Setelah dana dicairkan, kirim jumlah pemakaian, foto bukti, dan sisa dana untuk diverifikasi.',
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
                'intro' => 'Gunakan daftar pengajuan untuk memeriksa bukti, memberi keputusan, mencatat pembayaran, dan menutup pertanggungjawaban dana. Catatan perjalanan baru muncul setelah Operator melengkapi empat foto.',
                'notice' => 'Periksa foto tiket/surat jalan, muatan sebelum berangkat, saat tiba, dan setelah bongkar beserta waktu penerimaan yang dicatat server. Operator dapat mengambil foto langsung atau memilih file dari perangkat; waktu server hanya menunjukkan kapan file diterima, bukan kapan atau di mana foto diambil. Saat meminta perbaikan, tulis catatan yang jelas agar pengaju tahu apa yang perlu dilengkapi.',
                'steps' => [
                    [
                        'title' => 'Periksa pengajuan yang masuk',
                        'description' => 'Untuk muat-bongkar, periksa empat foto dan waktu server pada setiap tahap. Perjalanan yang buktinya belum lengkap tidak ditampilkan untuk ditinjau. Saat menyetujui aktivitas alat, pastikan angka hour meter benar karena angka itu memperbarui jadwal servis. Setujui atau minta perbaikan dengan catatan yang mudah dipahami.',
                        'links' => [
                            ['label' => 'Pengeluaran', 'url' => route('expenses.index')],
                            ['label' => 'Aktivitas alat', 'url' => route('work-logs.index')],
                            ['label' => 'Muat-bongkar', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'title' => 'Kelola Dana Operasional',
                        'description' => 'Tinjau kebutuhan, catat pencairan setelah disetujui, lalu verifikasi bukti pemakaian dan pengembalian sisa dana.',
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
                        'title' => 'Jaga data operasional',
                        'description' => 'Perbarui unit, kategori biaya, anggaran bulanan, dan jadwal servis. Tindak lanjuti laporan kebutuhan servis dari Operator melalui jalur internal, lalu catat servis setelah selesai. Untuk banyak unit baru, unduh template CSV dari Data unit, unggah, periksa pratinjau, lalu konfirmasi import. Kode duplikat ditolak dan data lama tidak ditimpa.',
                        'links' => [
                            ['label' => 'Data unit', 'url' => route('equipment.index')],
                            ['label' => 'Kategori biaya', 'url' => route('expense-categories.index')],
                            ['label' => 'Anggaran', 'url' => route('budgets.index')],
                            ['label' => 'Perawatan', 'url' => route('maintenance.index')],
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
                'roleLabel' => 'Pemilik',
                'intro' => 'Pantau kondisi usaha dan perkembangan pekerjaan dari satu tempat tanpa perlu memeriksa catatan satu per satu.',
                'notice' => 'Pengajuan yang menunggu pemeriksaan atau pencairan ditangani Keuangan. Anda dapat memantau statusnya di aplikasi.',
                'steps' => [
                    [
                        'title' => 'Mulai dari Ringkasan',
                        'description' => 'Lihat nilai pengeluaran disetujui, catatan yang menunggu, perjalanan hari ini, dan peringatan anggaran atau servis.',
                        'links' => [
                            ['label' => 'Buka Ringkasan', 'url' => route('dashboard')],
                        ],
                    ],
                    [
                        'title' => 'Bandingkan laporan usaha',
                        'description' => 'Pilih minggu atau bulan untuk melihat muatan yang disetujui, uang masuk, biaya, dan ringkasan Dana Operasional. Unduh CSV bila diperlukan.',
                        'links' => [
                            ['label' => 'Buka laporan usaha', 'url' => route('reports.index')],
                        ],
                    ],
                    [
                        'title' => 'Pantau pesanan dan perjalanan',
                        'description' => 'Lihat pesanan pelanggan dan catatan muat-bongkar untuk mengikuti pekerjaan yang sedang berjalan.',
                        'links' => [
                            ['label' => 'Lihat pesanan', 'url' => route('delivery-orders.index')],
                            ['label' => 'Buat pesanan', 'url' => route('delivery-orders.create')],
                            ['label' => 'Lihat perjalanan', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'title' => 'Ikuti status Dana Operasional',
                        'description' => 'Lihat permintaan, pencairan, dan pertanggungjawaban dana yang masih perlu ditindaklanjuti.',
                        'links' => [
                            ['label' => 'Lihat Dana Operasional', 'url' => route('fund-requests.index')],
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
                        'description' => 'Gunakan Ringkasan dan Laporan Usaha untuk melihat data yang sudah dicatat, termasuk peringatan anggaran atau servis. Keuangan tetap menangani pemeriksaan dan tindak lanjutnya.',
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
