# Konteks Proyek — Redesign Web PRIMKOP Pullahta Hankam

Dokumen ini mencatat implementasi yang tersedia, keputusan proyek, dan hal yang masih perlu dikonfirmasi koperasi.

## Stack dan Struktur

- Backend memakai PHP `^8.3`, Laravel `^13.17`, Filament `^5.11`, dan Livewire. Frontend memakai Blade, Tailwind CSS `^4` dan Vite `^8`. Panel Filament berada di `/admin`.
- Konfigurasi contoh aplikasi memakai MySQL. Tes PHPUnit memakai SQLite `:memory:` sesuai `phpunit.xml`. Rute web ada di `routes/web.php`.

## Fitur yang Tersedia

### Beranda dan konten publik

- **Pengurus dinamis.** Admin mengatur kelompok, urutan, periode, dan atasan. Atasan harus berasal dari periode yang sama, dan hubungan pelaporan tidak boleh membentuk siklus. Arsip menonaktifkan semua pengurus pada periode yang dipilih. Halaman Tentang mengambil pengurus aktif dan relasi atasannya dari database. Lihat `app/Models/Pengurus.php`, `app/Filament/Resources/Penguruses/`, `routes/web.php`, dan `resources/views/about/index.blade.php`.
- **Pengaturan Situs.** Tersedia tiga tab, yaitu **Kontak dan footer**, **Banner beranda**, dan **Tentang**. Pengaturan tersimpan di `SiteSetting` dan dibaca bersama nilai bawaan. Banner mendukung 1–5 gambar dengan urutan yang dapat diatur. Dua gambar atau lebih tampil sebagai slider, satu gambar tampil statis, dan jika tidak ada gambar yang bisa dimuat, beranda memakai gambar bawaan. Lihat `app/Filament/Pages/PengaturanSitus.php`, `app/SiteContent.php`, `resources/views/welcome.blade.php`, dan `resources/js/landing/hero-slider.js`.
- **Jumlah anggota beranda.** Angka berasal dari anggota berstatus aktif. Di bawah 10 tampil angka tepat, dari 10 sampai 49 dibulatkan ke bawah ke kelipatan 5, dan mulai 50 ke kelipatan 10. Hasil pembulatan memakai akhiran `+`. Lihat `app/AnggotaCount.php`, `app/SiteContent.php`, dan `tests/Feature/SiteContentTest.php`.
- **Error dan validasi.** Halaman error HTML di luar panel admin memakai templat kustom untuk 403, 404, 419, 429, 500, dan 503 dengan kode status asli. Validasi berbahasa Indonesia memakai locale `id` serta pesan khusus pada sejumlah form. Lihat `bootstrap/app.php`, `resources/views/errors/page.blade.php`, `lang/id/validation.php`, dan `tests/Feature/ErrorPagesAndValidationTest.php`.

### Katalog, pesanan, dan berita

- **Katalog.** Produk aktif memiliki halaman detail. Produk nonaktif atau tidak ditemukan menghasilkan 404. Deskripsi produk berupa teks biasa hingga 2.000 karakter dan tampilan publik mempertahankan baris baru. Lihat `app/Filament/Resources/Produks/ProdukResource.php`, `app/Http/Controllers/ProductController.php`, dan `resources/views/products/show.blade.php`.
- **Checkout.** Keranjang disimpan di `localStorage` dengan kunci `primkop.cart.v1`. Saat tamu menambah produk, pilihan sementara disimpan di sesi dan dimasukkan ke keranjang setelah masuk. Checkout memeriksa produk aktif dan mencatat pesanan beserta item dalam satu transaksi database. Status awal `baru` dan `metode_bayar` bernilai `null`. Setelah berhasil, anggota diarahkan ke detail dan keranjang dikosongkan. Admin memproses status di `/admin/pesanan`. Lihat `resources/js/modules/cart-store.js`, `resources/js/cart.js`, `app/Http/Controllers/CartController.php`, `app/Checkout.php`, dan `app/Filament/Resources/Pesanans/`.
- **Berita.** RichEditor menyimpan gambar isi di disk `public` dalam `berita/isi`. Format yang diizinkan JPG, PNG, dan WebP hingga 2 MB. Isi disanitasi, tautan memakai `rel="noopener noreferrer"`, dan teks lama dirender sebagai paragraf aman. Slug dibuat unik saat berita dibuat dan dapat diubah manual. Edit judul tanpa mengganti foto mempertahankan sampul dan gambar isi di detail publik. Tinggi maksimum gambar 320 px di pratinjau editor dan 480 px di isi publik. Lihat `app/AdminNews.php`, `app/DatabaseNewsSource.php`, `app/Filament/Resources/Beritas/`, `resources/css/news-detail.css`, dan `tests/Feature/AdminNewsTest.php`.

