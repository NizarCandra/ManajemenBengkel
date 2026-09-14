<section class="ops-hero compact">
    <div>
        <span>PEMBAYARAN TERHUBUNG</span>
        <h2>Catat pembayaran invoice.</h2>
        <p>Cash, Transfer, QRIS, DP, Cicilan, dan COD dihitung ke invoice yang sama.</p>
    </div>
</section>

@forelse($invoices->whereIn('status', ['unpaid', 'partial']) as $invoice)
    <form method="post" action="{{ route('payments.store', $invoice) }}" class="ops-card form-card">
        @csrf
        <h2>{{ $invoice->invoice_number }} · Rp {{ number_format($invoice->grand_total - $invoice->paid_total, 0, ',', '.') }} tersisa</h2>
        <div class="form-row">
            <label>Metode
                <select name="method"><option value="cash">Cash</option><option value="transfer">Transfer</option><option value="qris">QRIS</option><option value="dp">DP</option><option value="installment">Cicilan</option><option value="cod">COD Mekanik</option></select>
            </label>
            <label>Nominal<input name="amount" type="number" min="1" max="{{ $invoice->grand_total - $invoice->paid_total }}" required></label>
            <label>Referensi<input name="reference_number" placeholder="Opsional"></label>
        </div>
        <button class="ops-primary" type="submit">Catat pembayaran</button>
    </form>
@empty
    <section class="ops-card"><h2>Tidak ada invoice menunggu pembayaran.</h2></section>
@endforelse
