@php
    $todayInvoices = $invoices->filter(fn ($invoice) => $invoice->issued_at?->isToday());
    $todayRevenue = $todayInvoices->sum('paid_total');
    $pickupRevenue = $invoices->sum('pickup_delivery_fee');
    $unpaidInvoices = $invoices->whereIn('status', ['unpaid', 'partial']);
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'TRANSAKSI & UANG',
        'title' => 'Semua pembayaran terkendali.',
        'description' => 'Invoice, pembayaran COD, pendapatan trip, dan komisi ada di satu tempat.',
        'link' => route('workspace.section', 'invoice'),
        'action' => '+ Buat invoice',
    ],
    'metrics' => [
        ['Pendapatan hari ini', 'Rp '.number_format($todayRevenue, 0, ',', '.'), $todayInvoices->count().' invoice hari ini'],
        ['Invoice belum lunas', $unpaidInvoices->count(), 'Menunggu pembayaran'],
        ['Ongkos antar jemput', 'Rp '.number_format($pickupRevenue, 0, ',', '.'), 'Dari invoice terbit'],
        ['Invoice lunas', $invoices->where('status', 'paid')->count(), 'Siap untuk laporan'],
    ],
])

<section class="ops-card table-card">
    <h2>Invoice yang perlu diproses</h2>
    <table>
        <thead><tr><th>Invoice</th><th>Pelanggan</th><th>Total</th><th>Dibayar</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($unpaidInvoices as $invoice)
                <tr>
                    <td>{{ $invoice->invoice_number }}</td>
                    <td>{{ $invoice->booking->customer_display_name }}</td>
                    <td>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</td>
                    <td>Rp {{ number_format($invoice->paid_total, 0, ',', '.') }}</td>
                    <td><span class="status waiting">{{ $invoice->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5">Tidak ada invoice yang menunggu pembayaran.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
