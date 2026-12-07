# NKM Finance - CV Nadia Karya Mandiri

Web app internal CV Nadia Karya Mandiri untuk pencatatan aktivitas alat berat, perjalanan, dan pengeluaran operasional. Dibangun dengan Laravel, Blade, dan MySQL/MariaDB; antarmuka responsif untuk browser HP maupun desktop.

## Fitur saat ini

- Login internal tanpa pendaftaran publik.
- Peran `finance`, `owner`, dan `operator`, dengan akses berbeda untuk keuangan, pemantauan, dan input lapangan.
- Keuangan mengelola akun pengguna (membuat akun, mengubah peran/status, dan mengatur ulang kata sandi); meninjau pengeluaran dan aktivitas alat; mencatat pembayaran; mengelola anggaran, data unit/kategori, serta riwayat audit; dan melihat laporan serta mengekspor CSV. Pada menu muat-bongkar, Keuangan melihat daftar ringkas berdasarkan tanggal lalu membuka catatan untuk memeriksa foto bukti dan waktu penerimaannya; rincian pesanan serta penyelesaian perjalanan dikelola Manager Lapangan.
- Direktur dapat melihat laporan usaha dan seluruh pengeluaran dalam mode baca-saja, mencatat pengeluaran Direktur, serta mengajukan dan memantau permintaan dana dan LPJ miliknya. Direktur tidak menyetujui transaksi, mengelola akun, atau mengakses catatan operasional lapangan.
- Manager Lapangan (`operator`) mengelola pesanan dan pembayaran pelanggan serta mencatat aktivitas alat, pengeluaran, perjalanan muat-bongkar, dan permintaan dana. Sopir/operator menghubungi Manager Lapangan untuk kebutuhan mendadak; Manager mengajukan dana dan mencatat pelapor serta kendaraan terkait.
- Perjalanan muat-bongkar dicatat tiga tahap: tiket dan muatan sebelum berangkat, foto saat tiba, lalu foto setelah bongkar/serah terima. Operator dapat menggunakan kamera langsung atau upload file foto JPG/PNG/WebP (maksimal 5 MB); koneksi internet diperlukan untuk mengirim setiap tahap. Catatan baru muncul untuk Keuangan setelah keempat foto lengkap. Manager Lapangan dapat mengganti foto miliknya pada hari perjalanan; waktu unggah dan nama pengunggah terbaru terlihat oleh Keuangan serta diperbarui otomatis saat halaman terbuka.
- Input aktivitas unit dan pengeluaran dengan foto bukti. Jika bukti pengeluaran tidak tersedia, pengaju wajib menulis alasannya.
- Pengajuan baru berstatus menunggu; keuangan dapat menyetujui atau menolak dengan catatan.
- Pencarian dan filter pengeluaran/aktivitas berdasarkan kata kunci, status, unit, kategori, dan rentang tanggal; kondisi filter tetap dipertahankan saat berpindah halaman.
- Notifikasi dalam aplikasi memberi tahu pengguna Keuangan aktif tentang pengajuan baru dan operator tentang keputusan serta catatan tinjauan; jumlah belum dibaca diperbarui otomatis.
- Pengaju dapat memperbaiki pengajuan yang masih menunggu; perubahan tercatat dan Keuangan diberi notifikasi untuk meninjau ulang.
- Pengajuan yang ditolak dapat diperbaiki dan diajukan ulang sebagai catatan baru; riwayat penolakan lama tetap tersimpan.
- Aktivitas lintas tengah malam menggunakan tanggal mulai sebagai tanggal laporan dan menampilkan durasi serta tanggal selesai.
- Data pengeluaran, aktivitas alat, dan muat-bongkar dibatasi untuk Manager Lapangan yang mengajukannya; Keuangan dapat melihat seluruh data operasional sesuai tugasnya.
- Data unit dan kategori dapat dinonaktifkan tanpa menghapus transaksi historis.
- Keuangan dapat mengimpor daftar unit baru melalui CSV kompatibel Excel setelah memeriksa pratinjau; kode duplikat ditolak dan data unit lama tidak ditimpa.
- Anggaran bulanan per kategori dibandingkan dengan pengeluaran yang disetujui; dashboard memberi peringatan saat realisasi mendekati atau melewati batas.
- Pembayaran pengeluaran yang disetujui dicatat terpisah dari keputusan persetujuan, termasuk tanggal dan referensi pembayaran.
- Manager Lapangan dan Direktur dapat meminta dana sebelum berbelanja; hanya Keuangan yang menyetujui, mencatat pencairan transfer/tunai, dan memverifikasi pertanggungjawaban. Permintaan memakai nomor global otomatis `PG-001`, `PG-002`, dan seterusnya, dengan kategori Operasional Lapangan atau Pengeluaran Lainnya. Screenshot transfer dapat dilampirkan sebagai bukti pencairan. Bukti foto atau alasan tanpa foto wajib disertakan untuk pertanggungjawaban; sisa dana harus direkonsiliasi, sedangkan kelebihan biaya diajukan melalui penggantian biaya terpisah. Keuangan dapat memantau LPJ per bulan; pengembalian sisa dana yang diverifikasi dicatat sebagai uang masuk.
- Manager Lapangan dapat mengelola rekening pencairannya sendiri. Nomor rekening disimpan terenkripsi dan hanya ditampilkan kepada Manager Lapangan terkait serta Keuangan.
- Keuangan dapat membuka riwayat transaksi per Manager Lapangan, termasuk pengeluaran, permintaan dana, bukti, dan keterangan jika foto tidak tersedia.
- Unit dengan hour meter dapat dipantau berdasarkan jam operasi; catatan servis memperbarui jadwal perawatan berikutnya.
- Riwayat audit mencatat perubahan penting dan hanya dapat dilihat oleh Keuangan.
- Ringkasan biaya bulanan per kategori/unit/hari dan unduhan CSV untuk tim keuangan.
- Antarmuka responsif dengan navigasi dan kontrol yang konsisten, serta umpan balik saat formulir sedang diproses.