### Simpanan, pinjaman, dan laporan

- **Koreksi simpanan.** Admin mencatat transaksi pembalik dengan jenis, nominal, anggota, dan tanggal yang sama serta arah yang berlawanan. Tautan unik `koreksi_dari_id` mengizinkan satu koreksi per transaksi asli. Pembalik tidak dapat dikoreksi dan koreksi yang akan membuat saldo negatif ditolak. Aksi **Ubah catatan** hanya menyunting keterangan. Lihat `app/AdminSavings.php`, `app/Models/SimpananTransaksi.php`, dan `app/Filament/Resources/SimpananTransaksis/`.
- **Pengajuan tarik sukarela.** Anggota bisa mengajukan penarikan dan melihat statusnya. Saldo tersedia dikurangi nominal pengajuan `menunggu`. Kanit USIPA aktif memutuskan pengajuan dan Admin dapat memantaunya. Persetujuan membuat satu transaksi tarik sukarela yang terhubung melalui `pengajuan_tarik_simpanan_id`. Penolakan tidak membuat transaksi. Koreksi transaksi dari pengajuan yang disetujui mengembalikan saldo, sementara status pengajuan tetap `disetujui`. Lihat `app/Http/Controllers/AnggotaController.php`, `app/AdminSavingsWithdrawal.php`, `app/Models/PengajuanTarikSimpanan.php`, `app/Filament/Resources/PengajuanTariks/`, dan `tests/Feature/AdminSavingsWithdrawalTest.php`.
- **Perlu tindakan.** Kartu **Pengajuan tarik** menghitung pengajuan berstatus `menunggu` dan membuka daftar Pengajuan Tarik pada tab Menunggu. Badge sidebar Pengajuan Tarik memakai hitungan status yang sama. Lihat `app/AdminOverview.php`, `app/Filament/Widgets/AdminActions.php`, `resources/views/filament/widgets/admin-actions.blade.php`, dan `app/Filament/Resources/PengajuanTariks/PengajuanTarikResource.php`.
- **Pinjaman flat.** `LoanSimulator` menghitung jasa bulanan dari pokok awal dikalikan tarif per bulan. Pada jadwal pencairan, sisa pembulatan pokok masuk ke angsuran terakhir. Tarif per jenis berasal dari `bunga_persen_per_bulan` di tabel `pinjaman_jenis` dan disalin ke pengajuan. Lihat `app/LoanSimulator.php`, `app/Models/PinjamanJenis.php`, `app/LoanApplication.php`, dan `app/AdminLoans.php`.

### Alur pengajuan pinjaman dan pencatatan angsuran

