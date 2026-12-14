@php
    $realPaidTotal = fn ($invoice) => $invoice->payments
        ->where('status', 'paid')
        ->where('method', '!=', 'demo')
        ->sum('amount');
    $demoInvoices = $invoices->filter(fn ($invoice) => $invoice->payments->contains(fn ($payment) => $payment->method === 'demo' && $payment->status === 'paid'));
    $realInvoices = $invoices->reject(fn ($invoice) => $demoInvoices->contains('id', $invoice->id));
    $revenue = $invoices->sum($realPaidTotal);
    $tripRevenue = $realInvoices->sum('pickup_delivery_fee');
    $unpaid = $realInvoices->sum(fn ($invoice) => max(0, $invoice->grand_total - $realPaidTotal($invoice)));
@endphp

<section class="ops-hero compact">
    <div>
        <span>TUTUP KAS &amp; LAPORAN</span>
        <h2>Rekap untuk mencocokkan invoice dan pembayaran.</h2>
        <p>Gunakan rentang tanggal untuk mengunduh Excel atau PDF. Pembayaran DEMO tidak dihitung sebagai uang masuk dan dipisahkan dari laporan transaksi riil.</p>
    </div>
</section>

@include('roles.partials.cards', [
    'metrics' => [
        ['Pendapatan tercatat', 'Rp '.number_format($revenue, 0, ',', '.'), $invoices->count().' invoice'],
        ['Ongkos antar jemput', 'Rp '.number_format($tripRevenue, 0, ',', '.'), 'Dari layanan antar jemput'],
        ['Invoice belum lunas', 'Rp '.number_format($unpaid, 0, ',', '.'), 'Menunggu pembayaran'],
        ['Invoice lunas', $realInvoices->where('status', 'paid')->count(), $demoInvoices->count().' invoice DEMO dikecualikan'],
    ],
])

<section class="ops-card">
    <span class="kicker">TUTUP KAS</span>
    <h2>Ekspor rekap invoice</h2>
    <form class="report-export-form" method="get" action="{{ route('cashier.reports.export', 'excel') }}">
        <label>Mulai<input type="date" name="start" value="{{ request('start') }}"></label>
        <label>Sampai<input type="date" name="end" value="{{ request('end') }}"></label>
        <button class="ops-primary" type="submit">Unduh Excel</button>
        <button class="ops-secondary" type="submit" formaction="{{ route('cashier.reports.export', 'pdf') }}">Unduh PDF</button>
    </form>
    <button class="ops-link-button" type="button" data-print>Cetak halaman</button>
</section>
