# Mining Finance System

Web app internal untuk pencatatan aktivitas alat berat dan pengajuan pengeluaran operasional. Dibangun dengan Laravel, Blade, dan MySQL/MariaDB; antarmuka responsif untuk browser HP maupun desktop.

## Fitur saat ini

- Login internal tanpa pendaftaran publik.
- Peran `admin`, `finance`, dan `operator`.
- Input aktivitas unit dan pengeluaran dengan foto bukti. Jika bukti pengeluaran tidak tersedia, pengaju wajib menulis alasannya.
- Pengajuan baru berstatus menunggu; keuangan dapat menyetujui atau menolak dengan catatan.
- Riwayat aktivitas dan pengeluaran dibatasi untuk pengaju; keuangan dapat melihat seluruh data.
- Data unit, ringkasan biaya bulanan per kategori/unit/hari, dan unduhan CSV untuk tim keuangan.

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

4. Buat akun pertama (gunakan peran `admin`):

   ```sh
   php artisan app:create-user --name="Nama Admin" --email="admin@example.com" --role=admin
   ```

   Perintah akan meminta password secara tersembunyi dan meminta konfirmasi. Jangan menaruh password di argumen command.

5. Jalankan server lokal:

   ```sh
   php artisan serve
   ```

## Pemeriksaan

```sh
php artisan test
vendor/bin/pint --dirty
npm.cmd run build
```

Jangan commit `.env`, kredensial database, password pengguna, atau foto bukti operasional. Untuk hosting, atur `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, database MySQL/MariaDB, dan web root ke folder `public`.