1. **Pengajuan anggota.** Toko, USIPA, dan USIPA Khusus memakai satu formulir. Jalur yang mewajibkan akad menggunakan slot `akad_document` yang sudah ada dan menerima PDF, JPG, atau PNG. Khusus USIPA Khusus di atas Rp50 juta, form asuransi dan foto selfie ahli waris wajib diunggah melalui dua slot terpisah. Nominal Rp50 juta masih memakai syarat standar. Masing-masing file maksimal 2 MB dan disimpan di disk privat. Form menyembunyikan serta mengosongkan slot tambahan saat syarat nominal atau jenis berubah.
2. **Pemeriksaan dan pencairan.** Kanit unit memeriksa kelengkapan berkas terlebih dahulu, lalu Juru Bayar memeriksa kecukupan gaji atau tunjangan. Toko dan USIPA masuk status `disetujui` setelah lolos pemeriksaan Juru Bayar. USIPA Khusus menunggu persetujuan Ketua sebelum masuk status tersebut. Kanit unit mencatat tanggal pencairan aktual setelah dana disalurkan di luar aplikasi, lalu status menjadi `berjalan` dan jadwal angsuran dibuat. Antrean petugas memakai hak akses yang sama dan menerima pembaruan melalui kanal privat sesuai role atau unit.
3. **Penolakan.** Kanit bisa menolak berkas tidak lengkap. Penolakan dari Juru Bayar atau Ketua masuk status `menunggu_penolakan_kanit` dengan `rejected_by`, `rejection_requested_by`, dan `rejection_note`. Kanit unit memfinalkan status `ditolak`, mengisi `rejection_reason`, dan tercatat pada `ditolak_oleh`. Anggota melihat alasan final. Audit persetujuan unit lama dipakai sebagai bukti pemeriksaan berkas saat migrasi. Riwayat keputusan final dan audit pembayaran lama tetap dipertahankan.
4. **Angsuran dan pelunasan.** Potongan gaji atau tunjangan serta penyerahan dana dilakukan di luar aplikasi melalui Juru Bayar. Kanit unit memverifikasi pembayaran. Jalur biasa mencatat pokok dan jasa jadwal per periode. Jalur lunas sekaligus mencatat sisa pokok dan satu kali jasa bulan tanggal bayar, dengan jasa nol jika periode itu sudah dibayar. Jalur tenor maju mencatat angsuran biasa dan tambahan pokok, mempertahankan jasa flat dari pokok awal dan besaran reguler untuk periode berikutnya, lalu mengurangi jumlah periode tersisa. Angsuran terakhir disesuaikan dengan sisa pokok. Riwayat angsuran yang sudah dibayar dipertahankan. Ketika pokok habis, status menjadi `lunas`. Portal anggota menampilkan status dan riwayat.

**Konfirmasi koperasi.** Lengkapi aturan Bank BJB sebelum mengaktifkan `filament.loan_bjb_requirements`. Konfirmasi format dan pengelolaan foto selfie ahli waris, kebutuhan beberapa berkas dalam satu kategori, apakah jasa flat berubah setelah tambahan pokok, serta penetapan Kanit sebagai petugas pencatatan angsuran sesuai alur sekarang. Tiga slot unggahan saat ini menerima satu berkas per kategori.
- **Ekspor dan impor.** Admin dapat mengekspor anggota, transaksi simpanan, SHU per anggota, dan pesanan sebagai XLSX. Kanit USIPA aktif mengimpor setoran simpanan dari Excel atau CSV. Impor simpanan dan SHU menampilkan hasil pemeriksaan dalam pratinjau sebelum Konfirmasi. Lihat `app/Http/Controllers/AdminXlsxExportController.php`, `routes/web.php`, `app/SavingsCsvImporter.php`, dan `app/ShuCsvImporter.php`.
- **SHU.** Perhitungan dilakukan di luar aplikasi. Sistem mengimpor hasil per anggota dan tahun dengan templat tetap yang ditentukan oleh `ShuCsvImporter`. Nilai `total_shu` dari file dipertahankan. Selisih maksimal Rp10 dari jumlah SHU komponen diterima dan dicatat sebagai rekonsiliasi internal. Periode draf hanya tersedia di admin. Setelah ditetapkan, daftar tahun dan detail tersedia bagi anggota dan tahun terkunci dari impor ulang. Lihat `app/ShuCsvImporter.php`, `app/Filament/Resources/ShuPeriodes/`, dan `app/MemberOverview.php`.

## Konvensi UI Admin

- Tab berbentuk pil. Pada tab yang memiliki ikon, ikon hanya tampil saat tab aktif. Gaya global input dan tombol serta aturan tab ada di `resources/css/filament/admin/theme.css`, yang dimuat oleh `app/Providers/Filament/AdminPanelProvider.php`.
- Form Produk memakai dua kartu, **Informasi produk** serta **Foto dan status**. Lihat `app/Filament/Resources/Produks/ProdukResource.php` dan `tests/Feature/AdminCatalogTest.php`.
- Uji perubahan CSS global di semua halaman admin, termasuk tabel Pinjaman pada beberapa lebar layar. Riwayat `theme.css` menunjukkan aturan `table-layout: fixed` dan lebar kolom Pinjaman pernah ditambahkan lalu dicabut (`0985296` dan `c64c3ff`). Kerusakan visual yang dilaporkan saat itu belum diverifikasi dari tes.

