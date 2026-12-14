@php
    $pendingPayments = $invoices->flatMap(fn ($invoice) => $invoice->payments
        ->where('status', 'pending')
        ->where('method', '!=', 'midtrans')
        ->map(fn ($payment) => ['invoice' => $invoice, 'payment' => $payment]));
    $gatewayPendingPayments = $invoices->flatMap(fn ($invoice) => $invoice->payments
        ->where('status', 'pending')
        ->where('method', 'midtrans')
        ->map(fn ($payment) => ['invoice' => $invoice, 'payment' => $payment]));
    $unpaidInvoices = $invoices
        ->whereIn('status', ['unpaid', 'partial'])
        ->filter(fn ($invoice) => ! $invoice->payments->contains('status', 'pending'));
@endphp

<section class="ops-hero compact">
    <div>
        <span>PEMBAYARAN & PELEPASAN KENDARAAN</span>
        <h2>Catat pelunasan dahulu, baru kendaraan boleh keluar.</h2>
        <p>Pembayaran online melalui checkout Midtrans akan tercatat otomatis setelah statusnya dikonfirmasi server. Kasir tidak perlu memeriksa bukti transfer; gunakan form di bawah hanya untuk uang yang diterima langsung di bengkel.</p>
    </div>
</section>

@if($pendingPayments->isNotEmpty())
    <section class="ops-hero compact">
        <div>
            <span>VERIFIKASI TRANSFER / QRIS</span>
            <h2>{{ $pendingPayments->count() }} pembayaran menunggu konfirmasi Kasir.</h2>
            <p>Periksa dana di rekening atau akun merchant milik bengkel sebelum mengonfirmasi. Jangan gunakan rekening pribadi Kasir; bukti unggahan saja tidak memastikan dana sudah diterima.</p>
        </div>
    </section>

    @foreach($pendingPayments as $row)
        <article class="ops-card payment-card">
            <div class="payment-card-heading">
                <div>
                    <span class="kicker">{{ $row['invoice']->invoice_number }} · {{ $row['invoice']->booking->customer_display_name }}</span>
                    <h2>Rp {{ number_format($row['payment']->amount, 0, ',', '.') }}</h2>
                    <p>{{ strtoupper($row['payment']->method) }} · Referensi: {{ $row['payment']->reference_number ?: 'belum diisi' }}</p>
                    @if($row['payment']->proof_path)
                        <a class="ops-secondary payment-proof-link" href="{{ route('payments.proof', $row['payment']) }}" target="_blank" rel="noopener">Lihat bukti pembayaran</a>
                    @else
                        <p>Bukti pembayaran tidak tersedia.</p>
                    @endif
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

@if($gatewayPendingPayments->isNotEmpty())
    <section class="ops-hero compact">
        <div>
            <span>CHECKOUT MIDTRANS</span>
            <h2>{{ $gatewayPendingPayments->count() }} checkout masih menunggu customer.</h2>
            <p>Status ini belum dianggap lunas dan tidak dapat diverifikasi manual oleh Kasir.</p>
        </div>
    </section>
    @foreach($gatewayPendingPayments as $row)
        <article class="ops-card payment-card">
            <span class="kicker">{{ $row['invoice']->invoice_number }} · {{ $row['invoice']->booking->customer_display_name }}</span>
            <h2>Rp {{ number_format($row['payment']->amount, 0, ',', '.') }}</h2>
            <p>Menunggu konfirmasi otomatis dari Midtrans.</p>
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
                @if($invoice->discount_total > 0)
                    @php($paymentSubtotal = (float) $invoice->labor_total + (float) $invoice->parts_total + (float) $invoice->pickup_delivery_fee)
                    @php($paymentDiscountType = $invoice->discount_type ?: 'percent')
                    @php($paymentDiscountValue = $invoice->discount_value ?? ($paymentSubtotal > 0 ? round(((float) $invoice->discount_total / $paymentSubtotal) * 100, 2) : 0))
                    <p class="payment-discount">
                        Diskon promo
                        @if($paymentDiscountType === 'percent')
                            ({{ rtrim(rtrim(number_format((float) $paymentDiscountValue, 2, ',', '.'), '0'), ',') }}%)
                        @else
                            (potongan nominal)
                        @endif
                        − Rp {{ number_format($invoice->discount_total, 0, ',', '.') }} sudah dikurangi dari total tagihan.
                    </p>
                @endif
                <p>Untuk pembayaran langsung yang sudah diterima di bengkel. Pembayaran online Midtrans dicatat otomatis.</p>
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
    <h2>Status kendaraan &amp; serah-terima</h2>
    <table>
        <thead><tr><th>Invoice</th><th>Customer</th><th>Mode</th><th>Status kendaraan</th><th>Tindakan</th></tr></thead>
        <tbody>
            @forelse($invoices->where('status', 'paid') as $invoice)
                <tr>
                    <td>{{ $invoice->invoice_number }}</td>
                    <td>{{ $invoice->booking->customer_display_name }}</td>
                    <td>{{ $invoice->booking->pickup_type === 'pickup' ? 'Antar-jemput' : 'Datang sendiri' }}</td>
                    <td>
                        <span class="status done">{{ $invoice->booking->status }}</span>
                        @if($invoice->payments->contains(fn ($payment) => $payment->method === 'demo' && $payment->status === 'paid'))
                            <small>Alur pembayaran DEMO · bukan uang diterima</small>
                        @endif
                    <td>
                        @if($invoice->booking->pickup_type === 'self' && $invoice->booking->status === 'Siap diambil customer')
                            <form method="post" action="{{ route('cashier.customer-pickup.confirm', $invoice) }}" onsubmit="return confirm('Konfirmasi bahwa kendaraan sudah diserahkan kepada customer?')">
                                @csrf
                                <button class="ops-secondary" type="submit">Konfirmasi pengambilan</button>
                            </form>
                        @else
                            —
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Belum ada invoice lunas.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
