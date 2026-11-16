@php
    $monthInvoices = $invoices->filter(fn ($invoice) => $invoice->issued_at?->isCurrentMonth());
    $monthPaymentRows = $invoices->flatMap(fn ($invoice) => $invoice->payments->map(fn ($payment) => ['payment' => $payment, 'invoice' => $invoice]))
        ->filter(fn ($row) => $row['payment']->paid_at?->isCurrentMonth())
        ->sortByDesc(fn ($row) => $row['payment']->paid_at);
    $monthPayments = $monthPaymentRows->pluck('payment');
    $monthRevenue = $monthPayments->sum('amount');
    $pickupBookings = $bookings->where('pickup_type', 'pickup');
    $pickupRevenue = $monthInvoices->sum('pickup_delivery_fee');
    $topMechanic = $assignments->groupBy('mechanic_id')->sortByDesc->count()->first();
    $waitingCashierApproval = $bookings->whereIn('status', ['Menunggu persetujuan kasir', 'Menunggu konfirmasi bengkel'])->count();
    $readyForAssignment = $bookings->where('status', 'Menunggu penugasan mekanik')->count();
    $activeAssignments = $assignments->filter(fn ($assignment) => $assignment->booking->status !== 'Kendaraan diantar');
    $lowStockCount = $spareParts->filter(fn ($part) => $part->stock <= $part->minimum_stock)->count();
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'CONTROL CENTER',
        'title' => 'Seluruh bengkel dalam satu pandangan.',
        'description' => 'Data booking, pekerjaan, invoice, dan pembayaran terhubung dalam satu alur.',
        'link' => route('workspace.section', 'notifications'),
        'action' => 'Lihat pemantauan',
    ],
    'metrics' => [
        ['Uang diterima bulan ini', 'Rp '.number_format($monthRevenue, 0, ',', '.'), $monthPayments->count().' transaksi pembayaran'],
        ['Jumlah servis', $bookings->count(), $bookings->where('status', 'Sudah selesai')->count().' selesai'],
        ['Order antar jemput', $pickupBookings->count().' trip', 'Rp '.number_format($pickupRevenue, 0, ',', '.').' biaya pada invoice bulan ini'],
        ['Pekerjaan aktif', $activeAssignments->count(), $mechanics->count().' mekanik terdaftar'],
    ],
    'cards' => [
        ['kicker' => 'BOOKING', 'title' => $waitingCashierApproval.' menunggu Kasir · '.$readyForAssignment.' siap ditugaskan Kasir', 'description' => 'Kasir menyetujui booking dan memilih mekanik untuk meneruskan job.', 'link' => route('workspace.section', 'notifications'), 'action' => 'Lihat pemantauan →'],
        ['kicker' => 'KEUANGAN', 'title' => $invoices->whereIn('status', ['unpaid', 'partial'])->count().' invoice belum lunas', 'description' => 'Pantau penerimaan pembayaran dan tagihan aktif.', 'link' => route('workspace.section', 'notifications'), 'action' => 'Lihat ringkasan →'],
        ['kicker' => 'INVENTARIS', 'title' => $lowStockCount.' sparepart menipis', 'description' => 'Tambah item atau catat stok masuk/keluar.', 'link' => route('workspace.section', 'inventory'), 'action' => 'Kelola stok →'],
        ['kicker' => 'TIM MEKANIK', 'title' => $topMechanic?->first()?->mechanic?->name ?? 'Belum ada penugasan', 'description' => $topMechanic?->count() ? $topMechanic->count().' penugasan tercatat' : 'Status pekerjaan tim tersedia di ringkasan Manager.', 'link' => route('workspace.section', 'data'), 'action' => 'Pantau pekerjaan →'],
    ],
])

<section class="ops-card table-card">
    <h2>Booking terbaru</h2>
    <table>
        <thead><tr><th>Booking</th><th>Customer</th><th>Jadwal</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($bookings->take(8) as $booking)
                <tr><td>{{ $booking->booking_code }}</td><td>{{ $booking->customer_display_name }}</td><td>{{ $booking->service_date }} · {{ substr($booking->service_time, 0, 5) }}</td><td>{{ $booking->status }}</td></tr>
            @empty
                <tr><td colspan="4">Belum ada booking servis.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>

<section class="ops-card table-card">
    <h2>Pekerjaan mekanik terbaru</h2>
    <table>
        <thead><tr><th>Booking</th><th>Customer</th><th>Mekanik</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($activeAssignments->take(8) as $assignment)
                <tr><td>{{ $assignment->booking->booking_code }}</td><td>{{ $assignment->booking->customer_display_name }}</td><td>{{ $assignment->mechanic->name }}</td><td>{{ $assignment->booking->status }}</td></tr>
            @empty
                <tr><td colspan="4">Belum ada pekerjaan aktif. Booking yang disetujui Kasir akan muncul di penugasan.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>

<section class="ops-card table-card">
    <h2>Penerimaan pembayaran bulan ini</h2>
    <table>
        <thead><tr><th>Waktu</th><th>Invoice</th><th>Customer</th><th>Metode</th><th>Jumlah</th></tr></thead>
        <tbody>
            @forelse($monthPaymentRows->take(8) as $row)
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