## Keputusan dan Batas

- Admin dapat mengubah status anggota. Fitur hapus anggota dinonaktifkan di `app/Filament/Resources/Anggotas/AnggotaResource.php` dan dicakup oleh `tests/Feature/AdminPanelTest.php`.
- Stok produk ditunda dan belum ada di skema katalog. Produk rokok atau tembakau dikeluarkan dari katalog dan tidak ditambahkan kembali. Lihat `config/product_catalog.php`, `database/migrations/2026_11_09_022857_create_cooperative_tables.php`, dan `tests/Feature/ProductCatalogTest.php`.
- Alur proyek menempatkan pembayaran dan pengambilan pesanan di koperasi. Checkout hanya mencatat pesanan dan menampilkan petunjuk pengambilan di Def.MART serta konfirmasi pembayaran saat pengambilan. Jam dan praktik di lokasi belum diverifikasi. Lihat `app/Checkout.php`, `app/Http/Controllers/CartController.php`, dan `resources/views/cart/index.blade.php`.
- Ketentuan proyek menyamakan besaran Simpanan Pokok untuk semua anggota. Seeder memakai nominal pokok yang sama untuk anggota demo. Besaran resmi dan penerapannya untuk anggota riil belum diverifikasi. Penarikan biasa dan pengajuan tarik hanya tersedia untuk Simpanan Sukarela. Lihat `database/seeders/CooperativeDemoSeeder.php`, `app/AdminSavings.php`, dan `app/AdminSavingsWithdrawal.php`.

## Menunggu Konfirmasi Koperasi

Ketentuan resmi berikut belum diverifikasi.

- **Pinjaman.** Plafon dan tenor maksimal Toko masih perlu dikonfirmasi. Seeder demo memakai Rp10 juta dan 12 bulan untuk Toko. Aturan mentor menetapkan USP maksimal Rp15 juta dan 10 bulan serta USP Khusus maksimal Rp100 juta dan 36 bulan. Jasa flat per bulan adalah Toko 2%, USP 1%, dan USP Khusus 1%. Format resmi potong gaji, kebutuhan asuransi, dan istilah margin murabahah untuk USP Khusus masih perlu dikonfirmasi.
- **Simpanan.** Besaran Simpanan Wajib dan pihak yang menetapkan, aturan tarik sukarela termasuk minimum tarik, batas per periode dan saldo minimum tersisa, serta pencairan saat pensiun, pindah, atau keluar.
- **Pesanan.** Jam dan prosedur pengambilan, metode pembayaran yang diterima, dan penanda pesanan sudah dibayar di admin.
- **SHU, pengurus, dan hosting.** Arti komponen “Jasa Sipa Angg” dan “Jasa Sipa Sus”, susunan pengurus terbaru, serta hosting dan deployment.

## Aturan Kerja

- Jalankan tes dengan `php -d memory_limit=512M vendor/bin/phpunit`. Pertahankan cakupan dan kekuatan asersi tes yang ada.
- Gunakan `npm run dev` saat mengembangkan aset dengan server Vite. Gunakan `npm run build` untuk memperbarui aset terkompilasi saat server Vite tidak dipakai. Jika tampilan belum berubah, periksa apakah halaman masih memakai hasil build lama. Lihat `package.json` dan `vite.config.js`.
- Jalankan migrasi atau seeder pada database lokal hanya dengan izin. Jangan jalankan `migrate:fresh` atau `db:wipe` pada data manual. Jangan ubah `.env`, login, mengisi captcha, atau mereset kata sandi. Jangan commit atau push tanpa instruksi.
- Pakai data demo fiktif. Nama maupun NIP/NRP anggota asli tidak boleh dimasukkan ke dokumentasi, tes, atau data demo.
- Koordinasikan perubahan view dan CSS sisi anggota dengan rekan yang mengerjakannya di branch lain. Lingkup kerja di sini mencakup backend, panel admin, dan halaman publik.
