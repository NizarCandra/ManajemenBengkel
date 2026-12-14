# KarterGo - Booking & Jemput Servis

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
- `invoices`, `invoice_items`, dan `payments`: e-invoice, rincian jasa/sparepart/antar-jemput, pembayaran langsung Kasir, serta transaksi Midtrans yang diperbarui otomatis oleh webhook.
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

## Checkout online Midtrans

1. Buat dan aktifkan akun merchant Midtrans atas nama bengkel/pemilik. Metode yang bisa dipilih customer mengikuti metode yang diaktifkan di akun merchant.
2. Pada dashboard, pilih environment **Sandbox**. Di **Settings → Access Keys**, siapkan Server Key dengan izin Snap Checkout untuk membuat checkout dan membaca status transaksi. Salin Server Key, Client Key, dan Signature Secret Key sandbox ke `.env` lokal:

   ```dotenv
   MIDTRANS_SERVER_KEY=SB-Mid-server-...
   MIDTRANS_CLIENT_KEY=SB-Mid-client-...
   MIDTRANS_SIGNATURE_KEY=
   MIDTRANS_IS_PRODUCTION=false
   ```

3. Jalankan `php artisan config:clear`, lalu lakukan checkout dan pembayaran simulasi dari akun customer.
4. Pasang URL `https://<domain-aplikasi>/payments/midtrans/notification` sebagai **Payment Notification URL** di dashboard Midtrans. URL webhook harus dapat diakses dari internet publik. Atur **Finish Redirect URL** ke `https://<domain-aplikasi>/workspace/invoice`.
5. Setelah sandbox lolos dan akun merchant disetujui untuk produksi, gunakan key produksi di `.env`, set `MIDTRANS_IS_PRODUCTION=true`, pastikan `APP_URL` HTTPS publik, lalu jalankan `php artisan config:clear`.

Jangan pernah menaruh Server Key atau Signature Secret Key di kode, mengirimkannya lewat chat, atau memasukkannya ke halaman web. Mode sandbox tidak memindahkan uang sungguhan. Kasir tetap dapat mencatat pembayaran langsung di bengkel; pembayaran online hanya menjadi lunas setelah server memverifikasi signature notifikasi menggunakan Signature Secret Key, nominal, mata uang, dan status transaksi melalui API Midtrans.

## Simulasi pembayaran lokal tanpa gateway

Untuk demo alur tanpa akun Midtrans, set `PAYMENT_DEMO_ENABLED=true` hanya di `.env` lokal, lalu jalankan `php artisan config:clear`. Tombol **Simulasikan pembayaran (DEMO)** hanya tersedia saat `APP_ENV=local` atau `testing`; request juga ditolak di environment lain meskipun flag aktif.

Simulasi memperbarui status invoice agar alur berikutnya—termasuk kendaraan siap diambil—dapat dicoba, tetapi tidak menerima uang sungguhan dan dikecualikan dari omzet/laporan pembayaran riil. Tampilan invoice dan Kasir menandainya sebagai DEMO; jangan serahkan kendaraan sungguhan berdasarkan simulasi. Matikan kembali dengan `PAYMENT_DEMO_ENABLED=false` setelah demo. Untuk pembayaran sungguhan gunakan Midtrans yang sudah aktif atau catat uang yang benar-benar diterima melalui Kasir.

## Booking tamu lewat WhatsApp

Booking tanpa akun diarahkan ke WhatsApp Business bengkel, sedangkan customer yang login tetap dapat memesan lewat web. Isi `BOOKING_WHATSAPP_NUMBER` di `.env` dengan nomor resmi bengkel dalam format internasional tanpa tanda `+`, misalnya `6281234567890`, lalu jalankan `php artisan config:clear`. Tautan `wa.me` membuka pesan booking yang sudah disiapkan; customer tetap harus menekan **Kirim**.

Kasir mengecek slot, mencatat permintaan WhatsApp dari menu **Booking WhatsApp / Walk-in**, lalu mengirim konfirmasi dan kode booking melalui chat. Slot baru terpesan setelah data disimpan Kasir. Penggunaan tautan `wa.me` tidak memerlukan WhatsApp Cloud API atau OTP berbayar. Gunakan nomor resmi bengkel, bukan nomor pribadi Kasir.

## Slot booking dan laporan kasir

Jam servis diambil dari `config/workshop.php`; satu booking terjadwal diterima setiap jam agar dua mekanik lain tetap tersedia untuk walk-in dan pekerjaan offline. Slot Dzuhur pukul 12.00 dan Ashar pukul 15.00 ditutup untuk istirahat. Booking harus dibuat minimal dua jam sebelum jadwal. Kasir dapat mengunduh laporan berdasarkan periode dalam format Excel dan PDF dari menu **Laporan Kasir**.

Katalog awal menyediakan jasa pemasangan untuk setiap sparepart umum; Customer melihat harga barang, tarif pemasangan, dan total paket secara terpisah di halaman booking. Harga awal adalah contoh dan dapat disesuaikan Manager di **Layanan & Promo**. Paket dengan jumlah sparepart `1` berarti Customer memilih barang sekaligus pemasangannya saat booking; jumlah `0` berarti jasa saja, sementara sparepart diminta dan disetujui terpisah setelah pemeriksaan. Jika Customer memilih jasa saat booking, Mekanik memakai tarif terkait; jika belum memilih, Mekanik mencatat tarif katalog yang sesuai dengan sparepart yang sudah disetujui. Invoice memisahkan jasa, barang, dan biaya antar-jemput serta tidak menagih barang dua kali. Untuk menerapkan katalog awal pada database yang sudah ada, jalankan `php artisan db:seed --class="Database\Seeders\CommonWorkshopServicesSeeder"`.

## Email reset password

Tautan reset password menggunakan `MAIL_*` di `.env` dan berlaku selama 60 menit. Pastikan `APP_URL` sesuai alamat aplikasi yang bisa dibuka penerima email; untuk produksi gunakan URL HTTPS publik.
