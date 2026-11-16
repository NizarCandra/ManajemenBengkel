<!doctype html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="20">
    <title>Status {{ $booking->booking_code }} | Bengkel Apps</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ops-page">
    <main class="ops-content guest-booking-page">
        <section class="ops-hero compact">
            <div>
                <span>BOOKING TANPA AKUN · {{ $booking->booking_code }}</span>
                <h1>{{ $booking->status }}</h1>
                <p>Booking atas nama {{ $booking->customer_display_name }}. Simpan tautan ini untuk melihat status terbaru.</p>
            </div>
        </section>
        <section class="ops-grid two">
            <article class="ops-card">
                <span class="kicker">DETAIL SERVIS</span>
                <h2>{{ $booking->service_date }} · {{ substr($booking->service_time, 0, 5) }}</h2>
                <p><strong>Keluhan:</strong> {{ $booking->complaint }}</p>
                <p><strong>Mode:</strong> {{ $booking->pickup_type === 'pickup' ? 'Jemput dan antar' : 'Datang sendiri' }}</p>
                @if($booking->pickup_type === 'pickup')
                    <p><strong>Alamat jemput:</strong> {{ $booking->pickup_address }}</p>
                    <p><strong>Jam jemput:</strong> {{ $booking->pickup_time ? substr($booking->pickup_time, 0, 5) : '—' }}</p>
                @endif
            </article>
            <article class="ops-card">
                <span class="kicker">ALUR SELANJUTNYA</span>
                @if($booking->status === 'Menunggu persetujuan kasir')
                    <h2>Menunggu persetujuan Kasir</h2>
                    <p>Kasir akan memeriksa data booking Anda. Pilihan jadwal dan mode layanan tidak diubah.</p>
                @elseif($booking->status === 'Menunggu penugasan mekanik')
                    <h2>Booking disetujui</h2>
                    <p>Kasir akan memilih mekanik dan meneruskan job untuk dikerjakan.</p>
                @else
                    <h2>{{ $booking->assignment?->mechanic?->name ? 'Mekanik: '.$booking->assignment->mechanic->name : 'Booking sedang diproses bengkel' }}</h2>
                    <p>Status terakhir: {{ $booking->status }}.</p>
                @endif
                <p class="guest-booking-code">Kode booking: <strong>{{ $booking->booking_code }}</strong></p>
            </article>
        </section>
        @if($booking->invoice)
            <section class="ops-card guest-invoice-status">
                <span class="kicker">TRANSAKSI DI KASIR</span>
                <h2>Invoice {{ $booking->invoice->invoice_number }}</h2>
                <p>Total: <strong>Rp {{ number_format($booking->invoice->grand_total, 0, ',', '.') }}</strong></p>
                <p>Dibayar: <strong>Rp {{ number_format($booking->invoice->paid_total, 0, ',', '.') }}</strong></p>
                @if($booking->invoice->status === 'paid')
                    <p class="status done">Lunas</p>
                @else
                    <p>Status: {{ $booking->invoice->status }}. Pembayaran dapat diselesaikan langsung di Kasir.</p>
                @endif
            </section>
        @endif
    </main>
</body>
</html>
