<!doctype html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @if(!$booking->partRequests->contains('status', 'pending') && !$booking->serviceWorkRequests->contains('status', 'pending'))
        <meta http-equiv="refresh" content="20">
    @endif
    <title>Status {{ $booking->booking_code }} | KarterGo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ops-page">
    <main class="ops-content guest-booking-page">
        <section class="ops-hero compact">
            <div>
                <span>BOOKING TANPA AKUN · {{ $booking->booking_code }}</span>
                <h1>{{ $booking->status }}</h1>
                <p>Booking atas nama {{ $booking->customer_display_name }}. Simpan tautan ini untuk melihat status terbaru. Jika tautan hilang, buka <a href="{{ route('booking.check') }}">Cek Status Booking</a> dan masukkan kode serta nomor telepon/email Anda untuk membukanya kembali.</p>
            </div>
        </section>
        @if(session('success') || session('status'))
            <div class="ops-alert success">{{ session('success') ?? session('status') }}</div>
        @endif
        @if($errors->any())
            <div class="ops-alert error">{{ $errors->first() }}</div>
        @endif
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
        @if($booking->serviceWorkRequests->isNotEmpty())
            <section class="ops-card customer-part-requests">
                <span class="kicker">RINCIAN JASA PENGERJAAN</span>
                <h2>Jasa pemasangan yang dicatat Mekanik</h2>
                <p>Tarif jasa dari katalog Manager dicatat Mekanik dan masuk ke invoice tanpa persetujuan terpisah. Sparepart baru tetap memerlukan persetujuan Customer.</p>
                @foreach($booking->serviceWorkRequests->sortByDesc('created_at') as $workRequest)
                    @php($workRequestTotal = (float) $workRequest->labor_price + ((float) $workRequest->unit_price * $workRequest->quantity))
                    <div class="customer-part-request">
                        <div>
                            <strong>{{ $workRequest->service_name }}</strong>
                            <small>Hasil pemeriksaan: {{ $workRequest->diagnosis }}</small>
                            <small>Jasa · Rp {{ number_format((float) $workRequest->labor_price, 0, ',', '.') }}</small>
                            @if($workRequest->quantity > 0)
                                <small>{{ $workRequest->part_name }} × {{ $workRequest->quantity }} · Rp {{ number_format((float) $workRequest->unit_price * $workRequest->quantity, 0, ',', '.') }}</small>
                            @elseif($workRequest->part_name)
                                <small>Jasa terkait {{ $workRequest->part_name }} · barang sudah disetujui terpisah</small>
                            @endif
                            <small>Rincian jasa dan barang · Rp {{ number_format($workRequestTotal, 0, ',', '.') }}</small>
                        </div>
                        <span class="status {{ in_array($workRequest->status, ['approved', 'recorded'], true) ? 'done' : ($workRequest->status === 'rejected' ? 'rejected' : 'waiting') }}">
                            {{ match ($workRequest->status) { 'pending' => 'Perlu ditinjau', 'approved' => 'Disetujui', 'recorded' => 'Dicatat Mekanik', 'rejected' => 'Ditolak', default => $workRequest->status } }}
                        </span>
                        @if($workRequest->status === 'recorded')
                            <small>Tarif jasa berasal dari katalog Manager dan tidak memerlukan persetujuan tambahan.</small>
                        @elseif($workRequest->status === 'pending')
                            <form method="post" action="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('booking.guest-service-work-requests.decision', now()->addDays(30), ['booking' => $booking->booking_code, 'workRequest' => $workRequest->id]) }}">
                                @csrf
                                <button class="ops-primary" type="submit" name="decision" value="approve">Setujui jasa &amp; barang</button>
                                <button class="ops-secondary" type="submit" name="decision" value="reject">Tolak usulan</button>
                            </form>
                        @elseif($workRequest->status === 'approved')
                            <small>{{ $workRequest->invoice_id ? 'Jasa dan sparepart paket sudah tercatat di invoice.' : 'Jasa dan sparepart paket ini akan tercatat di invoice.' }}</small>
                        @else
                            <small>Mekanik dapat mengajukan pilihan layanan lain.</small>
                        @endif
                    </div>
                @endforeach
            </section>
        @endif
        @if($booking->partRequests->isNotEmpty())
            <section class="ops-card customer-part-requests">
                <span class="kicker">PERSETUJUAN SPAREPART</span>
                <h2>Permintaan dari Mekanik</h2>
                <p>Periksa nama, jumlah, dan harga. Stok baru dicatat keluar setelah Anda menyetujui.</p>
                @foreach($booking->partRequests->sortByDesc('created_at') as $partRequest)
                    <div class="customer-part-request">
                        <div>
                            <strong>{{ $partRequest->part_name }} × {{ $partRequest->quantity }} {{ $partRequest->sparePart->unit }}</strong>
                            <small>Rp {{ number_format((float) $partRequest->unit_price, 0, ',', '.') }} per {{ $partRequest->sparePart->unit }} · total Rp {{ number_format((float) $partRequest->unit_price * $partRequest->quantity, 0, ',', '.') }}</small>
                        </div>
                        <span class="status {{ $partRequest->status === 'approved' ? 'done' : ($partRequest->status === 'rejected' ? 'rejected' : 'waiting') }}">
                            {{ match ($partRequest->status) { 'pending' => 'Menunggu keputusan Anda', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', default => $partRequest->status } }}
                        </span>
                        @if($partRequest->status === 'pending')
                            <form method="post" action="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('booking.guest-part-requests.decision', now()->addDays(30), ['booking' => $booking->booking_code, 'partRequest' => $partRequest->id]) }}">
                                @csrf
                                <button class="ops-primary" type="submit" name="decision" value="approve">Setujui sparepart</button>
                                <button class="ops-secondary" type="submit" name="decision" value="reject">Tolak</button>
                            </form>
                        @elseif($partRequest->status === 'approved')
                            <small>Biaya akan muncul di invoice setelah servis selesai.</small>
                        @else
                            <small>Mekanik dapat melanjutkan tanpa item ini atau mengajukan pengganti.</small>
                        @endif
                    </div>
                @endforeach
            </section>
        @endif
        @if($booking->invoice)
            <section class="ops-card guest-invoice-status">
                <span class="kicker">TRANSAKSI DI KASIR</span>
                <h2>Invoice {{ $booking->invoice->invoice_number }}</h2>
                <p>Total: <strong>Rp {{ number_format($booking->invoice->grand_total, 0, ',', '.') }}</strong></p>
                <p>Dibayar: <strong>Rp {{ number_format($booking->invoice->paid_total, 0, ',', '.') }}</strong></p>
                @foreach($booking->invoice->items as $item)
                    <p>{{ $item->description }} × {{ $item->quantity }}: <strong>Rp {{ number_format($item->line_total, 0, ',', '.') }}</strong></p>
                @endforeach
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
