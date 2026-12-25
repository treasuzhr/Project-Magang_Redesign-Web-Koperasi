# Struktur Folder dan File `koperasi-redesign`

Panduan ini membantu kamu mencari kode untuk halaman publik, portal anggota, panel admin dan pengurus, serta struktur database. Semua path di bawah ini relatif terhadap folder `koperasi-redesign`.

## Peta folder

```text
koperasi-redesign/
├── app/
│   ├── Events/                    Notifikasi perubahan data
│   ├── Filament/                  Halaman, tabel, dan aksi di panel /admin
│   ├── Http/                      Controller, middleware, dan validasi request
│   ├── Models/                    Model Eloquent dan relasi database
│   ├── Providers/                 Registrasi aplikasi dan panel admin
│   ├── Rules/                     Aturan validasi khusus proyek
│   └── *.php                      Logika bisnis dan kelas pendukung
├── bootstrap/                     Inisialisasi Laravel dan cache konfigurasi
├── config/                        Pengaturan framework dan nilai bawaan proyek
├── database/
│   ├── factories/                 Pembuatan data contoh untuk pengujian
│   ├── migrations/                Riwayat pembuatan dan perubahan skema
│   └── seeders/                   Pengisian data awal atau demo
├── docs/                          Panduan teknis proyek
├── lang/id/                       Terjemahan bahasa Indonesia
├── public/                        Titik masuk web dan aset yang dilayani browser
├── resources/
│   ├── css/                       Sumber stylesheet proyek
│   ├── js/                        Sumber JavaScript proyek
│   ├── templates/                 Templat dokumen akad
│   └── views/                     Templat Blade untuk antarmuka
├── routes/                        Rute web, kanal realtime, dan perintah Artisan
├── storage/                       Berkas aplikasi, log, dan cache saat aplikasi berjalan
├── tests/                         Pengujian PHP dan JavaScript
├── node_modules/                  Dependensi frontend yang dipasang oleh npm
└── vendor/                        Dependensi PHP yang dipasang oleh Composer
```

## Dari URL sampai tampilan

Halaman publik dan portal anggota umumnya mengikuti alur `URL → routes/web.php → controller atau fungsi rute → logika bisnis/model → view Blade`. Panel `/admin` memakai `AdminPanelProvider` untuk mendaftarkan Resource, Page, dan Widget Filament. Logika bisnis dapat dipakai bersama oleh controller dan komponen panel.

| File atau folder | Fungsi |
| --- | --- |
| [`public/index.php`](../public/index.php) | Titik masuk permintaan web ke Laravel. |
| [`bootstrap/app.php`](../bootstrap/app.php) dan [`bootstrap/providers.php`](../bootstrap/providers.php) | Menyiapkan aplikasi, routing, middleware, dan provider. |
| [`routes/web.php`](../routes/web.php) | Mendaftarkan URL publik, login, portal anggota, keranjang, checkout, serta beberapa endpoint admin seperti ekspor. |
| [`routes/channels.php`](../routes/channels.php) | Mendefinisikan otorisasi kanal broadcast privat. |
| [`routes/console.php`](../routes/console.php) | Mendefinisikan perintah Artisan khusus proyek. |
| [`app/Http/Controllers/`](../app/Http/Controllers/) | Menerima permintaan HTTP dan mengembalikan view, redirect, respons data, atau file. |
| [`app/Http/Middleware/`](../app/Http/Middleware/) | Menangani pemeriksaan role, kewajiban ganti kata sandi, masa sesi, cache halaman privat, dan locale admin. |
| [`app/Http/Requests/StoreLoanApplicationRequest.php`](../app/Http/Requests/StoreLoanApplicationRequest.php) | Memvalidasi input pengajuan pinjaman. |
| [`app/Providers/Filament/AdminPanelProvider.php`](../app/Providers/Filament/AdminPanelProvider.php) | Mengatur panel `/admin`, navigasi, tampilan, dan penemuan kelas Filament. |
| [`app/Filament/Resources/`](../app/Filament/Resources/) | Mengatur daftar, formulir, halaman detail, dan aksi data per fitur. `Pages/` berisi layar tiap Resource dan `RelationManagers/` menangani tabel data terkait. |
| [`app/Filament/Pages/`](../app/Filament/Pages/) | Halaman panel seperti Rekap Mart, Monitoring Ketua, Akun Saya, dan Pengaturan Situs. |
| [`app/Filament/Widgets/`](../app/Filament/Widgets/) | Kartu statistik, grafik, dan daftar yang perlu ditindaklanjuti pada dashboard. |
| [`app/Filament/Support/`](../app/Filament/Support/) dan [`app/Filament/Concerns/`](../app/Filament/Concerns/) | Kode bersama panel, termasuk filter tanggal, aksi ekspor, unggahan gambar, dan penyegaran tabel antrean. |

