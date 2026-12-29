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
                'roleAvatar' => 'ML',
                'intro' => 'Catat kendaraan DT atau CD, pantau riwayat catatan sendiri, dan buka dokumentasi foto masuk/keluar.',
                'quickLinks' => [
                    ['label' => 'Dashboard', 'url' => route('dashboard'), 'icon' => 'DB'],
                    ['label' => 'Input Kendaraan DT', 'url' => route('vehicle-visits.dump-truck.create'), 'icon' => 'DT'],
                    ['label' => 'Input Kendaraan CD', 'url' => route('vehicle-visits.colt-diesel.create'), 'icon' => 'CD'],
                    ['label' => 'Riwayat Pesanan Unit', 'url' => route('vehicle-revenue.index'), 'icon' => 'RU'],
                    ['label' => 'Dokumentasi Kendaraan', 'url' => route('vehicle-documentation.index'), 'icon' => 'DK'],
                ],
                'notice' => 'Pastikan customer, jenis kendaraan, jenis material (diayak atau tidak diayak), dan nomor polisi sesuai sebelum menyimpan. Pilih tanggal operasional yang benar; jam masuk dan keluar dicatat otomatis. Catatan masuk hanya dapat diselesaikan oleh Manager yang membuatnya. Riwayat dan dokumentasi yang tersedia hanya milik akun Anda. Manager Lapangan tidak melihat rekap pemasukan atau mengatur tarif, tetapi tetap dapat mencatat kendaraan saat tarif belum tersedia; Keuangan harus menyiapkan tarif sebelum rekap dikunci.',
                'steps' => [
                    [
                        'icon' => 'DT',
                        'title' => 'Catat kendaraan DT atau CD',
                        'description' => 'Buka menu input sesuai jenis kendaraan, pilih tanggal operasional, isi customer, jenis material (diayak atau tidak diayak), dan nomor polisi, lalu ambil foto kendaraan saat masuk. Kendaraan tetap dapat dicatat jika tarif belum tersedia, tetapi Keuangan perlu melengkapi tarif sebelum mengunci rekap pemasukan. Jam dan nomor catatan dibuat otomatis.',
                        'links' => [
                            ['label' => 'Input Kendaraan DT', 'url' => route('vehicle-visits.dump-truck.create')],
                            ['label' => 'Input Kendaraan CD', 'url' => route('vehicle-visits.colt-diesel.create')],
                        ],
                    ],
                    [
                        'icon' => 'FO',
                        'title' => 'Lengkapi kendaraan keluar',
                        'description' => 'Buka catatan yang masih menunggu, ambil foto kendaraan keluar, lalu simpan. Jam keluar dicatat otomatis. Catatan yang selesai tidak dapat diubah.',
                    ],
                    [
                        'icon' => 'CEK',
                        'title' => 'Periksa riwayat dan dokumentasi',
                        'description' => 'Buka riwayat untuk memeriksa catatan kendaraan milik Anda atau dokumentasi untuk melihat foto kendaraan masuk dan keluar.',
                        'links' => [
                            ['label' => 'Riwayat Pesanan Unit', 'url' => route('vehicle-revenue.index')],
                            ['label' => 'Dokumentasi Kendaraan', 'url' => route('vehicle-documentation.index')],
                        ],
                    ],
                ],
            ],
            'finance' => [
                'roleLabel' => 'Keuangan',
                'roleAvatar' => '💼',
                'intro' => 'Periksa riwayat kendaraan DT/CD, atur tarif umum atau tarif khusus customer, kunci rekap pemasukan harian, lalu kelola invoice, pembayaran, penggajian, dan laporan usaha. Manager Lapangan mencatat kendaraan dan melihat riwayat serta dokumentasi miliknya.',
                'quickLinks' => [
                    ['label' => 'Buku Kas', 'url' => route('reports.ledger'), 'icon' => 'BK'],
                    ['label' => 'Pemasukan', 'url' => route('customer-invoices.index'), 'icon' => 'PM'],
                    ['label' => 'Riwayat Pesanan Unit', 'url' => route('vehicle-revenue.index'), 'icon' => 'RU'],
                    ['label' => 'Piutang Customer', 'url' => route('delivery-orders.index'), 'icon' => 'PT'],
                    ['label' => 'Pengeluaran', 'url' => route('expenses.index'), 'icon' => 'PG'],
                    ['label' => 'Pengajuan Dana', 'url' => route('fund-requests.index'), 'icon' => 'DA'],
                    ['label' => 'Penggajian', 'url' => route('payrolls.index'), 'icon' => 'GJ'],
                ],
                'notice' => 'Riwayat kendaraan menampilkan waktu masuk/keluar, customer, jenis DT/CD, nomor polisi, dan foto. Tarif khusus customer akan digunakan lebih dulu; tarif umum berlaku jika tarif customer belum ditetapkan. Tarif diberlakukan berdasarkan tanggal dan jenis kendaraan; perubahan tarif tidak mengubah rekap yang telah dikunci. Periksa jumlah unit dan tarif setiap customer sebelum mengunci rekap harian. Untuk transaksi perjalanan lama, periksa kesesuaian tarif, jumlah ditagihkan, dan bukti sebelum menagih invoice. Untuk setiap DP atau pembayaran pelanggan, pilih metode Transfer atau Tunai, lalu catat tanggal, nominal, serta bukti transfer atau kuitansi/serah-terima tunai. Foto bukti wajib disimpan saat mencatat pembayaran pengeluaran dan pencairan dana, baik transfer maupun tunai. Pengembalian sisa di atas Rp0 juga wajib memiliki foto bukti; pengembalian Rp0 dikecualikan. Pengajuan pengeluaran Direktur tersedia melalui bagian dan filter khusus pada halaman Pengeluaran. Saat meminta perbaikan pengajuan, tulis catatan yang jelas agar pengaju tahu apa yang perlu dilengkapi.',
                'steps' => [
                    [
                        'icon' => 'FX',
                        'title' => 'Periksa riwayat unit dan kunci rekap harian',
                        'description' => 'Saring catatan kendaraan berdasarkan tanggal, customer, jenis, atau nomor polisi. Periksa foto masuk/keluar, tetapkan tarif DT/CD beserta tanggal berlaku, lalu kunci rekap untuk menyimpan tarif dan total harian secara tetap.',
                        'links' => [
                            ['label' => 'Riwayat Pesanan Unit', 'url' => route('vehicle-revenue.index')],
                        ],
                    ],
                    [
                        'icon' => '👥',
                        'title' => 'Kelola data karyawan dan penggajian',
                        'description' => 'Buat data karyawan terpisah dari akun login, lalu susun penggajian bulanan dari gaji pokok dan komponen tambahan atau potongan yang dimasukkan manual. Periksa rincian sebelum mencatat satu kali pembayaran dengan metode Transfer atau Tunai serta foto bukti. Catatan terkunci setelah dibayar.',
                        'links' => [
                            ['label' => 'Data karyawan', 'url' => route('employees.index')],
                            ['label' => 'Penggajian', 'url' => route('payrolls.index')],
                        ],
                    ],
                    [
                        'icon' => '🧾',
                        'title' => 'Buat invoice customer',
                        'description' => 'Pilih pesanan, lalu tandai satu atau beberapa perjalanan yang sudah disetujui Keuangan dan belum pernah ditagihkan. Periksa rincian jumlah, tarif, dan total sebelum menyimpan. Invoice dapat dicetak atau disimpan sebagai PDF dari dialog cetak peramban.',
                        'links' => [
                            ['label' => 'Buka invoice customer', 'url' => route('customer-invoices.index')],
                        ],
                    ],
                    [
                        'icon' => '📦',
                        'title' => 'Catat pembayaran pelanggan',
                        'description' => 'Untuk pesanan dan perjalanan yang sudah tersimpan, periksa detail kesepakatan lalu catat setiap penerimaan DP atau pembayaran sebagai transaksi terpisah dengan memilih Transfer atau Tunai dan mengunggah bukti pembayaran. Setelah invoice dibuat, alokasikan nominal penerimaan secara manual ke invoice terkait; satu pembayaran dapat dibagi ke beberapa invoice dan sisanya tetap belum dialokasikan.',
                        'links' => [
                            ['label' => 'Lihat pesanan', 'url' => route('delivery-orders.index')],
                        ],
                    ],
                    [
                        'icon' => '🔎',
                        'title' => 'Periksa pengajuan yang masuk',
                        'description' => 'Tinjau pengeluaran operasional dan permintaan dana. Untuk perjalanan, periksa jumlah ditagihkan serta bukti foto, lalu setujui pendapatan atau kembalikan dengan catatan agar Manager Lapangan memperbaiki data. Keuangan tidak mengubah rincian operasional. Aktivitas alat yang selesai sudah otomatis disetujui dan hour meter diperbarui.',
                        'links' => [
                            ['label' => 'Pengeluaran', 'url' => route('expenses.index')],
                            ['label' => 'Aktivitas alat', 'url' => route('work-logs.index')],
                            ['label' => 'Muat-bongkar', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'icon' => '✅',
                        'title' => 'Setujui pengajuan dan periksa LPJ',
                        'description' => 'Setujui atau tolak pengajuan dari Direktur/Manager Lapangan, lalu catat satu kali pencairan dengan foto bukti transfer atau kuitansi serah-terima tunai. Jika pengajuan ditolak, pemohon perlu membuat pengajuan baru dengan nomor PG baru; catatan penolakan lama tetap tersimpan. Untuk LPJ internal, simpan draft dari pengeluaran yang disetujui, periksa rincian dan PDF, lalu ajukan kepada Direktur. Monitoring permintaan dana tetap tersedia untuk audit pemakaian dan pengembalian sisa.',
                        'links' => [
                            ['label' => 'Buka permintaan dana', 'url' => route('fund-requests.index')],
                            ['label' => 'Buat LPJ internal', 'url' => route('lpjs.create')],
                            ['label' => 'Daftar LPJ internal', 'url' => route('lpjs.index')],
                        ],
                    ],
                    [
                        'icon' => '💳',
                        'title' => 'Catat pembayaran pengeluaran',
                        'description' => 'Setelah pengeluaran disetujui dan dibayar, catat tanggal, metode aktual, dan foto bukti pembayaran. Untuk pembayaran tunai, unggah foto kuitansi atau serah-terima. Metode rencana sudah dicatat saat pengajuan.',
                        'links' => [
                            ['label' => 'Periksa pembayaran', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'icon' => '↗',
                        'title' => 'Tinjau pemasukan lainnya',
                        'description' => 'Periksa asal, tanggal, jumlah, pihak yang membayar, dan foto bukti. Setujui catatan yang cocok atau tolak dengan alasan yang jelas. Jika ditolak, pemohon membuat catatan baru dan mencantumkan nomor PM sebelumnya agar riwayat koreksi mudah ditelusuri. Pemasukan lain yang disetujui menambah uang masuk, tetapi tidak menambah nilai penjualan perjalanan.',
                        'links' => [
                            ['label' => 'Tinjau pemasukan lainnya', 'url' => route('other-incomes.index')],
                        ],
                    ],
                    [
                        'icon' => '🧾',
                        'title' => 'Tinjau pengeluaran Direktur',
                        'description' => 'Gunakan bagian Pengeluaran Operasional Direktur atau filter jenis pengeluaran untuk memisahkan pengajuan Direktur dari biaya operasional tambang.',
                        'links' => [
                            ['label' => 'Buka pengeluaran Direktur', 'url' => route('expenses.index', ['expense_type' => Expense::TYPE_DIRECTOR_OPERATIONAL])],
                        ],
                    ],
                    [
                        'icon' => '🛠️',
                        'title' => 'Kelola kategori biaya dan anggaran',
                        'description' => 'Perbarui kategori biaya dan anggaran bulanan. Keuangan mengelola data kendaraan dan unit; Manager Lapangan hanya mencatat kendaraan masuk dan keluar. Kode kategori duplikat ditolak dan transaksi lama tetap tercatat pada riwayat.',
                        'links' => [
                            ['label' => 'Kategori biaya', 'url' => route('expense-categories.index')],
                            ['label' => 'Anggaran', 'url' => route('budgets.index')],
                        ],
                    ],
                    [
                        'icon' => '📊',
                        'title' => 'Pantau dan unduh laporan',
                        'description' => 'Pilih periode mingguan atau bulanan untuk melihat pendapatan perjalanan yang disetujui, uang pelanggan yang diterima, pemasukan lain yang disetujui, biaya, pencairan, pemakaian LPJ, dan pengembalian sisa dana. Saat awal penggunaan, Keuangan mengisi saldo dasar dan tanggal mulai berlaku satu kali; setelah itu saldo per periode dihitung dari mutasi. Komponen kas ditampilkan terpisah agar DP tidak dihitung sebagai penjualan dan transaksi tidak terhitung ganda.',
                        'links' => [
                            ['label' => 'Buka laporan usaha', 'url' => route('reports.index')],
                        ],
                    ],
                    [
                        'icon' => '👥',
                        'title' => 'Kelola akun pengguna',
                        'description' => 'Buat akun, ubah peran atau status, dan atur ulang kata sandi. Nama/email hanya dapat diubah jika akun belum memiliki riwayat. Jika personel berganti pada akun yang sudah memiliki aktivitas, nonaktifkan akun lama dan buat akun baru agar riwayat tetap akurat. Hapus hanya akun tanpa riwayat keuangan atau operasional. Jangan bagikan kata sandi sementara melalui kanal publik.',
                        'links' => [
                            ['label' => 'Buka pengelolaan pengguna', 'url' => route('users.index')],
                        ],
                    ],
                    [
                        'icon' => '🔔',
                        'title' => 'Pantau notifikasi dan riwayat',
                        'description' => 'Buka notifikasi untuk menemukan pengajuan yang perlu ditinjau. Gunakan Riwayat aktivitas untuk menelusuri perubahan penting pada data dan keputusan keuangan.',
                        'links' => [
                            ['label' => 'Notifikasi', 'url' => route('notifications.index')],
                            ['label' => 'Riwayat aktivitas', 'url' => route('audit-logs.index')],
                        ],
                    ],
                ],
            ],
            'owner' => [
                'roleLabel' => 'Direktur',
                'roleAvatar' => '📊',
                'intro' => 'Lihat ringkasan pemasukan dan pengeluaran usaha serta ringkasan total penggajian, ajukan pengeluaran, dan periksa LPJ yang diajukan Keuangan.',
                'quickLinks' => [
                    ['label' => 'Laporan usaha', 'url' => route('reports.index'), 'icon' => 'RP'],
                    ['label' => 'Pengeluaran Direktur', 'url' => route('expenses.create'), 'icon' => 'PG'],
                    ['label' => 'Ajukan dana', 'url' => route('fund-requests.create'), 'icon' => 'DA'],
                    ['label' => 'LPJ saya', 'url' => route('fund-requests.index'), 'icon' => 'LPJ'],
                    ['label' => 'Daftar LPJ internal', 'url' => route('lpjs.index'), 'icon' => 'LPJ'],
                ],
                'notice' => 'Laporan bersifat baca-saja. Ringkasan penggajian hanya menampilkan total tanpa nama atau rincian gaji karyawan. Direktur menyetujui LPJ internal yang diajukan Keuangan; transfer dan pencatatan pembayaran tetap ditangani Keuangan. Setiap pengajuan memiliki nomor PG otomatis untuk memudahkan pelacakan.',
                'steps' => [
                    [
                        'icon' => '💼',
                        'title' => 'Pantau ringkasan penggajian',
                        'description' => 'Pilih bulan untuk melihat jumlah total gaji, tunjangan, potongan, dan pembayaran. Rincian per karyawan hanya dapat dibuka Keuangan.',
                        'links' => [
                            ['label' => 'Ringkasan penggajian', 'url' => route('payrolls.summary')],
                        ],
                    ],
                    [
                        'icon' => '📈',
                        'title' => 'Lihat laporan usaha',
                        'description' => 'Pantau pendapatan perjalanan yang disetujui Keuangan, uang pelanggan yang diterima, pemasukan lain yang disetujui, dan pengeluaran melalui laporan mingguan atau bulanan. Pada laporan bulanan, Selisih Usaha juga mengurangi beban gaji bruto berdasarkan bulan payroll, termasuk yang belum dibayar; laporan mingguan tidak memasukkan gaji. Status pembayaran dapat dilihat di ringkasan penggajian. DP yang belum tertutup perjalanan tetap terlihat sebagai kas, bukan nilai penjualan. Direktur dapat melihat data, tetapi tidak menyetujui transaksi atau mengelola akun.',
                        'links' => [
                            ['label' => 'Buka laporan usaha', 'url' => route('reports.index')],
                            ['label' => 'Lihat pengeluaran', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'icon' => '🧾',
                        'title' => 'Catat pengeluaran Direktur',
                        'description' => 'Untuk biaya operasional yang dicatat langsung, gunakan formulir pengeluaran Direktur dan isi kategori, jumlah, tanggal, metode pembayaran rencana, serta keterangan. Foto nota/bukti transaksi wajib diunggah. Saat pengeluaran dibayar, Keuangan juga mencatat metode aktual dan foto bukti pembayaran. Keuangan akan meninjau pengajuan; laporan dan pengeluaran usaha lainnya tetap hanya dapat dilihat.',
                        'links' => [
                            ['label' => 'Catat pengeluaran Direktur', 'url' => route('expenses.create')],
                            ['label' => 'Lihat pengeluaran', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'icon' => '💸',
                        'title' => 'Ajukan dana operasional',
                        'description' => 'Pilih Operasional Lapangan atau Pengeluaran Lainnya. Isi keterangan yang jelas; sistem memberikan nomor PG berurutan. Jika pengajuan ditolak, buat pengajuan baru dan rujuk nomor PG lama; pengajuan baru mendapat nomor PG tersendiri.',
                        'links' => [
                            ['label' => 'Ajukan dana operasional', 'url' => route('fund-requests.create')],
                            ['label' => 'Lihat pengajuan dan LPJ', 'url' => route('fund-requests.index')],
                            ['label' => 'Atur rekening pencairan', 'url' => route('payout-account.edit')],
                        ],
                    ],
                    [
                        'icon' => '🧮',
                        'title' => 'Kirim LPJ',
                        'description' => 'Setelah dana dicairkan, unggah foto nota/bukti dan isi jumlah yang benar-benar dipakai pada pengajuan bernomor sama. Jika ada sisa, Keuangan mencatat pengembaliannya.',
                        'links' => [
                            ['label' => 'Buka pengajuan dan LPJ', 'url' => route('fund-requests.index')],
                        ],
                    ],
                    [
                        'icon' => '🔔',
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