## Menjalankan lokal

Persyaratan: PHP 8.3+, Composer, Node.js/npm, dan MySQL atau MariaDB.

1. Salin `.env.example` menjadi `.env`, lalu isi `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` untuk database lokal.
2. Pasang dependensi PHP dan frontend:

   ```sh
   composer install
   npm.cmd install
   ```

3. Siapkan aplikasi:

   ```sh
   php artisan key:generate
   php artisan migrate --seed
   npm.cmd run build
   ```

4. Buat akun Keuangan pertama:

   ```sh
   php artisan app:create-user --name="Nama Keuangan" --email="finance@example.com" --role=finance
   ```

   Perintah akan meminta password secara tersembunyi dan meminta konfirmasi. Jangan menaruh password di argumen command.

5. Masuk sebagai Keuangan dan buka menu **Pengguna** untuk membuat akun Keuangan, Direktur, dan Manager Lapangan. Keuangan juga mengatur **Data unit**, kategori biaya, dan anggaran. Migrasi mengubah akun Admin lama menjadi Keuangan tanpa menghapus akun atau riwayatnya; perubahan ini tidak dapat dibatalkan otomatis karena sistem tidak dapat membedakan akun Keuangan lama dari akun hasil konversi. Seeder hanya menambahkan kategori pengeluaran awal; tidak membuat unit contoh.

6. Jalankan server lokal:

   ```sh
   php artisan serve
   ```

## Pemeriksaan

```sh
php artisan test
vendor/bin/pint --dirty
npm.cmd run build
composer audit --locked
```

Pengujian otomatis memakai SQLite in-memory agar tidak menyentuh database kerja. Jalankan migrasi dan uji alur utama lagi di MySQL sebelum rilis.

## Checklist sebelum operasional

