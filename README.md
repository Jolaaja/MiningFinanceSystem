# NKM Finance - CV Nadia Karya Mandiri

Web app internal CV Nadia Karya Mandiri untuk pencatatan aktivitas alat berat, perjalanan, dan pengeluaran operasional. Dibangun dengan Laravel, Blade, dan MySQL/MariaDB; antarmuka responsif untuk browser HP maupun desktop.

## Fitur saat ini

- Login internal tanpa pendaftaran publik.
- Peran `admin`, `finance`, dan `operator`.
- Administrator dapat membuat akun, mengatur peran, menonaktifkan akun, dan mereset kata sandi staf.
- Input aktivitas unit dan pengeluaran dengan foto bukti. Jika bukti pengeluaran tidak tersedia, pengaju wajib menulis alasannya.
- Pengajuan baru berstatus menunggu; keuangan dapat menyetujui atau menolak dengan catatan.
- Pencarian dan filter pengeluaran/aktivitas berdasarkan kata kunci, status, unit, kategori, dan rentang tanggal; kondisi filter tetap dipertahankan saat berpindah halaman.
- Notifikasi dalam aplikasi memberi tahu keuangan tentang pengajuan baru dan operator tentang keputusan serta catatan tinjauan; jumlah belum dibaca diperbarui otomatis.
- Pemilik dapat memperbaiki pengajuan yang masih menunggu; perubahan tercatat dan keuangan diberi notifikasi untuk meninjau ulang.
- Pengajuan yang ditolak dapat diperbaiki dan diajukan ulang sebagai catatan baru; riwayat penolakan lama tetap tersimpan.
- Aktivitas lintas tengah malam menggunakan tanggal mulai sebagai tanggal laporan dan menampilkan durasi serta tanggal selesai.
- Riwayat aktivitas dan pengeluaran dibatasi untuk pengaju; keuangan dapat melihat seluruh data.
- Data unit dan kategori dapat dinonaktifkan tanpa menghapus transaksi historis.
- Anggaran bulanan per kategori dibandingkan dengan pengeluaran yang disetujui; dashboard memberi peringatan saat realisasi mendekati atau melewati batas.
- Pembayaran pengeluaran yang disetujui dicatat terpisah dari keputusan persetujuan, termasuk tanggal dan referensi pembayaran.
- Unit dengan hour meter dapat dipantau berdasarkan jam operasi; catatan servis memperbarui jadwal perawatan berikutnya.
- Riwayat audit mencatat perubahan penting dan hanya dapat dilihat oleh administrator atau keuangan.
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

4. Buat akun administrator pertama:

   ```sh
   php artisan app:create-user --name="Nama Admin" --email="admin@example.com" --role=admin
   ```

   Perintah akan meminta password secara tersembunyi dan meminta konfirmasi. Jangan menaruh password di argumen command.

5. Masuk sebagai administrator, buka menu **Pengguna** untuk membuat akun finance dan operator, lalu buka **Data unit** untuk memasukkan unit yang benar-benar dipakai perusahaan. Seeder hanya menambahkan kategori pengeluaran awal; tidak membuat unit contoh.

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
- Latih petugas keuangan untuk meninjau catatan yang menunggu dan menindaklanjuti catatan yang ditolak.

## Kesiapan produksi dan backup

- Atur `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` ke domain HTTPS, `SESSION_SECURE_COOKIE=true`, dan kredensial MySQL/MariaDB melalui panel hosting atau secret store. Jangan menyalin `.env` lokal ke repository.
- Arahkan document root ke folder `public`; pastikan direktori `storage` dan `bootstrap/cache` dapat ditulis oleh aplikasi.
- Bukti transaksi berada di `storage/app/private`; pastikan penyimpanan tersebut persisten dan aksesnya tidak dipublikasikan.
- Jadwalkan backup database **dan** `storage/app/private`. Contoh backup manual MySQL (password diminta secara interaktif):

  ```sh
  mysqldump -h HOST -u USER -p mining_finance_system > mining-finance-backup.sql
  ```

- Uji pemulihan backup di lingkungan terpisah sebelum mulai operasional. Backup yang belum pernah diuji pemulihannya belum bisa dianggap siap.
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
