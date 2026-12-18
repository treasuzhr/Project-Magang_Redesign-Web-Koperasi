# Pembaruan antrean real-time admin

Panel admin memakai Reverb untuk mengirim event ketika pesanan, pengajuan tarik, atau pengajuan pinjaman baru berhasil disimpan. Event dikirim langsung setelah transaksi database selesai. Isinya hanya jenis antrean, ID record, dan label singkat. Channel privat `private-admin.antrean` meminta otorisasi dari sesi admin melalui `POST /broadcasting/auth`.

## Menjalankan di Windows PowerShell

Jalankan perintah dari folder `koperasi-redesign`. Pasang dependensi dari lockfile dengan `composer install` dan `npm ci` jika belum terpasang. Salin **nilai pengaturan Reverb yang diperlukan** dari penjelasan di bawah ke berkas lingkungan lokal secara manual. Contoh lengkapnya ada di `.env.example`.

| Variabel | Nilai lokal |
| --- | --- |
| `BROADCAST_CONNECTION` | `reverb` |
| `REVERB_APP_ID` | Identitas aplikasi Reverb lokal pilihan Anda |
| `REVERB_APP_KEY` | Key aplikasi Reverb lokal pilihan Anda |
| `REVERB_APP_SECRET` | Secret acak milik lingkungan lokal |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | `127.0.0.1`, `8080`, `http` |
| `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME` | Rujuk nilai key, host, port, dan skema masing-masing seperti di `.env.example`. Secret hanya dipakai server. |

Bila cache konfigurasi atau rute sudah dibuat, jalankan `php artisan config:clear` dan `php artisan route:clear`. Setelah mengisi konfigurasi Reverb di `.env`, jalankan `npm run build` sekali agar nilai `VITE_REVERB_*` masuk ke aset. Ulangi build jika nilai tersebut berubah.

```powershell
composer demo
```

Perintah ini menjalankan situs di `http://127.0.0.1:8000` dan Reverb di `127.0.0.1:8080` dalam satu terminal. Keluaran kedua proses memakai label dan warna berbeda. Tekan `Ctrl+C` sekali untuk menghentikan keduanya. Jika Windows menampilkan `Terminate batch job (Y/N)?`, ketik `Y` untuk kembali ke prompt. Jika lebih nyaman memakai dua jendela, klik dua kali `jalankan-demo.bat` dari File Explorer dan tutup kedua jendela saat selesai.

Selama pengembangan, `npm run dev` dapat dijalankan di terminal tersendiri. Queue worker tidak diperlukan untuk event antrean ini. Gunakan `BROADCAST_CONNECTION=null` atau `log` untuk menjalankan panel dalam mode polling saja.

## Perilaku panel dan batas sesi

- Modul panel menggunakan `EchoFactory` bawaan Filament 5 dengan opsi dari `config/filament.php`. Modul mengecek endpoint kesehatan Reverb sebelum mencoba membuka socket. Listener hanya berlangganan `.queue.created` pada channel antrean privat dan menampilkan notifikasi singkat bertautan tanpa request Livewire tambahan untuk notifikasi.
- Penyegaran Livewire mempertahankan state komponen yang sedang dipakai. Widget memperbarui jumlah dan isi tab yang aktif, sementara tabel membaca ulang kueri yang sama. Jika admin membuka modal, mengedit input, atau sedang memiliki request Livewire yang diproses, penyegaran menunggu sampai aman dijalankan.
- Saat channel belum tersambung atau langganan terputus, panel yang sedang terlihat mencoba menyegarkan widget atau tabel terkait setiap 15 detik. Saat tersambung kembali, komponen membaca ulang data untuk mengejar perubahan yang terlewat. Notifikasi WebSocket yang terlewat tidak diputar ulang.
- WebSocket tidak menjalankan request halaman Laravel untuk setiap pesan. Otorisasi channel, pengecekan sesi admin, dan request Livewire yang hanya memanggil `refreshAdminQueue` tanpa perubahan properti tidak memperbarui `auth_last_activity_at`. Middleware tetap memeriksa idle 1 jam untuk admin, 2 jam untuk anggota, dan batas mutlak 8 jam. Batch Livewire yang berisi perubahan atau aksi lain tetap dianggap aktivitas. Panel berhenti memakai koneksi saat pengecekan sesi menolak akses.

## Pengujian dan rilis

```powershell
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/AdminQueueBroadcastTest.php
php -d memory_limit=512M vendor/bin/phpunit
npm run build
```

Untuk uji penerimaan dengan sesi uji yang sudah tersedia, buka dasbor dan daftar terkait sebagai admin, lalu buat masing-masing jenis pengajuan dari sesi anggota uji terpisah. Periksa notifikasi dan perubahan daftar dengan filter terpasang, ulangi saat modal terbuka, lalu hentikan Reverb untuk memeriksa fallback 15 detik. Verifikasi juga bahwa filter, pencarian, tab, dan halaman tetap sama setelah data diterima.

Catatan rilis. Deployment membutuhkan proses `reverb:start` yang terus berjalan dan dipantau oleh pengelola proses. Siapkan host publik WebSocket, TLS, port, proxy WebSocket, dan origin sesuai lingkungan. Alamat Reverb dari sisi Laravel juga harus meneruskan `/up` ke proses Reverb. Setelah konfigurasi atau kode rilis berubah, muat ulang proses Reverb dan aset. Rahasia Reverb hanya berada di konfigurasi server lingkungan masing-masing.
