# Struktur tampilan role

`app.blade.php` hanya menjadi kerangka bersama: sidebar, header, notifikasi, dan dialog.
Isi halaman sekarang dipisahkan sesuai role:

- `manager/`: dashboard, data, harga, penugasan, notifikasi.
- `cashier/`: invoice, pembayaran, transaksi, laporan, nota.
- `mechanic/`: daftar tugas, jemput, servis, dan antar.
- `customer/`: dashboard, booking, tracking, invoice, riwayat servis.

Folder `partials/` berisi komponen bersama. Role Owner menggunakan halaman yang sama
dengan Manager; penjelasannya ada pada `owner/README.md`.
