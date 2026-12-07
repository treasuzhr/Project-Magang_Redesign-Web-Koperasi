# Konteks Proyek — Redesign Web PRIMKOP Pullahta Hankam

Dokumen ringkas tentang implementasi yang ada, keputusan proyek, pekerjaan yang perlu dirapikan, dan hal yang masih menunggu konfirmasi. Jangan menganggap kebijakan yang belum dikonfirmasi sebagai keputusan koperasi.

## Stack dan Struktur

- Backend/admin: PHP `^8.3`, Laravel `^13.17`, Filament `^5.11`, Livewire.
- Frontend: Blade, Tailwind CSS `^4`, Vite `^8`.
- Database aplikasi: MySQL; tes PHPUnit memakai SQLite `:memory:` dari `phpunit.xml`.
- Kode utama: `app/`, `routes/web.php`, `resources/views/`, `resources/js/`, `resources/css/`, `database/migrations/`, `database/seeders/`.
- Admin berada di `/admin`; halaman publik dan anggota menggunakan route serta view Laravel.

## Implementasi dan Keputusan Saat Ini

### Produk dan katalog

- Kategori, produk, atau gambar rokok/tembakau tidak boleh ditampilkan atau ditambahkan kembali. Pencarian kode saat ini tidak menemukan referensi rokok/tembakau/cigarette di konfigurasi katalog, seeder, view, atau kode katalog; aset produk demo yang dirujuk bersifat generik. Dasar keputusan proyek: PP 28/2024 Pasal 434 dan PP 109/2012 Pasal 30 terkait penjualan online produk tembakau.
- Produk aktif memiliki halaman detail; produk tidak aktif/tidak ditemukan menghasilkan 404. Admin dapat mengisi deskripsi teks biasa hingga 2.000 karakter; halaman publik menampilkan teks dengan aman dan mempertahankan baris baru.
- Skema produk berisi kategori, nama, harga, status aktif, foto, dan deskripsi. Tidak ada kolom atau mekanisme stok; stok tidak akan dibuat.
- Referensi kode: `config/product_categories.php`, `config/product_catalog.php`, `database/seeders/CooperativeDemoSeeder.php`, `app/DatabaseProductSource.php`, `app/Filament/Resources/Produks/ProdukResource.php`, `app/Http/Controllers/ProductController.php`, `resources/views/products/show.blade.php`.

### Keranjang, checkout, dan pesanan

- Keranjang belanja disimpan di browser melalui `localStorage` (`primkop.cart.v1`), bukan di tabel database. Saat tamu menambah produk, pilihan sementara disimpan di session; setelah login dan kembali ke keranjang, JavaScript menambahkan pilihan itu ke keranjang browser.
- Tombol **Buat pesanan** mengirim item ke `POST /checkout`. `Checkout::place()` memeriksa produk masih aktif, lalu dalam transaksi database membuat satu baris `pesanans` dan baris terkait di `pesanan_items`. Status awal `baru`; `metode_bayar` bernilai `null`. Tidak ada pemrosesan pembayaran online atau pengiriman pesanan ke WhatsApp di alur checkout.
- Setelah berhasil, anggota diarahkan ke detail pesanan dan keranjang browser dikosongkan. Tabel pesanan memang tersedia dan admin dapat melihat serta mengubah statusnya di `/admin/pesanan`. Apakah alur pencatatan/pemrosesan tersebut akan dipakai secara operasional belum diputuskan.
- Referensi kode: `resources/js/modules/cart-store.js`, `resources/js/cart.js`, `app/Http/Controllers/CartController.php`, `app/Checkout.php`, `app/Models/Pesanan.php`, `database/migrations/2026_11_09_022857_create_cooperative_tables.php`, `app/Filament/Resources/Pesanans/`.

### Berita

- Admin memakai RichEditor Filament; gambar isi disimpan pada disk `public` di `berita/isi`. Unggahan isi hanya JPG/PNG/WebP, maksimum 2 MB; SVG tidak diizinkan.
- Isi disanitasi sebelum ditampilkan, dengan elemen dan atribut terbatas; tautan memakai `rel="noopener noreferrer"`. Konten lama berbentuk teks biasa tetap diubah menjadi paragraf aman.
- Slug dibuat unik dari judul saat berita dibuat. Mengubah judul tidak mengubah slug yang tersimpan; admin tetap dapat mengubah slug secara manual.
- Pratinjau gambar editor dibatasi tinggi 320 px; gambar isi artikel publik maksimal 480 px dan responsif.
- Referensi kode: `app/Filament/Resources/Beritas/BeritaResource.php`, `app/AdminNews.php`, `app/DatabaseNewsSource.php`, `resources/views/news/show.blade.php`, `resources/css/filament/admin/theme.css`, `resources/css/news-detail.css`.

### SHU

