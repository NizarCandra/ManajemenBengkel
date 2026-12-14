<section class="ops-hero compact">
    <div>
        <span>RIWAYAT TRANSAKSI</span>
        <h2>Semua invoice dan pembayaran tercatat.</h2>
    </div>
</section>

<section class="ops-card table-card">
    <table>
        <thead><tr><th>Invoice</th><th>Customer</th><th>Antar jemput</th><th>Total</th><th>Dibayar</th><th>Status</th><th>Nota</th></tr></thead>
        <tbody>
            @forelse($invoices as $invoice)
                <tr>
                    <td>{{ $invoice->invoice_number }}</td>
                    <td>{{ $invoice->booking->customer_display_name }}</td>
                    <td>{{ $invoice->pickup_delivery_fee > 0 ? 'Ya' : 'Tidak' }}</td>
                    <td>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</td>
                    <td>
                        Rp {{ number_format($invoice->payments->where('status', 'paid')->where('method', '!=', 'demo')->sum('amount'), 0, ',', '.') }}
                        @if($invoice->payments->contains(fn ($payment) => $payment->method === 'demo' && $payment->status === 'paid'))
                            <small>Simulasi DEMO: Rp {{ number_format($invoice->payments->where('method', 'demo')->where('status', 'paid')->sum('amount'), 0, ',', '.') }}</small>
                        @endif
                    </td>
                    <td><span class="status {{ $invoice->status === 'paid' ? 'done' : 'waiting' }}">{{ $invoice->status === 'paid' && $invoice->payments->contains(fn ($payment) => $payment->method === 'demo' && $payment->status === 'paid') ? 'Lunas · DEMO' : $invoice->status }}</span></td>
                    <td><a class="ops-link-button" href="{{ route('workspace.section', ['section' => 'receipt', 'invoice_id' => $invoice->id]) }}">Lihat nota</a></td>
                </tr>
            @empty
                <tr><td colspan="7">Belum ada transaksi.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
