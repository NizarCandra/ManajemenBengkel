<!doctype html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cek status booking | KarterGo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ops-page">
    <main class="ops-content guest-booking-page">
        <a class="ops-preview-return" href="{{ route('landing') }}">Kembali ke beranda</a>
        <section class="ops-hero compact">
            <div>
                <span>CEK STATUS BOOKING</span>
                <h1>Temukan jadwal servis Anda.</h1>
                <p>Masukkan kode booking serta nomor telepon atau email yang digunakan ketika membuat booking. Untuk booking tanpa akun, halaman ini juga membuka kembali tautan persetujuan sparepart.</p>
            </div>
        </section>

        <form class="ops-card form-card" method="post" action="{{ route('booking.check.submit') }}">
            @csrf
            <div class="form-row">
                <label>Kode booking<input name="booking_code" value="{{ old('booking_code') }}" placeholder="Contoh: BK-260101-ABC" required></label>
                <label>Nomor telepon atau email<input name="contact" value="{{ old('contact') }}" required></label>
            </div>
            @if($errors->any())<p class="form-message error">{{ $errors->first() }}</p>@endif
            <button class="ops-primary" type="submit">Cek booking</button>  
        </form>

        @if($checked && $booking)
            <section class="ops-grid two">
                <article class="ops-card">
                    <span class="kicker">{{ $booking->booking_code }}</span>
                    <h2>{{ $booking->status }}</h2>
                    <p><strong>Jadwal:</strong> {{ \Carbon\Carbon::parse($booking->service_date)->translatedFormat('d M Y') }} · {{ substr($booking->service_time, 0, 5) }} WIB</p>
                    <p><strong>Layanan:</strong> {{ $booking->service }}</p>
                    <p><strong>Kedatangan:</strong> {{ $booking->pickup_type === 'pickup' ? 'Jemput dan antar' : 'Datang sendiri' }}</p>
                </article>
                <article class="ops-card">
                    <span class="kicker">INFORMASI TERKINI</span>
                    <h2>{{ $booking->assignment?->mechanic?->name ? 'Mekanik: '.$booking->assignment->mechanic->name : 'Menunggu penugasan mekanik' }}</h2>
                    @if($booking->invoice)
                        <p>Invoice {{ $booking->invoice->invoice_number }}: <strong>Rp {{ number_format($booking->invoice->grand_total, 0, ',', '.') }}</strong></p>
                        <p>Status pembayaran: {{ $booking->invoice->status === 'paid' ? 'Lunas' : 'Menunggu pembayaran' }}</p>
                    @else
                        <p>Invoice diterbitkan setelah pekerjaan servis siap ditagihkan.</p>
                    @endif
                </article>
            </section>
        @endif
    </main>
</body>
</html>
