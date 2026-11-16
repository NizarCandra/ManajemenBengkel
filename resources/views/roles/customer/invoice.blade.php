@if($hasRealBooking)
    @php($invoice = $latestBooking->invoice)
    @php($pendingPayment = $invoice?->payments?->firstWhere('status', 'pending'))

    <section class="ops-hero compact">
        <div>
            <span>E-INVOICE · {{ $latestBooking->booking_code }}</span>
            <h2>{{ ! $invoice ? 'Invoice sedang disiapkan.' : ($pendingPayment ? 'Pembayaran menunggu verifikasi.' : 'Invoice tersedia.') }}</h2>
        </div>
    </section>

    <section class="ops-grid two">
        <article class="ops-card">
            <span class="kicker">RINGKASAN PESANAN</span>
            <h3>{{ $latestBooking->service }}</h3>
            <dl class="detail-list">
                <div><dt>Jadwal</dt><dd>{{ \Carbon\Carbon::parse($latestBooking->service_date)->translatedFormat('d M Y') }} · {{ \Carbon\Carbon::parse($latestBooking->service_time)->format('H:i') }}</dd></div>
                <div><dt>Opsi kedatangan</dt><dd>{{ $pickup ? 'Antar jemput' : 'Datang sendiri' }}</dd></div>
                <div><dt>Status servis</dt><dd>{{ $latestBooking->status }}</dd></div>
            </dl>
        </article>

        @if($invoice)
            <article class="ops-card invoice-detail">
                <span class="kicker">{{ $invoice->invoice_number }}</span>
                <h3>Rincian tagihan</h3>
                <p><span>Biaya jasa</span><b>Rp {{ number_format($invoice->labor_total, 0, ',', '.') }}</b></p>
                <p><span>Sparepart</span><b>Rp {{ number_format($invoice->parts_total, 0, ',', '.') }}</b></p>
                <p><span>Antar jemput</span><b>Rp {{ number_format($invoice->pickup_delivery_fee, 0, ',', '.') }}</b></p>
                <p class="total"><span>Total</span><b>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</b></p>
                <p><span>Sudah dibayar</span><b>Rp {{ number_format($invoice->paid_total, 0, ',', '.') }}</b></p>

                @if($pendingPayment)
                    <p><span>Menunggu verifikasi</span><b>Rp {{ number_format($pendingPayment->amount, 0, ',', '.') }}</b></p>
                    <p class="inline-warning">Permintaan {{ strtoupper($pendingPayment->method) }} sudah dikirim. Invoice belum lunas sampai Kasir mengonfirmasi dana masuk.</p>
                @elseif($invoice->status !== 'paid')
                    @php($remaining = max(0, (float) $invoice->grand_total - (float) $invoice->paid_total))
                    <form method="post" action="{{ route('customer.payments.store', $invoice) }}" class="form-card">
                        @csrf
                        <label>Bayar melalui aplikasi
                            <select name="method"><option value="transfer">Transfer</option><option value="qris">QRIS</option></select>
                        </label>
                        <label>Nominal pelunasan
                            <input name="amount" type="number" min="1" max="{{ $remaining }}" value="{{ min((float) old('amount', $remaining), $remaining) }}" required>
                            <small>Sisa tagihan: Rp {{ number_format($remaining, 0, ',', '.') }}. Ubah nominal hanya bila membayar sebagian.</small>
                        </label>
                        <label>Referensi pembayaran<input name="reference_number" placeholder="Opsional"></label>
                        <button class="ops-primary" type="submit">Ajukan verifikasi pembayaran</button>
                    </form>
                @else
                    <p class="inline-warning">Invoice sudah lunas.</p>
                @endif
            </article>
        @else
            <article class="ops-card">
                <span class="kicker">METODE PEMBAYARAN</span>
                <h3>Pilih setelah invoice terbit</h3>
                <div class="tag-row"><span>Transfer</span><span>QRIS</span><span>Cash</span><span>COD mekanik</span></div>
            </article>
        @endif
    </section>
@else
    @include('roles.partials.cards', [
        'hero' => [
            'kicker' => 'E-INVOICE & BAYAR',
            'title' => 'Tagihan servismu transparan.',
            'description' => 'Rincian biaya jasa, sparepart, dan antar jemput tersedia sebelum kendaraan diantar.',
            'link' => route('workspace.section', 'booking'),
            'action' => '+ Buat booking',
        ],
        'metrics' => [
            ['Biaya jasa', 'Rp 100 rb', 'Estimasi'],
            ['Sparepart', 'Rp 150 rb', 'Setelah persetujuan'],
            ['Antar jemput', 'Rp 30 rb', 'Jika dipilih'],
            ['Total contoh', 'Rp 280 rb', 'Belum dibayar'],
        ],
    ])
@endif