## File utama per fitur

### Halaman publik dan akun

| File atau folder | Fungsi |
| --- | --- |
| [`resources/views/welcome.blade.php`](../resources/views/welcome.blade.php), [`about/`](../resources/views/about/), [`contact/`](../resources/views/contact/), [`news/`](../resources/views/news/) | Tampilan Beranda, Tentang, Kontak, daftar berita, dan detail berita. |
| [`resources/views/layouts/public.blade.php`](../resources/views/layouts/public.blade.php), [`navbar.blade.php`](../resources/views/components/navbar.blade.php), [`footer.blade.php`](../resources/views/components/footer.blade.php) | Susunan halaman publik dan komponen navigasi yang dipakai bersama. |
| [`SiteContent.php`](../app/SiteContent.php), [`AnggotaCount.php`](../app/AnggotaCount.php), [`PengaturanSitus.php`](../app/Filament/Pages/PengaturanSitus.php) | Membaca konten website, menyiapkan angka anggota aktif untuk beranda, dan menyediakan pengaturan situs di panel. |
| [`PengurusResource.php`](../app/Filament/Resources/Penguruses/PengurusResource.php), [`Pengurus.php`](../app/Models/Pengurus.php), [`organization-node.blade.php`](../resources/views/components/organization-node.blade.php) | Mengelola data pengurus, relasi struktur organisasi, dan tampilan tiap simpul organisasi. |
| [`AdminNews.php`](../app/AdminNews.php), [`DatabaseNewsSource.php`](../app/DatabaseNewsSource.php), [`BeritaResource.php`](../app/Filament/Resources/Beritas/BeritaResource.php) | Menangani pengelolaan berita dan penyediaan berita dari database untuk halaman publik. |
| [`AuthController.php`](../app/Http/Controllers/AuthController.php), [`LoginCaptchaController.php`](../app/Http/Controllers/LoginCaptchaController.php), [`PasswordController.php`](../app/Http/Controllers/PasswordController.php), [`AuthenticatedSessions.php`](../app/AuthenticatedSessions.php) | Menangani login, CAPTCHA, perubahan kata sandi, dan sesi setelah autentikasi. |
| [`User.php`](../app/Models/User.php), [`Anggota.php`](../app/Models/Anggota.php), [`AdminMemberAccounts.php`](../app/AdminMemberAccounts.php), [`AdminLoanOfficerAccounts.php`](../app/AdminLoanOfficerAccounts.php) | Mewakili akun dan profil anggota serta menangani pengelolaan akun anggota dan petugas. Layar panelnya ada di [`Anggotas/`](../app/Filament/Resources/Anggotas/) dan [`AkunPetugas/`](../app/Filament/Resources/AkunPetugas/). |

### Portal anggota dan layanan koperasi

