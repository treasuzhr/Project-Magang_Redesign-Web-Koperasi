# Pembaruan real-time portal anggota

Portal mendengarkan event `.data.changed` di channel privat `private-anggota.{id}`. ID pada nama channel adalah ID profil anggota. Route `POST /anggota/broadcasting/auth` dan callback di `routes/channels.php` mengizinkan hanya anggota aktif pemilik profil dengan sesi yang valid. Payload berisi `type` dan `id` record. Nominal, nama, dan catatan dibaca dari halaman yang sudah memiliki pengecekan akses.

## Titik pemicu dan area yang disegarkan

| Pemicu setelah commit | Area portal |
| --- | --- |
| Transisi status di `AdminOrders::transition` | Daftar Pesanan serta status dan tanggal selesai pada detail pesanan yang berubah. |
| Persetujuan, penolakan, pencairan, dan pembayaran angsuran di `AdminLoans` | Daftar Pinjaman aktif, riwayat, ringkasan detail, dan jadwal angsuran. Pembayaran angsuran terakhir mengirim satu event lunas. |
| Persetujuan atau penolakan di `AdminSavingsWithdrawal` | Dashboard anggota dan tab Simpanan, termasuk saldo tersedia dan Riwayat Pengajuan Tarik. Persetujuan yang juga membuat transaksi tarik mengirim satu event. |
| Pencatatan dan koreksi di `AdminSavings`, serta konfirmasi di `SavingsCsvImporter` | Ringkasan dashboard, saldo dan riwayat Simpanan, serta detail tahun. Impor mengirim satu pemberitahuan perubahan per anggota terdampak. |

Status awal Baru dan Diajukan berasal dari alur pembuatan oleh anggota. Perubahan berikutnya dikirim langsung setelah commit, tanpa queue worker.

Klien memakai Echo dan Pusher yang telah terpasang di Tahap 1. Permintaan GET ke URL halaman yang sedang dibuka membawa header `X-Member-Refresh: 1`. Respons berisi fragmen HTML yang disiapkan dari controller yang sama dan hanya elemen bertanda `data-member-region` yang diganti. Query filter dan halaman tetap mengikuti URL. Form Ajukan Pinjaman, Ubah Avatar, dan Ubah Password tidak memuat modul. Di tab Tarik Sukarela, hanya saldo dan riwayat yang diperbarui, sementara form dan tokennya tetap berada pada halaman. Selama input berfokus atau dialog masih terbuka, penerapan fragmen ditunda.

Saat Reverb belum tersedia atau koneksi putus, halaman yang relevan memakai polling 20 detik ketika tab terlihat. Saat tersambung kembali, portal membaca ulang fragmen. Notifikasi real-time tampil sekitar delapan detik dan tidak diputar ulang setelah koneksi pulih.

WebSocket sendiri tidak menjalankan request web Laravel untuk heartbeat. Otorisasi channel, pemeriksaan sesi anggota, dan GET fragmen yang dikenali tetap diperiksa oleh middleware sesi, tanpa memperbarui `auth_last_activity_at`. Batas idle anggota dua jam dan batas mutlak delapan jam berlaku. Halaman menghentikan pembaruan ketika sesi ditolak.

## Menjalankan dari Windows PowerShell

Gunakan dependensi dan konfigurasi Reverb Tahap 1. Variabel yang digunakan adalah `BROADCAST_CONNECTION`, `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`, `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`, `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, dan `VITE_REVERB_SCHEME`. Contoh nilai dan peran setiap variabel ada di [panduan Tahap 1](ADMIN-REALTIME.md). Gunakan koneksi `reverb` untuk WebSocket atau `null` maupun `log` untuk polling saja.

Setelah mengisi konfigurasi Reverb di `.env`, jalankan `npm run build` sekali dari folder `koperasi-redesign`. Ulangi build jika nilai `VITE_REVERB_*` berubah.

```powershell
composer demo
```

Perintah ini menjalankan situs di `http://127.0.0.1:8000` dan Reverb di `127.0.0.1:8080`. Tekan `Ctrl+C` sekali untuk menghentikan keduanya. Jika lebih nyaman memakai dua jendela, klik dua kali `jalankan-demo.bat` dari File Explorer dan tutup kedua jendela saat selesai. Selama pengembangan, `npm run dev` dapat dijalankan di terminal tersendiri.

Jalankan tes dengan database pengujian sesuai `phpunit.xml`.

```powershell
php -d memory_limit=512M vendor/bin/phpunit tests/Feature/MemberRealtimeTest.php
php -d memory_limit=512M vendor/bin/phpunit
npm run build
```

## Catatan rilis

Reverb tetap menjadi proses yang dijalankan terus oleh pengelola proses. Deploy aset Vite, aktifkan TLS dan proxy WebSocket sesuai konfigurasi Tahap 1, dan pastikan aplikasi Laravel dapat mengakses `/up` Reverb. Muat ulang Reverb dan cache konfigurasi/rute sesuai proses rilis. Uji penerimaan dengan dua profil anggota uji terpisah untuk memastikan hanya pemilik menerima event dan bahwa form Tarik Sukarela bertahan saat riwayat diperbarui.
