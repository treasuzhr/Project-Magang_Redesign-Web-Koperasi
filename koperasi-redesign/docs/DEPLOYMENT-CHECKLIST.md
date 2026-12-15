# Checklist Deployment Produksi

## Konfigurasi dan operasi

- [ ] Wajib gunakan HTTPS untuk seluruh akses; jangan kirim kredensial melalui HTTP.
- [ ] Atur `APP_ENV=production` dan `APP_DEBUG=false`.
- [ ] Pastikan ekstensi PHP `gd` terpasang dan aktif karena CAPTCHA membuat gambar PNG melalui GD.
- [ ] Pasang dependency produksi dengan `composer install --no-dev --optimize-autoloader`.
- [ ] Setelah konfigurasi final, jalankan `php artisan config:cache`, `php artisan route:cache`, dan `php artisan view:cache`.
- [ ] Pastikan proses web/PHP dapat menulis ke `storage` dan `bootstrap/cache`, tanpa memberi hak tulis yang tidak perlu.
- [ ] Jangan jalankan seeder demo di produksi. Ganti semua kata sandi akun demo sebelum sistem dipakai.
- [ ] Batasi `/admin` ke jaringan internal atau lindungi dengan lapisan tambahan seperti VPN, reverse-proxy access control, atau allowlist IP.
- [ ] Jadwalkan backup database secara rutin, uji pemulihannya, dan tetapkan secara tertulis siapa yang memegang akses server serta kredensial pemulihan.
- [ ] Jika login dapat diakses dari internet, pertimbangkan CAPTCHA terkelola yang lebih kuat seperti Cloudflare Turnstile atau hCaptcha.
- [ ] Tinjau kebijakan masa sesi produksi. Nilai default idle adalah 120 menit untuk anggota dan 60 menit untuk admin, dengan umur maksimum sesi 8 jam. Secara default cookie berakhir saat browser ditutup dan atribut Secure aktif pada lingkungan produksi.

## Perlu diperbarui sebelum deployment

`composer audit` dijalankan hanya untuk membaca; tidak ada dependency yang diperbarui. Audit melaporkan **19 advisori pada 10 paket**. Tingkat yang kosong pada keluaran audit dicatat sebagai “tidak dicantumkan”, bukan diperkirakan.

| Paket | Versi terpasang | Jumlah advisori | Tingkat yang dilaporkan |
|---|---:|---:|---|
| `laravel/framework` | `v13.32.0` | 1 | Low |
| `league/commonmark` | `2.10.1` | 2 | Medium, High |
| `league/csv` | `9.29.0` | 1 | Tidak dicantumkan |
| `symfony/html-sanitizer` | `v8.1.11` | 1 | Tidak dicantumkan |
| `symfony/http-foundation` | `v8.1.7` | 5 | Tidak dicantumkan |
| `symfony/http-kernel` | `v8.1.7` | 2 | Tidak dicantumkan |
| `symfony/mailer` | `v8.1.7` | 2 | Tidak dicantumkan |
| `symfony/mime` | `v8.1.7` | 1 | Medium |
| `symfony/routing` | `v8.1.6` | 3 | Tidak dicantumkan |
| `symfony/yaml` | `v8.1.9` | 1 | Tidak dicantumkan |

- [ ] Tinjau advisori di atas, tentukan versi perbaikan yang kompatibel, lalu jadwalkan pembaruan sebelum deployment.
- [ ] Jalankan ulang `composer audit` setelah dependency diperbarui dan catat hasil verifikasinya.