| Fitur | File utama dan kegunaannya |
| --- | --- |
| Dashboard anggota | [`AnggotaController.php`](../app/Http/Controllers/AnggotaController.php) menangani permintaan portal. [`MemberOverview.php`](../app/MemberOverview.php) menyiapkan data anggota. [`dashboard.blade.php`](../resources/views/anggota/dashboard.blade.php), [`layouts/anggota.blade.php`](../resources/views/layouts/anggota.blade.php), dan [`components/anggota/`](../resources/views/components/anggota/) menyusun UI. |
| Simpanan | [`SimpananTransaksi.php`](../app/Models/SimpananTransaksi.php) mewakili transaksi simpanan. [`AdminSavings.php`](../app/AdminSavings.php) menangani pencatatan dan koreksi. [`SavingsCsvImporter.php`](../app/SavingsCsvImporter.php) memproses impor setoran. Layar admin ada di [`SimpananTransaksis/`](../app/Filament/Resources/SimpananTransaksis/) dan layar anggota di [`anggota/simpanan/`](../resources/views/anggota/simpanan/). |
| Penarikan simpanan | [`AnggotaController.php`](../app/Http/Controllers/AnggotaController.php) menangani pengajuan anggota. [`PengajuanTarikSimpanan.php`](../app/Models/PengajuanTarikSimpanan.php) memuat jenis dan status pengajuan. [`AdminSavingsWithdrawal.php`](../app/AdminSavingsWithdrawal.php) menangani persetujuan atau penolakan melalui [`PengajuanTariks/`](../app/Filament/Resources/PengajuanTariks/). Form anggota ada di [`simpanan-tarik.blade.php`](../resources/views/anggota/partials/simpanan-tarik.blade.php) dengan interaksi dari [`simpanan-tarik.js`](../resources/js/modules/simpanan-tarik.js). |
| Pinjaman | [`LoanApplication.php`](../app/LoanApplication.php) menangani pembuatan pengajuan. [`LoanSimulator.php`](../app/LoanSimulator.php) menghitung simulasi dan [`LoanWorkflow.php`](../app/LoanWorkflow.php) memuat aturan alur pinjaman. [`AdminLoans.php`](../app/AdminLoans.php) menangani aksi petugas. UI tersedia di [`anggota/pinjaman/`](../resources/views/anggota/pinjaman/) dan [`Pinjamans/`](../app/Filament/Resources/Pinjamans/). |
| Angsuran | [`Angsuran.php`](../app/Models/Angsuran.php) mewakili jadwal dan pembayaran. [`AngsuransRelationManager.php`](../app/Filament/Resources/Pinjamans/RelationManagers/AngsuransRelationManager.php) menampilkan dan menyediakan aksi angsuran di detail pinjaman. [`AdminLoans.php`](../app/AdminLoans.php) menjalankan perubahan data pembayaran. |
| Akad pinjaman | [`LoanAkadTemplate.php`](../app/LoanAkadTemplate.php) menyiapkan templat [`akad-murabahah.docx`](../resources/templates/akad-murabahah.docx). [`AdminLoanDocumentController.php`](../app/Http/Controllers/AdminLoanDocumentController.php) melayani akses berkas akad untuk petugas. |
| SHU | [`ShuCsvImporter.php`](../app/ShuCsvImporter.php) membaca hasil SHU dari file impor. [`AdminShu.php`](../app/AdminShu.php) menangani pengelolaan data SHU. [`ShuPeriodes/`](../app/Filament/Resources/ShuPeriodes/) menyediakan halaman admin. [`anggota/shu/`](../resources/views/anggota/shu/) menampilkan daftar periode dan rincian anggota. |
| Dokumen anggota | [`Dokumen.php`](../app/Models/Dokumen.php) mewakili data dokumen. [`AdminDocuments.php`](../app/AdminDocuments.php) dan [`DokumenResource.php`](../app/Filament/Resources/Dokumens/DokumenResource.php) menangani pengelolaan di panel. [`AnggotaController.php`](../app/Http/Controllers/AnggotaController.php) melayani akses lihat dan unduh dari portal. |

### Mart dan fitur admin pendukung

