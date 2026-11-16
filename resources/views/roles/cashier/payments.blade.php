@php
    $pendingPayments = $invoices->flatMap(fn ($invoice) => $invoice->payments
        ->where('status', 'pending')
        ->map(fn ($payment) => compact('invoice', 'payment')));
    $unpaidInvoices = $invoices
        ->whereIn('status', ['unpaid', 'partial'])
        ->filter(fn ($invoice) => ! $invoice->payments->contains('status', 'pending'));
@endphp

<section class="ops-hero compact">
    <div>
        <span>PEMBAYARAN & PELEPASAN KENDARAAN</span>
        <h2>Catat pelunasan dahulu, baru kendaraan boleh keluar.</h2>
        <p>Untuk antar-jemput, sistem otomatis mengirim job antar ke Mekanik setelah status invoice menjadi lunas. Tidak ada tombol antar sebelum itu.</p>
    </div>
</section>

@if($pendingPayments->isNotEmpty())
    <section class="ops-hero compact">
        <div>
            <span>VERIFIKASI TRANSFER / QRIS</span>
            <h2>{{ $pendingPayments->count() }} pembayaran menunggu konfirmasi Kasir.</h2>
            <p>Pastikan dana dan nomor referensi benar-benar masuk sebelum menekan tombol verifikasi.</p>
        </div>
    </section>

    @foreach($pendingPayments as $row)
        <article class="ops-card payment-card">
            <div class="payment-card-heading">
                <div>
                    <span class="kicker">{{ $row['invoice']->invoice_number }} · {{ $row['invoice']->booking->customer_display_name }}</span>
                    <h2>Rp {{ number_format($row['payment']->amount, 0, ',', '.') }}</h2>
                    <p>{{ strtoupper($row['payment']->method) }} · Referensi: {{ $row['payment']->reference_number ?: 'belum diisi' }}</p>
                </div>
                <span class="status waiting">Menunggu verifikasi</span>
            </div>
            <form method="post" action="{{ route('payments.confirm', $row['payment']) }}">
                @csrf
                <button class="ops-primary" type="submit">Dana sudah masuk — verifikasi pembayaran</button>
            </form>
        </article>
    @endforeach
@endif

@forelse($unpaidInvoices as $invoice)
    @php($remaining = $invoice->grand_total - $invoice->paid_total)
    <form method="post" action="{{ route('payments.store', $invoice) }}" class="ops-card form-card payment-card">
        @csrf
        <div class="payment-card-heading">
            <div>
                <span class="kicker">{{ $invoice->invoice_number }} · {{ $invoice->booking->booking_code }}</span>
                <h2>Rp {{ number_format($remaining, 0, ',', '.') }} tersisa</h2>
                <p>{{ $invoice->booking->customer_display_name }} · {{ $invoice->booking->pickup_type === 'pickup' ? 'Antar-jemput: job antar terbuka saat lunas' : 'Datang sendiri: tandai siap diambil saat lunas' }}</p>
            </div>
            <span class="status waiting">{{ $invoice->status === 'partial' ? 'Pembayaran sebagian' : 'Menunggu pembayaran' }}</span>
        </div>
        <div class="form-row">
            <label>Metode
                <select name="method"><option value="cash">Tunai</option><option value="qris">QRIS</option><option value="transfer">Transfer bank</option><option value="debit">Kartu debit</option><option value="credit">Kartu kredit</option><option value="dp">DP</option><option value="installment">Cicilan</option></select>
            </label>
            <label>Nominal diterima<input name="amount" type="text" inputmode="numeric" pattern="[0-9]*" value="{{ (int) $remaining }}" required></label>
            <label>No. referensi<input name="reference_number" placeholder="Opsional"></label>
        </div>
        <button class="ops-primary" type="submit">Catat pembayaran</button>
    </form>
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">PEMBAYARAN</span>
        <h2>Tidak ada tagihan yang menunggu pembayaran</h2>
    </section>
@endforelse

<section class="ops-card table-card">
    <h2>Status kendaraan setelah pembayaran</h2>
    <table>
        <thead><tr><th>Invoice</th><th>Customer</th><th>Mode</th><th>Status kendaraan</th></tr></thead>
        <tbody>
            @forelse($invoices->where('status', 'paid') as $invoice)
                <tr>
                    <td>{{ $invoice->invoice_number }}</td>
                    <td>{{ $invoice->booking->customer_display_name }}</td>
                    <td>{{ $invoice->booking->pickup_type === 'pickup' ? 'Antar-jemput' : 'Datang sendiri' }}</td>
                    <td><span class="status done">{{ $invoice->booking->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4">Belum ada invoice lunas.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
