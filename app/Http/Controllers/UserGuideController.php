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
                'roleAvatar' => '🚜',
                'intro' => 'Kelola kendaraan, unit alat berat, pesanan pelanggan, dan kegiatan lapangan. Manager Lapangan mengisi rincian pesanan termasuk harga serta DP; Keuangan memverifikasi nilai pendapatan perjalanan dan mencatat penerimaan pembayaran beserta metode serta buktinya. Tanggal aktivitas dan perjalanan mengikuti tanggal server.',
                'quickLinks' => [
                    ['label' => 'Catat muat-bongkar', 'url' => route('deliveries.create'), 'icon' => 'MB'],
                    ['label' => 'Pesanan pelanggan', 'url' => route('delivery-orders.index'), 'icon' => 'PS'],
                    ['label' => 'Catat aktivitas alat', 'url' => route('work-logs.create'), 'icon' => 'AA'],
                    ['label' => 'Catat pengeluaran', 'url' => route('expenses.create'), 'icon' => 'PG'],
                ],
                'notice' => 'Koneksi internet diperlukan untuk mengirim catatan dan foto. Aktivitas alat otomatis disetujui saat shift diselesaikan dan hour meter unit langsung diperbarui. Foto aktivitas wajib dikirim saat shift diselesaikan. Foto perjalanan harus JPG, PNG, atau WebP maksimal 5 MB. Waktu server menunjukkan kapan bukti diterima, bukan lokasi atau waktu foto diambil. Jika foto perjalanan salah, Manager Lapangan yang membuat catatan dapat menggantinya hanya pada tanggal pertama foto tersebut diunggah. Tanggal batas penggantian ditampilkan di bawah foto; setelah tanggal itu tombol penggantian tidak tersedia. Shift aktivitas yang sudah dimulai dapat diselesaikan setelah tengah malam tanpa mengubah tanggal mulai. Tahap tiba dan bongkar juga boleh dikirim setelah tengah malam untuk perjalanan yang sudah dimulai. Manager Lapangan mendaftarkan dan mengaktifkan kendaraan serta unit dari menu masing-masing. Perjalanan hanya dapat dimulai setelah Keuangan mencatat DP yang disepakati. Untuk kebutuhan dana mendadak seperti ban bocor, sopir/operator menghubungi Manager Lapangan; Manager mengajukan dana ke Keuangan dan mengisi nama pelapor serta kendaraan terkait. Jika catatan lama masih menunggu, periksa lalu konfirmasikan di daftar aktivitas. Jika pengeluaran ditolak, baca catatan Keuangan dan ajukan ulang paling banyak satu kali pada tanggal pencatatan dengan bukti foto baru. Pemasukan lain yang ditolak tidak dapat diedit: buat catatan baru dan sebutkan nomor PM sebelumnya pada keterangannya. Permintaan dana yang ditolak juga tidak dapat dikirim ulang pada catatan yang sama; buat pengajuan baru dengan nomor PG baru dan rujuk nomor PG sebelumnya.',
                'steps' => [
                    [
                        'icon' => '⏱️',
                        'title' => 'Catat aktivitas alat',
                        'description' => 'Pilih unit, jelaskan kegiatan, lalu tekan Mulai aktivitas. Tanggal dan jam mulai dicatat otomatis oleh server. Saat shift berakhir, buka aktivitas yang sedang berjalan, catat hour meter selesai jika diminta, unggah foto, lalu tekan Selesaikan shift. Shift yang berakhir setelah tengah malam tetap memakai tanggal mulai.',
                        'links' => [
                            ['label' => 'Catat aktivitas', 'url' => route('work-logs.create')],
                            ['label' => 'Lihat riwayat saya', 'url' => route('work-logs.index')],
                        ],
                    ],
                    [
                        'icon' => '🚜',
                        'title' => 'Kelola kendaraan dan unit',
                        'description' => 'Daftarkan kendaraan dan unit alat berat sebelum dipakai di lapangan. Perbarui data yang berubah dan nonaktifkan aset yang tidak lagi digunakan agar riwayat perjalanan dan aktivitas tetap tersimpan.',
                        'links' => [
                            ['label' => 'Kendaraan', 'url' => route('vehicles.index')],
                            ['label' => 'Data unit', 'url' => route('equipment.index')],
                        ],
                    ],
                    [
                        'icon' => '🧾',
                        'title' => 'Catat pengeluaran',
                        'description' => 'Isi kategori, jumlah, dan keterangan untuk pengeluaran hari ini. Tanggal mengikuti server, dan foto nota atau bukti transaksi wajib diunggah.',
                        'links' => [
                            ['label' => 'Catat pengeluaran', 'url' => route('expenses.create')],
                            ['label' => 'Lihat pengeluaran saya', 'url' => route('expenses.index')],
                        ],
                    ],
                    [
                        'icon' => '📦',
                        'title' => 'Kelola pesanan pelanggan',
                        'description' => 'Buat pesanan dengan data pelanggan, material, jumlah, harga, persentase DP, dan dasar jumlah yang ditagihkan. Keuangan mencatat setiap penerimaan DP atau pembayaran dengan memilih metode Transfer atau Tunai dan mengunggah bukti pembayaran. Anda dapat melihat status DP terpenuhi atau belum, tetapi tidak dapat melihat nominal pembayaran atau bukti transfer/kuitansi. Perjalanan hanya bisa dimulai setelah DP terpenuhi.',
                        'links' => [
                            ['label' => 'Buat pesanan', 'url' => route('delivery-orders.create')],
                            ['label' => 'Lihat pesanan', 'url' => route('delivery-orders.index')],
                        ],
                    ],
                    [
                        'icon' => '↗',
                        'title' => 'Catat pemasukan di luar pesanan',
                        'description' => 'Gunakan menu Pemasukan lainnya untuk uang masuk yang tidak terkait pesanan pelanggan. Isi asal, tanggal, jumlah, dan foto bukti. Keuangan harus meninjau catatan sebelum nilainya masuk laporan kas. Jika ditolak, buat catatan baru dan sebutkan nomor PM catatan sebelumnya pada keterangannya; catatan lama tetap tersimpan.',
                        'links' => [
                            ['label' => 'Catat pemasukan lain', 'url' => route('other-incomes.create')],
                            ['label' => 'Lihat status pemasukan', 'url' => route('other-incomes.index')],
                        ],
                    ],
                    [
                        'icon' => '🚚',
                        'title' => 'Laporkan muat-bongkar',
                        'description' => 'Buat satu catatan untuk setiap kendaraan/perjalanan, termasuk bila beberapa kendaraan berangkat pada hari yang sama. Pilih pesanan yang DP-nya sudah terpenuhi, kendaraan terdaftar, dan nama sopir/operator. Tanggal mulai ditetapkan otomatis. Saat mulai, ambil foto tiket dan muatan sebelum berangkat langsung dari kamera. Setelah muatan diterima, ambil foto saat tiba dan setelah serah-terima dalam satu formulir, lalu selesaikan perjalanan. Dasar jumlah tagihan mengikuti pesanan: jumlah bongkar diterima, jumlah muatan keluar, atau jumlah yang Anda konfirmasi manual. Pendapatan baru dihitung setelah Keuangan memeriksa bukti dan menyetujui jumlahnya. Jika dikembalikan, baca catatan Keuangan, perbaiki data atau foto yang diminta, lalu ajukan ulang. Anda mengisi harga serta DP dalam pesanan; pembayaran pelanggan dicatat Keuangan.',
                        'links' => [
                            ['label' => 'Catat perjalanan', 'url' => route('deliveries.create')],
                            ['label' => 'Lihat perjalanan', 'url' => route('deliveries.index')],
                        ],
                    ],
                    [
                        'icon' => '💸',
                        'title' => 'Ajukan dan pertanggungjawabkan dana',
                        'description' => 'Untuk kebutuhan mendadak, sopir/operator menghubungi Manager Lapangan. Pilih Operasional Lapangan atau Pengeluaran Lainnya, isi jumlah, kebutuhan dan data pelapor/kendaraan bila perlu. Atur rekening pencairan jika belum tersimpan. Setelah Keuangan menyetujui dan mencairkan dana, isi jumlah yang benar-benar dipakai dan unggah foto nota pada nomor PG yang sama. Jika ditolak, ajukan permintaan baru dengan nomor PG baru dan rujuk nomor pengajuan sebelumnya.',
                        'links' => [
                            ['label' => 'Ajukan dana operasional', 'url' => route('fund-requests.create')],
                            ['label' => 'Isi rekening pencairan', 'url' => route('payout-account.edit')],
                            ['label' => 'Lihat status dana', 'url' => route('fund-requests.index')],
                        ],
                    ],
                    [
                        'icon' => '🔔',
                        'title' => 'Periksa status pengajuan',
                        'description' => 'Buka Notifikasi atau daftar aktivitas, perjalanan, pengeluaran, dan dana untuk melihat status. Ikuti catatan Keuangan: pengeluaran dan aktivitas dapat diedit saat masih menunggu pada tanggal pencatatan, atau diajukan ulang satu kali pada tanggal yang sama jika ditolak. Pemasukan lain yang ditolak harus dicatat sebagai transaksi baru dengan nomor PM lama di keterangan. Permintaan dana yang ditolak harus dibuat sebagai pengajuan baru dengan nomor PG baru.',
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
                'roleAvatar' => '💼',
                'intro' => 'Verifikasi nilai pendapatan dari perjalanan yang selesai, buat invoice dari perjalanan yang disetujui, catat penerimaan pembayaran pelanggan beserta metode dan buktinya, kelola penggajian, tinjau pengajuan keuangan, serta pantau laporan usaha. Manager Lapangan mengisi pesanan dan data operasional. Keuangan memverifikasi nilai pendapatan, tetapi tidak mengubah data lapangan atau membuat pesanan.',
                'quickLinks' => [
                    ['label' => 'Buku Kas', 'url' => route('reports.ledger'), 'icon' => 'BK'],
                    ['label' => 'Pemasukan', 'url' => route('customer-invoices.index'), 'icon' => 'PM'],
                    ['label' => 'Piutang Customer', 'url' => route('delivery-orders.index'), 'icon' => 'PT'],
                    ['label' => 'Pengeluaran', 'url' => route('expenses.index'), 'icon' => 'PG'],
                    ['label' => 'Pengajuan Dana', 'url' => route('fund-requests.index'), 'icon' => 'DA'],
                    ['label' => 'Penggajian', 'url' => route('payrolls.index'), 'icon' => 'GJ'],
                ],
                'notice' => 'Aktivitas alat otomatis disetujui setelah Manager menyelesaikan shift, dan hour meter langsung diperbarui. Keuangan dapat membaca detail aktivitas dan bukti foto, tetapi tidak mengubah atau menyetujuinya. Untuk pendapatan perjalanan, periksa kesesuaian tarif, jumlah ditagihkan, dan foto tiket, muatan, kedatangan, serta serah-terima. Setujui nilai yang sesuai atau kembalikan dengan catatan perbaikan; hanya perjalanan yang disetujui masuk laporan dan dapat ditagihkan. Keuangan memeriksa data, tetapi Manager tetap bertanggung jawab mengubah data lapangan. Untuk setiap DP atau pembayaran pelanggan, pilih metode Transfer atau Tunai, lalu catat tanggal, nominal, serta bukti transfer atau kuitansi/serah-terima tunai. Jika foto perjalanan diganti oleh pengunggah awal pada tanggal pertama foto itu diunggah, waktu dan nama pengunggah terbaru akan diperbarui otomatis. Foto bukti wajib disimpan saat mencatat pembayaran pengeluaran dan pencairan dana, baik transfer maupun tunai. Pengembalian sisa di atas Rp0 juga wajib memiliki foto bukti; pengembalian Rp0 dikecualikan. Pengajuan pengeluaran Direktur tersedia melalui bagian dan filter khusus pada halaman Pengeluaran. Saat meminta perbaikan pengajuan lain, tulis catatan yang jelas agar pengaju tahu apa yang perlu dilengkapi.',
                'steps' => [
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
                        'description' => 'Manager Lapangan membuat pesanan beserta harga dan persentase DP. Buka rincian pesanan, periksa detail kesepakatan, lalu catat setiap penerimaan DP atau pembayaran sebagai transaksi terpisah dengan memilih Transfer atau Tunai dan mengunggah bukti pembayaran. Sistem menahan perjalanan sampai DP terpenuhi dan membatasi pembayaran berikutnya sesuai nilai perjalanan yang sudah disetujui Keuangan. Setelah invoice dibuat, alokasikan nominal penerimaan secara manual ke invoice terkait; satu pembayaran dapat dibagi ke beberapa invoice dan sisanya tetap belum dialokasikan.',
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
                        'description' => 'Setujui atau tolak pengajuan dari Direktur/Manager Lapangan, lalu catat satu kali pencairan dengan foto bukti transfer atau kuitansi serah-terima tunai. Jika pengajuan ditolak, pemohon perlu membuat pengajuan baru dengan nomor PG baru; catatan penolakan lama tetap tersimpan. Untuk audit bulanan, pilih bulan pada Monitoring LPJ. Periksa foto nota, cocokkan pemakaian dan sisa dana, catat pengembalian beserta foto bukti jika jumlahnya di atas Rp0, lalu tutup LPJ yang valid.',
                        'links' => [
                            ['label' => 'Buka permintaan dana', 'url' => route('fund-requests.index')],
                        ],
                    ],
                    [
                        'icon' => '💳',
                        'title' => 'Catat pembayaran pengeluaran',
                        'description' => 'Setelah pengeluaran disetujui dan dibayar, catat tanggal dan foto bukti pembayaran. Untuk pembayaran tunai, unggah foto kuitansi atau serah-terima.',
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
                        'description' => 'Perbarui kategori biaya dan anggaran bulanan. Kendaraan dan unit dikelola Manager Lapangan. Kode kategori duplikat ditolak dan transaksi lama tetap tercatat pada riwayat.',
                        'links' => [
                            ['label' => 'Kategori biaya', 'url' => route('expense-categories.index')],
                            ['label' => 'Anggaran', 'url' => route('budgets.index')],
                        ],
                    ],
                    [
                        'icon' => '📊',
                        'title' => 'Pantau dan unduh laporan',
                        'description' => 'Pilih periode mingguan atau bulanan untuk melihat pendapatan perjalanan yang disetujui, uang pelanggan yang diterima, pemasukan lain yang disetujui, biaya, pencairan, pemakaian LPJ, dan pengembalian sisa dana. Komponen kas ditampilkan terpisah agar DP tidak dihitung sebagai penjualan dan transaksi tidak terhitung ganda.',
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
                'intro' => 'Lihat ringkasan pemasukan dan pengeluaran usaha serta ringkasan total penggajian, dan ajukan pengeluaran serta kirim LPJ melalui akun Direktur.',
                'quickLinks' => [
                    ['label' => 'Laporan usaha', 'url' => route('reports.index'), 'icon' => 'RP'],
                    ['label' => 'Pengeluaran Direktur', 'url' => route('expenses.create'), 'icon' => 'PG'],
                    ['label' => 'Ajukan dana', 'url' => route('fund-requests.create'), 'icon' => 'DA'],
                    ['label' => 'LPJ saya', 'url' => route('fund-requests.index'), 'icon' => 'LPJ'],
                ],
                'notice' => 'Laporan bersifat baca-saja. Ringkasan penggajian hanya menampilkan total tanpa nama atau rincian gaji karyawan. Persetujuan, transfer, dan penutupan LPJ ditangani Keuangan. Setiap pengajuan memiliki nomor PG otomatis untuk memudahkan pelacakan.',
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
                        'description' => 'Untuk biaya operasional yang dicatat langsung, gunakan formulir pengeluaran Direktur dan isi kategori, jumlah, tanggal, serta keterangan. Foto nota/bukti transaksi wajib diunggah. Saat pengeluaran dibayar, Keuangan juga wajib mencatat foto bukti pembayaran. Keuangan akan meninjau pengajuan; laporan dan pengeluaran usaha lainnya tetap hanya dapat dilihat.',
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