| Fitur | File utama dan kegunaannya |
| --- | --- |
| Katalog Mart | [`ProductController.php`](../app/Http/Controllers/ProductController.php) melayani katalog dan detail produk. [`DatabaseProductSource.php`](../app/DatabaseProductSource.php) menyediakan data produk dari database. Tampilan ada di [`resources/views/products/`](../resources/views/products/). |
| Pengelolaan produk | [`AdminCatalog.php`](../app/AdminCatalog.php), [`ProductCsvImporter.php`](../app/ProductCsvImporter.php), [`ProdukResource.php`](../app/Filament/Resources/Produks/ProdukResource.php), dan [`KategoriResource.php`](../app/Filament/Resources/Kategoris/KategoriResource.php) menangani produk, kategori, impor, harga, dan stok. |
| Keranjang dan checkout | [`CartController.php`](../app/Http/Controllers/CartController.php) menangani permintaan keranjang dan checkout. [`cart-store.js`](../resources/js/modules/cart-store.js) menyimpan keranjang di browser. [`Checkout.php`](../app/Checkout.php) memeriksa stok dan mencatat pesanan beserta itemnya. |
| Status pesanan | [`AdminOrders.php`](../app/AdminOrders.php) menangani perubahan status serta pengembalian stok saat pembatalan. [`PesananResource.php`](../app/Filament/Resources/Pesanans/PesananResource.php) menyediakan aksi di panel. Anggota melihat pesanan di [`anggota/pesanan/`](../resources/views/anggota/pesanan/). |
| Rekap dan monitoring | [`MonitoringMart.php`](../app/Filament/Pages/MonitoringMart.php) menyiapkan data rekap dengan filter tanggal dan [`monitoring-mart.blade.php`](../resources/views/filament/pages/monitoring-mart.blade.php) menampilkannya. [`MonitoringKetua.php`](../app/Filament/Pages/MonitoringKetua.php) menangani halaman monitoring Ketua. |
| Impor dan ekspor | [`ImportFile.php`](../app/ImportFile.php) menyediakan pembacaan file bersama. [`MemberWorkbookImporter.php`](../app/MemberWorkbookImporter.php) memproses impor anggota. [`AdminXlsxExportController.php`](../app/Http/Controllers/AdminXlsxExportController.php) menghasilkan ekspor XLSX. Controller `Admin…TemplateController.php` di [`Controllers/`](../app/Http/Controllers/) menyediakan templat unduhan per fitur. |
| Dashboard dan realtime | [`AdminOverview.php`](../app/AdminOverview.php) menyediakan data dashboard admin. [`app/Events/`](../app/Events/) berisi event perubahan data. [`MemberRealtime.php`](../app/MemberRealtime.php) menangani respons penyegaran bagian portal. Klien browser ada di [`member-realtime.js`](../resources/js/member-realtime.js) dan [`admin-queue.js`](../resources/js/filament/admin-queue.js). |

## Database dan berkas aplikasi

| File atau folder | Fungsi |
| --- | --- |
| [`app/Models/`](../app/Models/) | Model Eloquent mendefinisikan data, casting, dan relasi. Contohnya `Pinjaman` dengan `Angsuran`, `Pesanan` dengan `PesananItem`, serta `ShuPeriode` dengan `ShuAnggota`. |
| [`2026_11_09_022857_create_cooperative_tables.php`](../database/migrations/2026_11_09_022857_create_cooperative_tables.php) | Membuat tabel inti seperti anggota, simpanan, pinjaman, angsuran, SHU, produk, pesanan, berita, dan dokumen. |
| [`2026_12_19_000001_add_loan_workflow_to_cooperative_tables.php`](../database/migrations/2026_12_19_000001_add_loan_workflow_to_cooperative_tables.php) | Menambahkan struktur pendukung alur pinjaman dan peran petugas. |
| [`2026_12_21_100000_add_mart_stock_tracking.php`](../database/migrations/2026_12_21_100000_add_mart_stock_tracking.php) | Menambahkan struktur untuk pencatatan stok Mart. |
| [`2026_12_21_110000_add_jenis_to_pengajuan_tarik_simpanans_table.php`](../database/migrations/2026_12_21_110000_add_jenis_to_pengajuan_tarik_simpanans_table.php) | Menambahkan kolom jenis pengajuan untuk membedakan penarikan Sukarela dan Nabung. |
| [`database/factories/`](../database/factories/) | Menyediakan pola pembuatan data `User` dan `Anggota` untuk pengujian. |
| [`DatabaseSeeder.php`](../database/seeders/DatabaseSeeder.php) dan [`database/seeders/`](../database/seeders/) | Mengisi data awal atau demo. Seeder terpisah menyediakan data koperasi, kategori, pengurus, dan referensi gambar produk. |
| [`config/database.php`](../config/database.php) dan [`.env.example`](../.env.example) | Menentukan pengaturan koneksi yang dibaca dari environment serta menyediakan contoh variabel untuk setup lokal. |
| [`config/filesystems.php`](../config/filesystems.php) dan [`storage/`](../storage/) | Mengatur disk penyimpanan dan lokasi berkas. `storage/app/` menyimpan berkas aplikasi, `storage/framework/` berisi sesi, cache, atau view terkompilasi, dan `storage/logs/` berisi log. |

Untuk membuat ERD di MySQL Workbench, gunakan schema MySQL yang dipakai proyek melalui **Database → Reverse Engineer**. Diagram mengikuti struktur schema saat diambil, sehingga kolom baru muncul setelah migrasi terkait diterapkan pada database tersebut.

## Tampilan, konfigurasi, dan pengujian

