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
    <p>Gunakan halaman ini sebagai dasar pencetakan laporan tutup kas setelah seluruh pembayaran hari ini dicatat.</p>
    <button class="ops-primary" type="button" data-print>Cetak laporan</button>
</section>
