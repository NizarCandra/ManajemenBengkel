@php
    $monthBookings = $bookings->filter(fn ($booking) => $booking->created_at?->isCurrentMonth());
    $monthPaymentRows = $invoices->flatMap(fn ($invoice) => $invoice->payments->map(fn ($payment) => [
        'payment' => $payment,
        'invoice' => $invoice,
    ]))
        ->filter(fn ($row) => $row['payment']->paid_at?->isCurrentMonth())
        ->sortByDesc(fn ($row) => $row['payment']->paid_at)
        ->values();
    $monthRevenue = $monthPaymentRows->sum(fn ($row) => $row['payment']->amount);
    $completedBookings = $monthBookings->whereIn('status', ['Sudah selesai', 'Kendaraan diantar', 'Selesai', 'Siap diambil customer', 'Sudah diambil customer'])->count();
    $activeAssignments = $assignments->reject(fn ($assignment) => in_array($assignment->booking->status, ['Selesai', 'Siap diambil customer', 'Sudah diambil customer'], true));
    $lowStockParts = $spareParts->filter(fn ($part) => $part->stock <= $part->minimum_stock);
    $openInvoices = $invoices->whereIn('status', ['unpaid', 'partial']);
    $outstandingBalance = $openInvoices->sum(fn ($invoice) => max(0, $invoice->grand_total - $invoice->paid_total));
    $waitingCashierApproval = $bookings->whereIn('status', ['Menunggu persetujuan kasir', 'Menunggu konfirmasi bengkel'])->count();
    $readyForAssignment = $bookings->where('status', 'Menunggu penugasan mekanik')->count();
    $bookingStatusCounts = $monthBookings->countBy('status')->sortDesc();
    $popularServices = $monthBookings
        ->filter(fn ($booking) => $booking->serviceCatalog)
        ->groupBy(fn ($booking) => $booking->serviceCatalog->name)
        ->map(fn ($serviceBookings) => $serviceBookings->count())
        ->sortDesc()
        ->take(5);
    $popularServiceMax = max(1, (int) $popularServices->max());
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'RINGKASAN MANAGER',
        'title' => 'Seluruh bengkel dalam satu pandangan.',
        'description' => 'Pantau pekerjaan, keuangan, stok, dan booking dari satu dashboard.',
        'link' => route('workspace.section', 'notifications'),
        'action' => 'Lihat notifikasi',
    ],
    'metrics' => [
        ['Uang diterima bulan ini', 'Rp '.number_format($monthRevenue, 0, ',', '.'), $monthPaymentRows->count().' transaksi pembayaran'],
        ['Booking bulan ini', $monthBookings->count(), $completedBookings.' selesai'],
        ['Pekerjaan aktif', $activeAssignments->count(), $mechanics->count().' mekanik terdaftar'],
        ['Sparepart perlu restok', $lowStockParts->count(), 'Dari '.$spareParts->count().' jenis item'],
    ],
])

