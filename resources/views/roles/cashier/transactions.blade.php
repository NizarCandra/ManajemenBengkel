<section class="ops-hero compact">
    <div>
        <span>RIWAYAT TRANSAKSI</span>
        <h2>Semua invoice dan pembayaran tercatat.</h2>
        <p>Gunakan pencarian browser untuk mencari nama customer atau nomor invoice.</p>
    </div>
</section>

<section class="ops-card table-card">
    <table>
        <thead><tr><th>Invoice</th><th>Customer</th><th>Antar jemput</th><th>Total</th><th>Dibayar</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($invoices as $invoice)
                <tr>
                    <td>{{ $invoice->invoice_number }}</td>
                    <td>{{ $invoice->booking->user->name }}</td>
                    <td>{{ $invoice->pickup_delivery_fee > 0 ? 'Ya' : 'Tidak' }}</td>
                    <td>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</td>
                    <td>Rp {{ number_format($invoice->paid_total, 0, ',', '.') }}</td>
                    <td><span class="status {{ $invoice->status === 'paid' ? 'done' : 'waiting' }}">{{ $invoice->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="6">Belum ada transaksi.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
