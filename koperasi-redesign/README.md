# PRIMKOP Pullahta Hankam

Website koperasi untuk informasi publik, layanan anggota, dan pencatatan oleh petugas. Layanannya mencakup simpanan, pinjaman, Mart, SHU, dan dokumen.

**Repositori** (https://github.com/treasuzhr/Project-Magang_Redesign-Web-Koperasi)

## Yang perlu diinstal

- PHP **8.4**, Composer, dan MySQL. Aktifkan ekstensi `pdo_mysql` dan `gd`. PHPUnit juga memerlukan `pdo_sqlite`.
- Node.js **22.12 atau lebih baru**, beserta npm.

Paket serah terima berisi ZIP kode proyek dan file ekspor database MySQL. Ekstrak ZIP proyek, lalu buka terminal di folder `koperasi-redesign` yang berisi `artisan`.

## Instalasi dari ZIP dan database

1. Pasang dependensi dan buat konfigurasi lokal dari contoh.

   ```powershell
   composer install
   npm ci
   if (-not (Test-Path .env)) { Copy-Item .env.example .env }
   ```

2. Nyalakan MySQL dan impor file database dari paket serah terima ke database lokal baru. Isi `DB_DATABASE` di `.env` dengan nama database hasil impor. Sesuaikan `DB_USERNAME`, `DB_PASSWORD`, `DB_HOST`, dan `DB_PORT` dengan koneksi MySQL lokal. Gunakan `APP_URL=http://127.0.0.1:8000`.

3. Jalankan `php artisan key:generate` sekali jika `APP_KEY` masih kosong. Cek status migrasi, lalu siapkan tautan penyimpanan dan aset.

   ```powershell
   php artisan migrate:status
   php artisan storage:link
   npm run build
   ```

   Jika ada migrasi berstatus `Pending`, jalankan `php artisan migrate`. Perintah `migrate:fresh` menghapus tabel beserta datanya.

## Menjalankan aplikasi

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

Buka [127.0.0.1:8000](http://127.0.0.1:8000). Masuk lewat `/login`. Portal anggota ada di `/anggota`, dan panel petugas ada di `/admin`. Untuk live reload saat mengedit CSS atau JavaScript, jalankan `npm run dev` di terminal terpisah.

Untuk menjalankan pembaruan realtime dengan **Reverb**, atur `BROADCAST_CONNECTION=reverb` serta isi `REVERB_APP_ID`, `REVERB_APP_KEY`, dan `REVERB_APP_SECRET` di `.env`. Pertahankan pengaturan lokal dan rujukan `VITE_REVERB_*` dari `.env.example`. Setelah itu jalankan perintah berikut sebagai pengganti `php artisan serve`. Laravel memakai port `8000` dan Reverb memakai port `8080`.

```powershell
php artisan config:clear
npm run build
composer demo
```

## Masuk dengan akun dari database kiriman

Gunakan akun berikut setelah database kiriman diimpor. Kata sandi yang berlaku adalah kata sandi saat database diekspor dan disampaikan terpisah. Akun sudah tersedia di database, sehingga seeder tidak perlu dijalankan.

| Peran | Username |
| --- | --- |
| Admin Sistem | `admin` |
| Anggota fiktif 1 | `900000000000000002` |
| Kepala Unit Toko | `kanitoko` |
| Kepala Unit Simpan Pinjam Anggota | `kanitusipa` |
| Kepala Unit Simpan Pinjam Khusus | `kanitusipasus` |
| Juru Bayar | `jurubayar` |
| Ketua Primkop | `ketua` |
| Admin Toko | `admintoko` |

## Menjalankan tes

```powershell
php -d memory_limit=512M vendor/bin/phpunit
node --test tests/simpanan-tarik.test.js
```

PHPUnit memakai SQLite dalam memori sesuai `phpunit.xml`.