| File atau folder | Fungsi |
| --- | --- |
| [`resources/views/`](../resources/views/) | Sumber templat Blade. `layouts/` berisi kerangka halaman, `components/` berisi elemen UI berulang, `anggota/` berisi layar portal, dan `filament/` berisi tampilan kustom panel. |
| [`resources/css/app.css`](../resources/css/app.css) dan [`theme.css`](../resources/css/filament/admin/theme.css) | Style utama aplikasi dan tema kustom Filament. CSS khusus fitur ada di [`resources/css/`](../resources/css/). |
| [`resources/js/app.js`](../resources/js/app.js), [`landing/`](../resources/js/landing/), [`modules/`](../resources/js/modules/) | Entry JavaScript dan interaksi seperti slider beranda, keranjang, simulasi pinjaman, chart SHU, serta formulir anggota. |
| [`public/assets/`](../public/assets/) dan [`public/images/`](../public/images/) | Menyimpan gambar bawaan untuk logo, banner, organisasi, berita, kategori, produk, dan demo. `public/css/`, `public/js/`, dan `public/fonts/` juga menampung aset Filament yang dilayani langsung. |
| [`config/`](../config/) | Pengaturan autentikasi, sesi, penyimpanan, queue, dan broadcasting serta nilai bawaan konten publik, gambar, berita, dan katalog. `.env` lokal menyediakan nilai sesuai lingkungan. |
| [`lang/id/validation.php`](../lang/id/validation.php) | Teks pesan validasi berbahasa Indonesia. |
| [`composer.json`](../composer.json) dan [`composer.lock`](../composer.lock) | Daftar dependensi PHP, skrip Composer, dan versi dependensi yang terkunci. |
| [`package.json`](../package.json), [`package-lock.json`](../package-lock.json), dan [`vite.config.js`](../vite.config.js) | Daftar dependensi dan skrip frontend, versi npm yang terkunci, serta pengaturan Vite untuk mengompilasi CSS dan JavaScript. |
| [`artisan`](../artisan) dan [`jalankan-demo.bat`](../jalankan-demo.bat) | Titik masuk perintah Laravel dan skrip Windows untuk menyiapkan sesi demo. |
| [`phpunit.xml`](../phpunit.xml) dan [`tests/Feature/`](../tests/Feature/) | Pengaturan PHPUnit dan pengujian alur lintas komponen, antara lain [`CheckoutTest.php`](../tests/Feature/CheckoutTest.php), [`AdminLoansTest.php`](../tests/Feature/AdminLoansTest.php), serta [`AdminSavingsWithdrawalTest.php`](../tests/Feature/AdminSavingsWithdrawalTest.php). PHPUnit memakai SQLite dalam memori sesuai konfigurasi proyek. |
| [`tests/Unit/`](../tests/Unit/) dan [`tests/simpanan-tarik.test.js`](../tests/simpanan-tarik.test.js) | Pengujian logika yang lebih kecil, misalnya hitungan pinjaman, penyimpanan keranjang, dan interaksi formulir tarik simpanan. |
| [`README.md`](../README.md), [`PROJECT-CONTEXT.md`](PROJECT-CONTEXT.md), [`MEMBER-REALTIME.md`](MEMBER-REALTIME.md), [`ADMIN-REALTIME.md`](ADMIN-REALTIME.md), dan [`DEPLOYMENT-CHECKLIST.md`](DEPLOYMENT-CHECKLIST.md) | Referensi setup, konteks implementasi, mekanisme realtime, dan deployment. |

## Mulai dari mana?

| Kalau ingin mencari… | Buka terlebih dahulu |
| --- | --- |
| URL dan controller halaman | `routes/web.php`, lalu cari nama URL atau nama rutenya. |
| Tampilan halaman publik atau anggota | `resources/views/` untuk Blade dan `resources/css/` atau `resources/js/` untuk style serta interaksinya. |
| Tombol, formulir, tabel, atau hak akses panel | Resource atau Page terkait di `app/Filament/`, lalu ikuti pemanggilan kelas logika bisnisnya. |
| Kolom dan relasi suatu tabel | Cari nama tabel di `database/migrations/` dan baca model terkait di `app/Models/`. |
| Perilaku yang diharapkan dari fitur | Cari nama fiturnya di `tests/Feature/` atau `tests/Unit/` dan baca skenario yang diuji. |
