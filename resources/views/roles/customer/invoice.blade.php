@php
    $invoiceBookings = $customerBookings->filter(fn ($booking) => $booking->invoice);
    $unpaidInvoiceCount = $invoiceBookings->filter(fn ($booking) => in_array($booking->invoice->status, ['unpaid', 'partial'], true))->count();
@endphp

<section class="ops-hero compact">
    <div>
        <span>TAGIHAN & PEMBAYARAN</span>
        <h2>Rincian biaya dan status pembayaran.</h2>
        <p>Bayar hanya melalui invoice resmi yang diterbitkan bengkel.</p>
    </div>
</section>

<div class="customer-section-heading">
    <div>
        <span class="kicker">INVOICE ANDA</span>
        <h2>{{ $invoiceBookings->count() }} invoice · {{ $unpaidInvoiceCount }} belum lunas</h2>
    </div>
</div>

@forelse($invoiceBookings as $booking)
    @php
        $invoice = $booking->invoice;
        $pendingPayment = $invoice->payments->where('status', 'pending')->sortByDesc('id')->first();
        $demoPayment = $invoice->payments->where('method', 'demo')->where('status', 'paid')->sortByDesc('id')->first();
        $realPaidTotal = $invoice->payments
            ->where('status', 'paid')
            ->where('method', '!=', 'demo')
            ->sum('amount');
        $remaining = max(0, (float) $invoice->grand_total - (float) $invoice->paid_total);
        $laborLabel = $booking->serviceCatalog?->spare_part_id
            ? 'Jasa pemasangan sparepart'
            : 'Jasa layanan servis';
        $subtotalBeforeDiscount = (float) $invoice->labor_total + (float) $invoice->parts_total + (float) $invoice->pickup_delivery_fee;
        $discountType = $invoice->discount_type;
        $discountValue = $invoice->discount_value;
        if (! $discountType && $invoice->discount_total > 0 && $subtotalBeforeDiscount > 0) {
            $discountType = 'percent';
            $discountValue = round(((float) $invoice->discount_total / $subtotalBeforeDiscount) * 100, 2);
        }
    @endphp

    <section class="ops-grid two customer-invoice-grid">
        <article class="ops-card">
            <span class="kicker">{{ $invoice->invoice_number }} · {{ $booking->booking_code }}</span>
            <h2>{{ $booking->service }}</h2>
            <dl class="detail-list">
                <div>
                    <dt>Jadwal servis</dt>
                    <dd>{{ \Carbon\Carbon::parse($booking->service_date)->translatedFormat('d M Y') }} · {{ \Carbon\Carbon::parse($booking->service_time)->format('H:i') }}</dd>
                </div>
                <div><dt>Status servis</dt><dd>{{ $booking->status }}</dd></div>
                <div><dt>Status invoice</dt><dd>{{ $demoPayment && $invoice->status === 'paid' ? 'Lunas (DEMO)' : ($invoice->status === 'paid' ? 'Lunas' : ($invoice->status === 'partial' ? 'Dibayar sebagian' : 'Belum lunas')) }}</dd></div>
            </dl>
            @if($invoice->items->isNotEmpty())
                <details class="customer-progress-details">
                    <summary>Rincian item invoice ({{ $invoice->items->count() }})</summary>
                    <ul class="invoice-item-list">
                        @foreach($invoice->items as $item)
                            <li>
                                <span>{{ $item->description }} × {{ $item->quantity }}</span>
                                <strong>Rp {{ number_format($item->line_total, 0, ',', '.') }}</strong>
                            </li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </article>

        <article class="ops-card customer-invoice-detail">
            <span class="kicker">RINCIAN TAGIHAN</span>
            <p><span>{{ $laborLabel }}</span><b>Rp {{ number_format($invoice->labor_total, 0, ',', '.') }}</b></p>
            @if($invoice->parts_total > 0)
                <p><span>Sparepart</span><b>Rp {{ number_format($invoice->parts_total, 0, ',', '.') }}</b></p>
            @endif
            @if($invoice->pickup_delivery_fee > 0)
                <p><span>Antar jemput</span><b>Rp {{ number_format($invoice->pickup_delivery_fee, 0, ',', '.') }}</b></p>
            @endif
            @if($invoice->discount_total > 0)
                <p class="discount">
                    <span>
                        Diskon promo
                        @if($discountType === 'percent')
                            ({{ rtrim(rtrim(number_format((float) $discountValue, 2, ',', '.'), '0'), ',') }}%)
                        @elseif($discountType === 'fixed')
                            (potongan nominal)
                        @endif
                    </span>
                    <b>− Rp {{ number_format($invoice->discount_total, 0, ',', '.') }}</b>
                </p>
            @endif
            <p class="total"><span>Total</span><b>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</b></p>
            <p><span>Dibayar sungguhan</span><b>Rp {{ number_format($realPaidTotal, 0, ',', '.') }}</b></p>

            @if($demoPayment)
                <p class="inline-warning"><strong>Invoice lunas untuk DEMO.</strong> Simulasi Rp {{ number_format($demoPayment->amount, 0, ',', '.') }} membuka langkah berikutnya agar alur aplikasi bisa dicoba. Ini bukan uang yang diterima bengkel—jangan serahkan kendaraan sungguhan.</p>
            @endif

            @if($pendingPayment && $pendingPayment->method === 'midtrans')
                <p class="inline-warning"><strong>Menunggu pembayaran Midtrans.</strong> Invoice belum lunas sampai Midtrans mengonfirmasi pembayaran.</p>
                @if($pendingPayment->gateway_redirect_url)
                    <a class="ops-primary" href="{{ $pendingPayment->gateway_redirect_url }}" rel="noopener">Lanjutkan checkout</a>
                @endif
            @elseif($pendingPayment)
                <p class="inline-warning"><strong>Pembayaran menunggu pemeriksaan Kasir.</strong> Pengajuan {{ strtoupper($pendingPayment->method) }} sebesar Rp {{ number_format($pendingPayment->amount, 0, ',', '.') }} belum dianggap lunas.</p>
            @elseif($invoice->status !== 'paid')
                @if($paymentDemoEnabled)
                    <form method="post" action="{{ route('customer.demo-payments.store', $invoice) }}" class="form-card customer-payment-form">
                        @csrf
                        <label>Nominal simulasi
                            <input name="amount" type="number" min="1" max="{{ (int) $remaining }}" value="{{ (int) $remaining }}" required>
                        </label>
                        @error('amount')<small class="form-error">{{ $message }}</small>@enderror
                        @error('payment')<small class="form-error">{{ $message }}</small>@enderror
                        <p class="inline-warning"><strong>Mode DEMO aktif.</strong> Simulasi akan memperbarui status invoice dan membuka langkah berikutnya agar semua alur dapat dicoba. Tidak ada uang sungguhan yang berpindah; jangan serahkan kendaraan sungguhan.</p>
                        <button class="ops-secondary" type="submit">Simulasikan pembayaran (DEMO)</button>
                    </form>
                @endif

                @if(! $paymentGatewayConfigured)
                    <p class="inline-warning">{{ $paymentDemoEnabled ? 'Pembayaran sungguhan belum diaktifkan. Gunakan simulasi DEMO untuk mencoba alur tanpa memindahkan uang.' : 'Checkout online belum aktif. Silakan hubungi Kasir untuk pembayaran langsung di bengkel.' }}</p>
                @else
                    <form method="post" action="{{ route('customer.payments.store', $invoice) }}" class="form-card customer-payment-form">
                        @csrf
                        <label>Nominal pembayaran
                            <input name="amount" type="number" min="1" max="{{ (int) $remaining }}" value="{{ (int) $remaining }}" required>
                            <small>Sisa tagihan Rp {{ number_format($remaining, 0, ',', '.') }}. Anda dapat membayar sebagian; invoice lunas setelah seluruh tagihan terbayar.</small>
                        </label>
                        @error('amount')<small class="form-error">{{ $message }}</small>@enderror
                        @error('payment')<small class="form-error">{{ $message }}</small>@enderror
                        <p>Pembayaran berlangsung di checkout aman Midtrans. Metode yang muncul ditentukan oleh akun merchant bengkel.</p>
                        <button class="ops-primary" type="submit">Bayar melalui Midtrans</button>
                    </form>
                @endif
            @else
                <p class="customer-paid-state"><strong>{{ $demoPayment ? 'Invoice lunas (DEMO).' : 'Invoice lunas.' }}</strong> {{ $demoPayment ? 'Status ini hanya untuk mencoba alur dan bukan pembayaran sungguhan.' : 'Terima kasih atas pembayaran Anda.' }}</p>
            @endif
        </article>
    </section>
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">BELUM ADA TAGIHAN</span>
        <h2>Invoice akan muncul setelah servis selesai.</h2>
        <p>Biaya jasa dan sparepart diperiksa bengkel sebelum tagihan diterbitkan. Anda tidak perlu membayar melalui tautan di luar aplikasi.</p>
        <div class="customer-booking-actions">
            <a class="ops-primary" href="{{ route('workspace.section', 'tracking') }}">Pantau servis</a>
            <a class="ops-link-button" href="{{ route('workspace.section', 'history') }}">Lihat riwayat servis</a>
        </div>
    </section>
@endforelse
