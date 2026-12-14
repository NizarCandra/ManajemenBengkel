@php
    $activeBookings = $customerBookings->reject(fn ($booking) => in_array($booking->status, ['Selesai', 'Siap diambil customer', 'Sudah diambil customer'], true));
    $doneStatuses = ['QC selesai', 'Sudah selesai', 'Kendaraan diantar', 'Selesai', 'Siap diambil customer', 'Sudah diambil customer'];
    $openInvoices = $customerBookings->filter(fn ($booking) => $booking->invoice && in_array($booking->invoice->status, ['unpaid', 'partial'], true));
    $outstandingBalance = $openInvoices->sum(fn ($booking) => max(0, (float) $booking->invoice->grand_total - (float) $booking->invoice->paid_total));
    $completedBookings = $customerBookings->whereIn('status', ['Selesai', 'Siap diambil customer', 'Sudah diambil customer']);
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'DASHBOARD CUSTOMER',
        'title' => 'Booking dan servis kendaraan dalam satu tempat.',
        'description' => 'Pantau progres, cek tagihan, dan lihat riwayat servis kendaraan Anda.',
        'link' => route('workspace.section', 'booking'),
        'action' => 'Booking servis',
    ],
    'metrics' => [
        ['Servis berjalan', $activeBookings->count(), 'Belum diserahkan ke Anda'],
        ['Tagihan terbuka', $openInvoices->count(), 'Menunggu pembayaran atau verifikasi'],
        ['Sisa tagihan', 'Rp '.number_format($outstandingBalance, 0, ',', '.'), 'Dari invoice yang belum lunas'],
        ['Servis tuntas', $completedBookings->count(), 'Siap diambil atau sudah diserahkan'],
    ],
])

<section class="customer-dashboard-section">
    <div class="customer-section-heading">
        <div>
            <span class="kicker">PESANAN AKTIF</span>
            <h2>Servis yang sedang berjalan</h2>
        </div>
        <a href="{{ route('workspace.section', 'tracking') }}">Lihat semua progres</a>
    </div>

    @forelse($activeBookings as $booking)
        <article class="ops-card customer-booking-card">
            <div class="customer-booking-card-heading">
                <div>
                    <span class="kicker">{{ $booking->booking_code }}</span>
                    <h3>{{ $booking->service }}</h3>
                </div>
                <span class="status {{ in_array($booking->status, $doneStatuses, true) ? 'done' : 'waiting' }}">{{ $booking->status }}</span>
            </div>
            <dl class="detail-list">
                <div>
                    <dt>Jadwal servis</dt>
                    <dd>{{ \Carbon\Carbon::parse($booking->service_date)->translatedFormat('d M Y') }} · {{ \Carbon\Carbon::parse($booking->service_time)->format('H:i') }}</dd>
                </div>
                <div>
                    <dt>Kedatangan</dt>
                    <dd>{{ $booking->pickup_type === 'pickup' ? 'Antar jemput' : 'Datang sendiri' }}</dd>
                </div>
                <div>
                    <dt>Mekanik</dt>
                    <dd>{{ $booking->assignment?->mechanic?->name ?? 'Menunggu penugasan Kasir' }}</dd>
                </div>
            </dl>
            <p class="customer-complaint"><strong>Keluhan:</strong> {{ $booking->complaint }}</p>
            <div class="customer-booking-actions">
                <a class="ops-secondary" href="{{ route('workspace.section', 'tracking') }}">Pantau progres</a>
                @if($booking->invoice)
                    <a class="ops-link-button" href="{{ route('workspace.section', 'invoice') }}">Lihat tagihan</a>
                @elseif($booking->status === 'Sudah selesai')
                    <span class="customer-muted-action">Menunggu invoice dari bengkel</span>
                @endif
            </div>
        </article>
    @empty
        <article class="ops-card ops-empty-state">
            <span class="kicker">BELUM ADA SERVIS AKTIF</span>
            <h3>Belum ada kendaraan yang sedang diservis.</h3>
            <p>Buat booking untuk memilih jadwal dan menjelaskan keluhan kendaraan.</p>
            <a class="ops-primary" href="{{ route('workspace.section', 'booking') }}">Buat booking servis</a>
        </article>
    @endforelse
</section>

<section class="customer-dashboard-history">
    <div class="customer-section-heading">
        <div>
            <span class="kicker">RIWAYAT</span>
            <h2>Servis yang sudah tuntas</h2>
        </div>
        <a href="{{ route('workspace.section', 'history') }}">Buka riwayat</a>
    </div>
    @if($completedBookings->isNotEmpty())
        @foreach($completedBookings->take(3) as $booking)
            <div class="customer-history-preview">
                <div>
                    <strong>{{ $booking->service }}</strong>
                    @if($booking->status === 'Siap diambil customer')
                        <small class="customer-pickup-hint">Datang ke Kasir dengan kode booking untuk mengambil kendaraan.</small>
                    @endif
                    <small>{{ $booking->booking_code }} · {{ \Carbon\Carbon::parse($booking->service_date)->translatedFormat('d M Y') }}</small>
                </div>
                <span class="status done">{{ $booking->status }}</span>
            </div>
        @endforeach
    @else
        <p class="customer-muted-action">Riwayat servis yang tuntas akan muncul di sini.</p>
    @endif
</section>
