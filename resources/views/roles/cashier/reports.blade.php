@php
    $revenue = $invoices->sum('paid_total');
    $tripRevenue = $invoices->sum('pickup_delivery_fee');
    $unpaid = $invoices->sum(fn ($invoice) => $invoice->grand_total - $invoice->paid_total);
@endphp

@include('roles.partials.cards', [
    'metrics' => [
        ['Pendapatan tercatat', 'Rp '.number_format($revenue, 0, ',', '.'), $invoices->count().' invoice'],
        ['Ongkos antar jemput', 'Rp '.number_format($tripRevenue, 0, ',', '.'), 'Dari layanan antar jemput'],
        ['Invoice belum lunas', 'Rp '.number_format($unpaid, 0, ',', '.'), 'Menunggu pembayaran'],
        ['Invoice lunas', $invoices->where('status', 'paid')->count(), 'Transaksi selesai'],
    ],
])

<section class="ops-card">
    <span class="kicker">TUTUP KAS</span>
    <h2>Rekap berdasarkan data invoice</h2>
    <form class="report-export-form" method="get" action="{{ route('cashier.reports.export', 'excel') }}">
        <label>Mulai<input type="date" name="start" value="{{ request('start') }}"></label>
        <label>Sampai<input type="date" name="end" value="{{ request('end') }}"></label>
        <button class="ops-primary" type="submit">Unduh Excel</button>
        <button class="ops-secondary" type="submit" formaction="{{ route('cashier.reports.export', 'pdf') }}">Unduh PDF</button>
    </form>
    <button class="ops-link-button" type="button" data-print>Cetak halaman</button>
</section>
