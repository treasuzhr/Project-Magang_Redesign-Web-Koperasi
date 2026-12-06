# Konteks Proyek — Redesign Web PRIMKOP Pullahta Hankam

Panduan ringkas bagi seluruh anggota tim dan alat bantu pengembangan untuk proyek redesign situs web **PRIMKOP Pullahta Hankam** (Koperasi Pusdatin Kemhan).

---

## 1. Ringkasan Proyek & Stack

- **Tujuan:** Redesign portal publik, portal anggota, dan panel admin koperasi.
- **Backend & Admin:** PHP `^8.3`, Laravel `^13.17` (`v13.32.0` terpasang), Filament `^5.11` + Livewire untuk `/admin`, Laravel Tinker `^3.0`.
- **Frontend:** Blade, Tailwind CSS `^4.0.0` (`@tailwindcss/vite`), Vite `^8.0.0` (`laravel-vite-plugin` `^3.1`).
- **Database:** MySQL (konfigurasi di `config/database.php`).
- **Pengujian:** PHPUnit `^12.5.12` menggunakan SQLite `:memory:` (`phpunit.xml`). Jalankan `php artisan test` (jika memori habis: `php -d memory_limit=512M vendor/bin/phpunit`).

---

## 2. Struktur Singkat Proyek

- **Model:** `app/Models/` (`User`, `Anggota`, `SimpananTransaksi`, `Pinjaman`, `PinjamanJenis`, `Angsuran`, `Pesanan`, `PesananItem`, `Produk`, `Kategori`, `Berita`, `Dokumen`, `ShuPeriode`, `ShuKomponen`, `ShuAnggota`, trait `Concerns/DeletesUploadedPhoto`).
- **Admin Filament:** `app/Providers/Filament/AdminPanelProvider.php`, `app/Filament/Resources/`, `app/Filament/Pages/` (`Dashboard`, `AkunSaya`), `app/Filament/Widgets/`, serta service layer `app/Admin*.php`.
- **Controller & Routing:** `app/Http/Controllers/` (`AuthController`, `LoginCaptchaController`, `PasswordController`, `AnggotaController`, `ProductController`, `CartController`, `Admin*`), `app/Http/Middleware/`, dan `routes/web.php`.
- **View Publik & Anggota:**
  - Publik: `resources/views/layouts/public.blade.php`, `welcome.blade.php`, `login.blade.php`, `about/`, `contact/`, `news/`, `products/`, `cart/`.
  - Anggota: `resources/views/layouts/anggota.blade.php`, `resources/views/anggota/`, `resources/views/components/anggota/`.
- **Seeder Demo:** `database/seeders/CooperativeDemoSeeder.php` (dipanggil oleh `DatabaseSeeder.php`, diblokir di `production`).
- **Konfigurasi Sesi:** `config/session.php` dan `app/Http/Middleware/EnforceSessionLifetime.php`.
- **Checklist Deployment:** `docs/DEPLOYMENT-CHECKLIST.md`.

---

## 3. Aturan Wajib Pengembangan

- **Jangan menyentuh `.env`.**
- **Jangan menjalankan `migrate:fresh`, `db:wipe`, atau seeder pada database lokal.**
- **Migration baru** boleh dibuat, tetapi **tidak dijalankan** kecuali diminta secara eksplisit.
- **Jangan login, mengisi captcha, mereset password, atau memakai browser otomatis untuk masuk.**
- Jika verifikasi visual tidak memungkinkan, wajib tulis **"belum diverifikasi visual"**.
- **Jangan `commit` atau `push`.**
- Setiap tugas diakhiri dengan **`php artisan test`** dan **`npm run build`**.
- Laporkan hasil kerja **per nomor** mengenai apa yang diubah dan apa yang tidak diubah.
- Seluruh UI berbahasa Indonesia.
- Gaya visual: lembut, editorial, dominan hijau tua (`#0e3b2b` / `#193d2b`, `#4C7A10`, `#f7f8f3`), tidak mencolok.

---

## 4. Pembagian Kerja

