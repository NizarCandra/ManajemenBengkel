@php
    $invoiceCandidates = $bookings->filter(fn ($booking) => ! $booking->invoice && ($booking->booking_source === 'offline' || in_array($booking->status, ['Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'], true)));
    $quoteFor = function ($booking) use ($pricingRule): array {
        $catalog = $booking->serviceCatalog;
        $labor = (float) ($catalog?->labor_price ?? 0);
        $parts = $catalog?->sparePart ? (float) $catalog->sparePart->selling_price * (int) $catalog->spare_part_quantity : 0;
        $delivery = $booking->pickup_type === 'pickup' ? (float) $pricingRule->pickup_delivery_fee : 0;
        $subtotal = $labor + $parts + $delivery;
        $discount = $catalog ? $pricingRule->discountFor($subtotal) : 0;

        return compact('catalog', 'labor', 'parts', 'delivery', 'subtotal', 'discount') + ['total' => max(0, $subtotal - $discount)];
    };
@endphp

<section class="ops-hero compact">
    <div>
        <span>INVOICE DARI ATURAN MANAGER</span>
        <h2>Kasir cukup terbitkan; harga tidak diinput ulang.</h2>
        <p>Jasa dari katalog layanan, sparepart dari stok aktif, serta biaya antar-jemput dan diskon dari aturan Manager.</p>
    </div>
</section>

<section class="ops-card form-card">
    <span class="kicker">INVOICE WALK-IN</span>
    <h2>Customer datang langsung</h2>
    <p>Buat invoice untuk customer offline tanpa booking online. Tarif jasa dan diskon mengikuti aturan Manager.</p>
    <form method="post" action="{{ route('cashier.invoices.offline') }}">
        @csrf
        <div class="form-row">
            <label>Nama customer<input name="customer_name" maxlength="100" required></label>
            <label>No. telepon <small>(opsional)</small><input name="customer_phone" type="tel" maxlength="30"></label>
            <label>Jasa servis
                <select name="service_catalog_id" required @disabled($serviceCatalogs->where('is_active', true)->isEmpty())>
                    <option value="">Pilih jasa</option>
                    @foreach($serviceCatalogs->where('is_active', true) as $catalog)
                        <option value="{{ $catalog->id }}">{{ $catalog->name }} · Rp {{ number_format($catalog->labor_price, 0, ',', '.') }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <label>Catatan <small>(opsional)</small><input name="note" maxlength="500" placeholder="Contoh: ganti oli dan pemeriksaan rem"></label>
        <button class="ops-primary" type="submit" @disabled($serviceCatalogs->where('is_active', true)->isEmpty())>Buat invoice walk-in</button>
        @if($serviceCatalogs->where('is_active', true)->isEmpty())<p class="inline-warning">Tambahkan layanan servis dari menu Layanan & Promo terlebih dahulu.</p>@endif
    </form>
</section>

@forelse($invoiceCandidates as $booking)
    @php($quote = $quoteFor($booking))
    <section class="ops-card invoice-preview">
        <div class="invoice-preview-heading">
            <div>
                <span class="kicker">{{ $booking->booking_code }} · {{ $booking->customer_display_name }}</span>
                <h2>{{ $booking->service }}</h2>
                <p>{{ $booking->pickup_type === 'pickup' ? 'Antar-jemput' : 'Datang sendiri' }} · Servis sudah selesai</p>
            </div>
            <form method="post" action="{{ route('invoices.store') }}">
                @csrf
                <input type="hidden" name="service_booking_id" value="{{ $booking->id }}">
                <label class="sr-only" for="service-catalog-{{ $booking->id }}">Harga jasa</label>
                <select id="service-catalog-{{ $booking->id }}" name="service_catalog_id" required @disabled($serviceCatalogs->where('is_active', true)->isEmpty())>
                    <option value="">Pilih harga jasa setelah pemeriksaan</option>
                    @foreach($serviceCatalogs->where('is_active', true) as $catalog)
                        <option value="{{ $catalog->id }}" @selected($booking->service_catalog_id === $catalog->id)>{{ $catalog->name }} · Rp {{ number_format($catalog->labor_price, 0, ',', '.') }}</option>
                    @endforeach
                </select>
                <button class="ops-primary" type="submit" @disabled($serviceCatalogs->where('is_active', true)->isEmpty())>Terbitkan invoice</button>
            </form>
        </div>
        @if($quote['catalog'])
            <div class="invoice-breakdown" aria-label="Rincian invoice">
                <p><span>Jasa · {{ $quote['catalog']->name }}</span><b>Rp {{ number_format($quote['labor'], 0, ',', '.') }}</b></p>
                @if($quote['catalog']->sparePart)
                    <p><span>Sparepart · {{ $quote['catalog']->sparePart->name }} × {{ $quote['catalog']->spare_part_quantity }}</span><b>Rp {{ number_format($quote['parts'], 0, ',', '.') }}</b></p>
                @endif
                @if($quote['delivery'])
                    <p><span>Antar-jemput</span><b>Rp {{ number_format($quote['delivery'], 0, ',', '.') }}</b></p>
                @endif
                @if($quote['discount'])
                    <p class="discount"><span>Diskon Manager</span><b>− Rp {{ number_format($quote['discount'], 0, ',', '.') }}</b></p>
                @endif
                <p class="total"><span>Total tagihan</span><b>Rp {{ number_format($quote['total'], 0, ',', '.') }}</b></p>
            </div>
        @else
            <p class="inline-warning">Pilih harga jasa hasil pemeriksaan di atas. Harga, sparepart, dan diskon mengikuti aturan yang diatur Manager.</p>
        @endif
    </section>
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">INVOICE</span>
        <h2>Belum ada servis selesai yang menunggu invoice</h2>
    </section>
@endforelse

<section class="ops-card table-card">
    <h2>Invoice diterbitkan</h2>
    <table><thead><tr><th>Nomor</th><th>Booking</th><th>Total</th><th>Status</th></tr></thead><tbody>
        @forelse($invoices as $invoice)
            <tr><td>{{ $invoice->invoice_number }}</td><td>{{ $invoice->booking->customer_display_name }}</td><td>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</td><td><span class="status {{ $invoice->status === 'paid' ? 'done' : 'waiting' }}">{{ $invoice->status }}</span></td></tr>
        @empty
            <tr><td colspan="4">Belum ada invoice.</td></tr>
        @endforelse
    </tbody></table>
</section>