- Isi unit berdasarkan daftar resmi perusahaan; jangan menggunakan data contoh sebagai data produksi.
- Buat akun terpisah untuk setiap staf dan bagikan kata sandi sementara melalui kanal yang aman.
- Uji input, bukti transaksi, penolakan, pengajuan ulang, persetujuan, laporan dan ekspor bersama operator serta keuangan.
- Uji notifikasi pengajuan baru, keputusan, tautan menuju daftar terkait, dan penanda sudah dibaca untuk setiap peran.
- Uji pencatatan pembayaran, peringatan anggaran, koreksi pengajuan, dan akses riwayat audit dengan akun yang sesuai.
- Untuk unit yang memakai hour meter, uji pembacaan awal/akhir, persetujuan aktivitas, pencatatan servis, dan jadwal servis berikutnya.
- Pastikan tanggal shift lintas tengah malam mengikuti tanggal mulai shift.
- Latih Operator mengikuti tiga tahap bukti perjalanan, mengganti foto yang keliru pada hari yang sama, dan Keuangan membuka catatan per tanggal untuk memeriksa empat foto beserta waktu unggah terbaru.

## Kesiapan produksi dan backup

### Hostinger Unlimited

- Berdasarkan rincian hPanel yang dikonfirmasi pemilik, paket aktif sampai 7 Desember 2028 menyediakan PHP 8.3, MariaDB 10.5, cron, dan GitHub auto-deployment; resource tercatat 50 GB, 2 CPU core, 3 GB memory, dan 60 PHP workers. Pemeriksaan SSH mengonfirmasi PHP CLI 8.3.37 dan Composer 2.9.8 tersedia.
- Repository `Jolaaja/MiningFinanceSystem` memakai branch `main`. Wizard impor Node.js mendeteksi Vite, Node.js, dan output `dist`; daftar presetnya tidak menyediakan Laravel/PHP. Jangan deploy aplikasi Laravel melalui wizard tersebut atau memilih `Lainnya` dengan asumsi itu mengubah runtime menjadi PHP.
- Untuk Laravel di shared hosting, gunakan Git untuk mengambil source ke direktori aplikasi di luar `public_html`, lalu SSH untuk Composer dan perintah Artisan. Root website tetap `public_html`: salin hanya isi folder Laravel `public` ke sana dan sesuaikan jalur pada `public_html/index.php` dengan versi Laravel yang dipakai. Jangan publikasikan `.env`, `app`, `vendor`, atau source aplikasi.
- SSH sudah aktif. `mysqldump`, `mysql`, dan `sftp` tersedia pada shell hosting, tetapi `node` dan `npm` tidak tersedia di sana. Build aset di komputer atau pipeline CI dengan Node 22 dan `npm run build`; hasil Laravel Vite harus tersedia di `public/build` (bukan `dist`). Direktori `public/build` diabaikan Git, jadi sertakan hasil build secara terpisah saat deployment.
- Git push hanya memperbarui source code; Composer, migrasi, build aset, cache Laravel, dan penyalinan isi `public` ke `public_html` tetap perlu ditangani. Database produksi, environment, domain/SSL, dan prosedur backup/pemulihan harus disiapkan serta diuji sebelum rilis. Backup harian Hostinger bukan pengganti uji pemulihan database dan foto bukti.