<section class="manager-dashboard-insights">
    <article class="ops-card manager-focus-card">
        <div class="manager-panel-heading">
            <div><span class="kicker">TINDAK LANJUT</span><h2>Yang perlu diperhatikan</h2></div>
            <a href="{{ route('workspace.section', 'notifications') }}">Notifikasi</a>
        </div>
        <div class="manager-focus-list">
            <a href="{{ route('workspace.section', 'notifications') }}" class="manager-focus-item">
                <span>Booking menunggu Kasir</span><strong>{{ $waitingCashierApproval }}</strong>
            </a>
            <a href="{{ route('workspace.section', 'notifications') }}" class="manager-focus-item">
                <span>Booking siap ditugaskan</span><strong>{{ $readyForAssignment }}</strong>
            </a>
            <div class="manager-focus-item">
                <span>Invoice belum lunas</span>
                <strong>{{ $openInvoices->count() }} <small>· Rp {{ number_format($outstandingBalance, 0, ',', '.') }}</small></strong>
            </div>
            <a href="{{ route('workspace.section', 'inventory') }}" class="manager-focus-item">
                <span>Sparepart perlu restok</span><strong>{{ $lowStockParts->count() }}</strong>
            </a>
        </div>
    </article>

    <article class="ops-card manager-report-card">
        <div class="manager-panel-heading">
            <div><span class="kicker">LAPORAN BULAN INI</span><h2>Status booking & layanan</h2></div>
            <span>{{ now()->format('m/Y') }}</span>
        </div>
        <div class="manager-report-columns">
            <div>
                <h3>Status booking</h3>
                <div class="manager-status-list">
                    @forelse($bookingStatusCounts as $status => $count)
                        <div><span>{{ $status }}</span><strong>{{ $count }}</strong></div>
                    @empty
                        <p class="manager-report-empty">Belum ada booking baru bulan ini.</p>
                    @endforelse
                </div>
            </div>
            <div>
                <h3>Layanan terpopuler</h3>
                <div class="manager-service-list">
                    @forelse($popularServices as $serviceName => $count)
                        <div class="manager-service-row">
                            <div><span>{{ $serviceName }}</span><strong>{{ $count }}</strong></div>
                            <span class="manager-service-bar"><i style="width: {{ (int) round($count / $popularServiceMax * 100) }}%"></i></span>
                        </div>
                    @empty
                        <p class="manager-report-empty">Data layanan muncul setelah ada booking.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </article>
</section>

<section class="manager-dashboard-activity">
    <article class="ops-card manager-activity-card">
        <div class="manager-panel-heading"><h2>Booking terbaru</h2><a href="{{ route('workspace.section', 'notifications') }}">Pantau semua</a></div>
        <div class="manager-activity-list">
            @forelse($bookings->take(5) as $booking)
                <div class="manager-activity-item">
                    <div><strong>{{ $booking->customer_display_name }}</strong><small>{{ $booking->booking_code }} · {{ $booking->service_date }} {{ substr($booking->service_time, 0, 5) }}</small></div>
                    <span>{{ $booking->status }}</span>
                </div>
            @empty
                <p class="manager-report-empty">Belum ada booking servis.</p>
            @endforelse
        </div>
    </article>

    <article class="ops-card manager-activity-card">
        <div class="manager-panel-heading"><h2>Pekerjaan mekanik</h2><span>{{ $activeAssignments->count() }} aktif</span></div>
        <div class="manager-activity-list">
            @forelse($activeAssignments->take(5) as $assignment)
                <div class="manager-activity-item">
                    <div><strong>{{ $assignment->mechanic->name }}</strong><small>{{ $assignment->booking->booking_code }} · {{ $assignment->booking->customer_display_name }}</small></div>
                    <span>{{ $assignment->booking->status }}</span>
                </div>
            @empty
                <p class="manager-report-empty">Belum ada pekerjaan aktif.</p>
            @endforelse
        </div>
    </article>
</section>

<section class="ops-card table-card manager-dashboard-payments">
    <div class="manager-panel-heading">
        <h2>Pembayaran masuk bulan ini</h2>
        <strong>Rp {{ number_format($monthRevenue, 0, ',', '.') }}</strong>
    </div>
    <table>
        <thead><tr><th>Waktu</th><th>Invoice</th><th>Customer</th><th>Metode</th><th>Jumlah</th></tr></thead>
        <tbody>
            @forelse($monthPaymentRows->take(5) as $row)
                <tr>
                    <td>{{ $row['payment']->paid_at->format('d M H:i') }}</td>
                    <td>{{ $row['invoice']->invoice_number }}</td>
                    <td>{{ $row['invoice']->booking->customer_display_name }}</td>
                    <td>{{ strtoupper($row['payment']->method) }}</td>
                    <td>Rp {{ number_format($row['payment']->amount, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Belum ada pembayaran masuk bulan ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
