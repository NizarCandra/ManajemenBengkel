@php
    $todayPayments = $invoices->flatMap(fn ($invoice) => $invoice->payments
        ->where('status', 'paid')
        ->where('method', '!=', 'demo')
        ->filter(fn ($payment) => $payment->paid_at?->isToday())
        ->map(fn ($payment) => ['invoice' => $invoice, 'payment' => $payment]));
    $todayRevenue = $todayPayments->sum(fn ($row) => $row['payment']->amount);
    $pendingManualPayments = $invoices->flatMap(fn ($invoice) => $invoice->payments
        ->where('status', 'pending')
        ->where('method', '!=', 'midtrans'));
    $gatewayPendingPayments = $invoices->flatMap(fn ($invoice) => $invoice->payments
        ->where('status', 'pending')
        ->where('method', 'midtrans'));
    $unpaidInvoices = $invoices->whereIn('status', ['unpaid', 'partial']);
    $awaitingApproval = $bookings->where('booking_source', 'online')->whereIn('status', ['Menunggu persetujuan kasir', 'Menunggu konfirmasi bengkel']);
    $readyForAssignment = $bookings->filter(fn ($booking) => $booking->status === 'Menunggu penugasan mekanik' && ! $booking->assignment);
    $invoiceCandidateStatuses = ['Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'];
    $invoiceCandidates = $bookings->filter(fn ($booking) => ! $booking->invoice && in_array($booking->status, $invoiceCandidateStatuses, true));
    $outstandingBalance = $unpaidInvoices->sum(fn ($invoice) => max(0, $invoice->grand_total - $invoice->paid_total));
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'TRANSAKSI & UANG',
        'title' => 'Semua pembayaran terkendali.',
        'description' => 'Pantau uang masuk dan antrean kerja Kasir tanpa mengulang daftar invoice.',
        'link' => route('workspace.section', 'invoice'),
        'action' => 'Tagih servis selesai',
    ],
    'metrics' => [
        ['Uang masuk hari ini', 'Rp '.number_format($todayRevenue, 0, ',', '.'), $todayPayments->count().' pembayaran tercatat'],
        ['Pembayaran menunggu', $pendingManualPayments->count() + $gatewayPendingPayments->count(), $pendingManualPayments->count().' verifikasi manual · '.$gatewayPendingPayments->count().' checkout berjalan'],
        ['Booking baru', $awaitingApproval->count(), 'Menunggu keputusan Kasir'],
        ['Siap ditugaskan', $readyForAssignment->count(), 'Booking menunggu mekanik'],
    ],
])

<section class="ops-card cashier-queue-card">
    <div class="cashier-section-heading">
        <div>
            <span class="kicker">TINDAKAN BERIKUTNYA</span>
            <h2>Antrean Kasir</h2>
        </div>
    </div>
    <div class="cashier-queue-links">
        <a href="{{ route('workspace.section', 'booking') }}">
            <span>Booking &amp; penugasan</span>
            <strong>{{ $awaitingApproval->count() }} perlu persetujuan · {{ $readyForAssignment->count() }} siap ditugaskan</strong>
        </a>
        <a href="{{ route('workspace.section', 'invoice') }}">
            <span>Tagih servis selesai</span>
            <strong>{{ $invoiceCandidates->count() }} servis menunggu invoice</strong>
        </a>
        <a href="{{ route('workspace.section', 'payments') }}">
            <span>Tagihan &amp; verifikasi</span>
            <strong>{{ $unpaidInvoices->count() }} tagihan · {{ $pendingManualPayments->count() }} verifikasi manual · {{ $gatewayPendingPayments->count() }} checkout berjalan · Rp {{ number_format($outstandingBalance, 0, ',', '.') }}</strong>
        </a>
    </div>
</section>

<section class="ops-card table-card cashier-today-payments">
    <div class="cashier-section-heading">
        <div>
            <span class="kicker">PEMBAYARAN TERVERIFIKASI</span>
            <h2>Uang masuk hari ini</h2>
        </div>
        <a href="{{ route('workspace.section', 'transactions') }}">Riwayat transaksi</a>
    </div>
    <table>
        <thead><tr><th>Invoice</th><th>Pelanggan</th><th>Metode</th><th>Nominal</th><th>Waktu</th></tr></thead>
        <tbody>
            @forelse($todayPayments->take(5) as $row)
                <tr>
                    <td>{{ $row['invoice']->invoice_number }}</td>
                    <td>{{ $row['invoice']->booking->customer_display_name }}</td>
                    <td>{{ strtoupper($row['payment']->method) }}</td>
                    <td>Rp {{ number_format($row['payment']->amount, 0, ',', '.') }}</td>
                    <td>{{ $row['payment']->paid_at->format('H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="5">Belum ada pembayaran masuk hari ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