- Atur `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` ke domain HTTPS, `SESSION_SECURE_COOKIE=true`, dan kredensial MySQL/MariaDB melalui panel hosting atau secret store. Jangan menyalin `.env` lokal ke repository.
- Karena root website memakai `public_html`, pastikan direktori aplikasi tetap di luar root tersebut dan direktori `storage` serta `bootstrap/cache` dapat ditulis oleh aplikasi.
- Bukti transaksi berada di `storage/app/private`; pastikan penyimpanan tersebut persisten dan aksesnya tidak dipublikasikan.
- Backup aplikasi mengarsipkan database MySQL/MariaDB dan `storage/app/private`, mengenkripsi arsip dengan AES-256-GCM, mengirimnya melalui SFTP dengan verifikasi host ketat, lalu membersihkan backup berumur lebih dari 30 hari. Backup lokal terenkripsi disimpan di `storage/app/backups`; berkas SQL dan arsip sementara tidak terenkripsi dibersihkan setelah pembuatan.
- Siapkan akun SFTP pada penyimpanan yang terpisah dari hosting aplikasi, buat direktori tujuan, pasang SSH public key untuk akun tersebut, dan simpan private key serta `known_hosts` yang sidik jarinya telah diverifikasi di server aplikasi. Batasi akses key dan direktori tujuan; jangan kirim private key atau encryption key melalui chat.
- Buat kunci enkripsi 32 byte secara lokal dengan `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"`. Simpan hasil 64 karakter tersebut di secret store aplikasi sebagai `BACKUP_ENCRYPTION_KEY`, dan simpan salinan pemulihannya secara terpisah dan aman. Kehilangan kunci ini membuat backup tidak dapat dibuka.
- Isi secret berikut pada konfigurasi hosting (jangan commit nilainya): `BACKUP_ENCRYPTION_KEY`, `BACKUP_SFTP_HOST`, `BACKUP_SFTP_PORT`, `BACKUP_SFTP_USERNAME`, `BACKUP_SFTP_IDENTITY_FILE`, `BACKUP_SFTP_KNOWN_HOSTS_FILE`, dan `BACKUP_SFTP_REMOTE_PATH`. Bila executable tidak berada di `PATH`, atur juga `BACKUP_MYSQLDUMP_BINARY`, `BACKUP_MYSQL_BINARY`, dan `BACKUP_SFTP_BINARY`.
- Jadwal Laravel berjalan setiap hari pukul 02.00 sesuai `APP_TIMEZONE`. Aktifkan cron hosting agar scheduler dipanggil setiap menit:

  ```sh
  * * * * * cd /path/ke/aplikasi && php artisan schedule:run >> /dev/null 2>&1
  ```

- Setelah secret dan direktori SFTP disiapkan, uji `php artisan app:create-application-backup`. Perintah gagal dengan pesan yang jelas jika executable, izin, key, fingerprint host, database, atau koneksi SFTP belum siap. Periksa file terenkripsi di tujuan off-site serta `storage/logs/application-backup.log` setiap hari.
- Sebelum go-live dan secara berkala, buat database uji kosong pada server MySQL yang terisolasi serta tentukan direktori bukti baru yang belum ada dan berada di luar `storage/app/private` maupun `public`. Jalankan:

  ```sh
  php artisan app:verify-application-backup storage/app/backups/application-backup-YYYYMMDD-HHMMSS.zip.enc --database=finance_restore_test --files=/path/terpisah/finance-evidence-restore
  ```

  Akun database aplikasi harus boleh membuat tabel di database uji. Perintah menolak database aktif dan direktori bukti yang sudah ada, lalu memulihkan kedua jenis data ke target terisolasi. Periksa hasilnya sebelum menghapus database dan direktori uji sesuai prosedur operasional.
- Kamera langsung memakai live camera API browser; halaman harus memakai HTTPS dan perangkat harus memberi izin kamera. Operator juga dapat memilih file foto dari perangkat, sehingga sumber dan waktu pengambilan foto tidak dapat dibuktikan secara kriptografis. Timestamp adalah waktu server menerima file, bukan bukti lokasi maupun waktu pengambilan.
- Setelah konfigurasi hosting siap, jalankan:

  ```sh
  php artisan migrate --force
  php artisan db:seed --force
  php artisan optimize:clear
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
  ```

  Jangan gunakan `migrate:fresh` pada database berisi data.

Penyediaan hosting dan backup produksi belum dapat diverifikasi dari repository ini; lakukan tes koneksi, upload bukti, backup, dan restore pada akun hosting yang sebenarnya sebelum go-live.
