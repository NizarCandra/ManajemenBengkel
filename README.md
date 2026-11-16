# Bengkel Apps

Sistem operasional bengkel untuk manager, kasir, mekanik, dan customer.

## Setup untuk kolaborator

1. Salin `.env.example` menjadi `.env`, lalu isi koneksi database dan `MAIL_*` milik masing-masing developer. Jangan pernah membagikan `.env` atau password SMTP.
2. Instal dependensi:

   ```bash
   composer install
   npm install
   ```

3. Buat app key, database schema, serta akun demo:

   ```bash
   php artisan key:generate
   php artisan migrate --seed
   php artisan storage:link
   npm run build
   php artisan serve
   ```

## Akun demo

| Role | Email | Password |
| --- | --- | --- |
| Manager | `manager@bengkel.test` | `manager123` |
| Kasir | `kasir@bengkel.test` | `kasir123` |
| Mekanik | `mekanik@bengkel.test` | `mekanik123` |
| Customer | `pelanggan@bengkel.test` | `pelanggan123` |

Seeder memakai `firstOrCreate`, jadi tidak menimpa akun dengan email yang sudah ada. Akun demo dapat dihapus dari tabel `users` setelah akun asli dibuat.

## Migrasi yang tersedia

- `users` dan `password_reset_tokens`: akun serta token reset password.
- `users.role`: manager, cashier, mechanic, atau customer.
- `service_bookings`: booking, keluhan, jadwal, opsi antar jemput, dan foto keluhan.
- `vehicles` dan `mechanic_profiles`: kendaraan pelanggan serta status/komisi mekanik.
- `suppliers`, `spare_parts`, `inventory_movements`: supplier, stok, harga, dan mutasi sparepart.
- `service_catalogs`, `price_rules`, `service_assignments`, `service_progresses`, dan `handover_records`: harga layanan, penugasan Jemput → Servis → Antar, progres, serta serah-terima kendaraan.
- `invoices`, `invoice_items`, dan `payments`: e-invoice, rincian jasa/sparepart/antar-jemput, termasuk Cash, Transfer, QRIS, DP, Cicilan, dan COD.
- `workshop_notifications`: notifikasi stok, keterlambatan jemput, dan target.

Skema dapat dibuat ulang pada database lokal kosong menggunakan `php artisan migrate --seed`.
Jangan menjalankan `migrate:fresh` pada database yang berisi data nyata karena perintah itu menghapus seluruh tabel.

## URL lokal dan HTTPS ngrok

Untuk dipakai di komputer sendiri, gunakan `APP_URL=http://127.0.0.1:8000` lalu jalankan `php artisan serve`. Aplikasi tetap dapat digunakan melalui HTTP lokal.

Untuk demonstrasi melalui HTTPS, jalankan aplikasi lalu buka terminal lain:

```bash
ngrok http 8000
```

Salin URL `https://...ngrok-free.app` yang diberikan ngrok ke `APP_URL` di `.env`, kemudian jalankan `php artisan config:clear`. Konfigurasi proxy aplikasi sudah mengenali HTTPS dari ngrok. Jangan memakai URL ngrok lama setelah tunnel dihentikan karena alamatnya dapat berubah.

## Slot booking dan laporan kasir

Jam servis diambil dari `config/workshop.php`; satu booking terjadwal diterima setiap jam agar dua mekanik lain tetap tersedia untuk walk-in dan pekerjaan offline. Slot Dzuhur pukul 12.00 dan Ashar pukul 15.00 ditutup untuk istirahat. Booking harus dibuat minimal dua jam sebelum jadwal. Kasir dapat mengunduh laporan berdasarkan periode dalam format Excel dan PDF dari menu **Laporan Kasir**.

## Email reset password

Tautan reset password menggunakan `MAIL_*` di `.env` dan berlaku selama 60 menit. Pastikan `APP_URL` sesuai alamat aplikasi yang bisa dibuka penerima email; untuk produksi gunakan URL HTTPS publik.