- **Branch `feat/backend-database`:** backend, panel admin (`/admin`), dan halaman publik.
- **Branch `feat/redesign-anggota`:** tampilan halaman anggota oleh rekan tim. **Jangan mengubah view, CSS, atau JS anggota** (`resources/views/anggota/`, `resources/views/components/anggota/`, `resources/views/layouts/anggota.blade.php`, beserta aset CSS/JS anggota terkait) kecuali diminta.

---

## 5. Keputusan yang Sudah Diambil (Berdasarkan Kode)

- **Login & Captcha:** Login menggunakan `NIP/NRP`, kata sandi, dan captcha gambar GD 6 karakter alfanumerik (`AuthController`, `LoginCaptchaController`) dengan rate limiting. Hanya `admin` dan `anggota` berstatus `aktif` yang dapat masuk.
- **Pendaftaran Anggota:** Anggota didaftarkan oleh admin (`AdminMemberAccounts::create`); tidak ada registrasi mandiri.
- **Tidak Ada Hapus Anggota:** `AnggotaResource::canDelete()` mengembalikan `false`. Anggota berhenti diubah statusnya menjadi `keluar`, `pensiun`, atau `pindah` disertai `tanggal_keluar` (`Anggota::STATUSES`).
- **Imutabilitas Simpanan:** Transaksi simpanan tidak boleh diubah atau dihapus (`AdminResource`). Koreksi dilakukan dengan membuat transaksi lawan bernilai sama beserta alasan (`AdminSavings::correct`).
- **Penarikan Simpanan:** Pencatatan penarikan hanya untuk jenis `sukarela` dan tidak boleh melebihi saldo jenis tersebut (`AdminSavings::record`).
- **Impor & Penetapan SHU:** SHU dihitung manual di luar sistem dan diimpor per anggota melalui pratinjau dan konfirmasi. Hasil berada di `shu_anggotas` per periode/tahun; admin menetapkan periode (`AdminShu::establish`) hingga berstatus `ditetapkan` dan terkunci permanen. Halaman anggota hanya menampilkan periode yang sudah ditetapkan. `parameter['report']['savings_breakdown']` menyimpan pemisahan Simpanan Pokok/Wajib yang dipakai oleh halaman rincian anggota.
- **Reset Password oleh Admin:** Admin mengetikkan password baru secara langsung dan menandai `must_change_password = true`, sehingga anggota wajib menggantinya saat login pertama (`AdminMemberAccounts::resetPassword`, `RequirePasswordChange`).
- **Batas Sesi:** Idle admin `30` menit dan anggota `60` menit, batas absolut `480` menit (8 jam), cookie berakhir saat browser ditutup (`config/session.php`, `EnforceSessionLifetime`).
- **Produk Tembakau:** Tidak ditampilkan di situs (tidak ada produk tembakau/rokok pada katalog aktif maupun data demo).
- **Data Demo Fiktif:** `CooperativeDemoSeeder` hanya memakai identitas fiktif (`DEMO-...`, NIP `900000000000000001` dst.); jangan pernah menyalin nama atau NIP asli.

---

## 6. Menunggu Konfirmasi Pihak Koperasi (Jangan Diasumsikan Final)

- Besaran simpanan wajib dan aturannya.
- Aturan penarikan simpanan (saldo minimum, frekuensi, dan alur persetujuan).
- Mekanisme pembayaran simpanan saat anggota pensiun, pindah, atau keluar.
- Plafon dan tenor pinjaman Toko serta Usipa (termasuk Usipa Khusus).
- Format resmi file potong gaji.

---

## 7. Rencana Berikutnya

1. Editor berita dengan dukungan gambar sisipan.
2. Halaman detail produk.
3. Pengajuan tarik simpanan sukarela oleh anggota (backend dan admin oleh jalur backend/admin; tampilan oleh rekan tim).
4. Impor SHU per anggota dari Excel.
5. Koreksi ganda transaksi simpanan.
6. Pembaruan dependensi sebelum deployment (menindaklanjuti temuan `composer audit` di `docs/DEPLOYMENT-CHECKLIST.md`).