- Perhitungan SHU dilakukan manual oleh koperasi di luar sistem. Admin mengimpor CSV per anggota per tahun melalui dua tahap: pratinjau, lalu Konfirmasi.
- Header template tetap: `nip, tahun, simpanan_pokok, simpanan_wajib, shu_simpanan_wajib, simpanan_sukarela, shu_simpanan_sukarela, jumlah_belanja, shu_belanja, jasa_sipa_angg, shu_jasa_sipa_angg, jasa_sipa_sus, shu_jasa_sipa_sus, shu_jasa_umum, total_shu`.
- Rinciannya mengikuti tujuh komponen: Simpanan Pokok, Simpanan Wajib, Simpanan Sukarela, Jumlah Belanja, Jasa Sipa Angg, Jasa Sipa Sus, dan Jasa Umum. `total_shu` berasal dari file dan disimpan apa adanya; selisih maksimal Rp10 dari jumlah kolom SHU komponen diterima serta dicatat sebagai rekonsiliasi internal.
- Hasil memakai tabel `shu_anggotas` dan periode `shu_periodes` yang sudah ada. Draf belum terlihat anggota; setelah ditetapkan, hasil terlihat dan tahun terkunci dari impor ulang. Periode tetap dipakai sebagai wadah tahun/status; data parameter yang masih dipakai menyimpan laporan impor dan rincian saldo.
- Fitur simulasi/Hitung SHU tidak ada di kode saat ini; penghapusannya tercatat dalam riwayat Git. Halaman anggota hanya membaca hasil periode berstatus `ditetapkan`.
- Referensi kode: `app/ShuCsvImporter.php`, `app/Filament/Resources/ShuPeriodes/`, `app/MemberOverview.php`, `resources/views/filament/shu/`.

### Simpanan

- Transaksi tidak diedit atau dihapus. Koreksi membuat transaksi pembalik tertaut ke transaksi asli melalui `koreksi_dari_id` yang nullable dan unik.
- Satu transaksi hanya dapat dikoreksi sekali; transaksi pembalik tidak dapat dikoreksi. Pembuatan koreksi memakai transaksi database dan penguncian baris, serta meminta konfirmasi dengan ringkasan transaksi.
- Pembalik mengambil anggota, jenis, nominal, dan tanggal transaksi asli. Tabel memberi label status koreksi. Aksi **Ubah catatan** hanya mengubah keterangan, bukan angka atau detail transaksi lainnya.
- Penarikan biasa tetap dibatasi saldo jenis simpanan. Koreksi yang perlu menarik lebih dari saldo ditolak, sehingga alur ini tidak membuat saldo negatif.
- Referensi kode: `app/AdminSavings.php`, `app/Models/SimpananTransaksi.php`, `app/Filament/Resources/SimpananTransaksis/SimpananTransaksiResource.php`, migration `2026_12_06_000001_add_correction_link_to_simpanan_transaksis.php`.

## Perlu Dirapikan

- Teks checkout masih menyiratkan alur pembayaran/pengambilan yang belum dikonfirmasi:
  - `app/Checkout.php`: `PAYMENT_NOTICE` berisi “Pembayaran dikonfirmasi saat pengambilan”; `app/Http/Controllers/CartController.php` mengirimkannya ke view.
  - `resources/views/cart/index.blade.php`: menampilkan pemberitahuan itu serta “Ambil sendiri di Def.MART. Jam kerja: 07:30 sampai 15:00.”; tombolnya bertuliskan “Lanjut pemesanan” dan “Buat pesanan”.
  - `app/Http/Controllers/CartController.php`: setelah pesanan dibuat, pesan status menyatakan “Silakan ambil di Def.MART setelah status Siap diambil.”
- Konfirmasi dahulu apakah lokasi, jam, proses pengambilan, serta cara pembayaran tersebut benar. Kode checkout tidak memproses pembayaran; `metode_bayar` pesanan belum diisi.
- Istilah “Metode pembayaran” pada `resources/views/anggota/pinjaman/ajukan.blade.php` dan aturan terkait di `app/Http/Requests/StoreLoanApplicationRequest.php` merujuk ke pengajuan pinjaman, bukan pembayaran pesanan toko.

## Pembagian Kerja

- Rekan tim menangani tampilan halaman anggota dan pengajuan tarik simpanan sukarela di sisi anggota.
- Saya menangani backend, panel admin, dan halaman publik. Jangan mengubah tampilan halaman anggota tanpa koordinasi.

## Menunggu Konfirmasi Koperasi/Mentor

- Besaran Simpanan Wajib dan pihak yang menetapkannya; aturan penarikan Sukarela; serta pencairan simpanan saat anggota pensiun, pindah, atau keluar.
- Plafon, tenor, dan jasa pinjaman; format resmi potong gaji.
- Arti komponen “Jasa Sipa Angg” dan “Jasa Sipa Sus”.
- Kebijakan koperasi mengenai produk rokok/tembakau, hosting, dan deployment.
- Bentuk halaman SHU anggota: daftar per tahun lalu detail, atau bentuk lain.
- Apakah pesanan dari web perlu dicatat dan ditindaklanjuti petugas di admin, serta metode pembayarannya (tunai, potong gaji, atau dicatat petugas). Saat ini kode sudah mencatat pesanan ke database; keputusan operasional tetap menunggu konfirmasi.

## Aturan Pengembangan

- Jangan menyentuh `.env`; jangan login, mengisi captcha, atau mereset password.
- Jangan menjalankan seeder, `migrate:fresh`, atau `db:wipe` pada database lokal. Setelah `git pull` yang membawa migration baru, jalankan `php artisan migrate` pada database yang dituju; jangan memakai `migrate:fresh` pada data manual.
- Jalankan tes dengan `php -d memory_limit=512M vendor/bin/phpunit`; `php artisan test` dapat gagal karena batas memori 128 MB. Jalankan `npm run build` untuk perubahan frontend.
- Jangan commit atau push. Jangan mencantumkan nama atau NIP/NRP anggota asli di dokumentasi maupun data demo.
