@php
    $invoiceCandidateStatuses = ['Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'];
    $invoiceCandidates = $bookings->filter(fn ($booking) => ! $booking->invoice && in_array($booking->status, $invoiceCandidateStatuses, true));
    $quoteFor = function ($booking) use ($pricingRule): array {
        $catalog = $booking->serviceCatalog;
        $workRequest = $booking->serviceWorkRequests
            ->whereIn('status', ['approved', 'recorded'])
            ->whereNull('invoice_id')
            ->sortByDesc('id')
            ->first();
        $labor = (float) ($workRequest?->labor_price ?? $catalog?->labor_price ?? 0);
        $catalogParts = $workRequest
            ? (float) $workRequest->unit_price * (int) $workRequest->quantity
            : ($catalog?->sparePart ? (float) $catalog->sparePart->selling_price * (int) $catalog->spare_part_quantity : 0);
        $requestedParts = $booking->partRequests->where('status', 'approved')->whereNull('invoice_id');
        $parts = $catalogParts + $requestedParts->sum(fn ($partRequest) => (float) $partRequest->unit_price * $partRequest->quantity);
        $delivery = $booking->pickup_type === 'pickup' ? (float) $pricingRule->pickup_delivery_fee : 0;
        $subtotal = $labor + $parts + $delivery;
        $discount = $catalog ? $pricingRule->discountFor($subtotal) : 0;

        return compact('catalog', 'workRequest', 'labor', 'parts', 'catalogParts', 'requestedParts', 'delivery', 'subtotal', 'discount') + ['total' => max(0, $subtotal - $discount)];
    };
@endphp

<section class="ops-hero compact">
    <div>
        <span>TAGIHAN SERVIS SELESAI</span>
        <h2>Terbitkan invoice setelah mekanik menyelesaikan pekerjaan.</h2>
        <p>Servis walk-in yang langsung selesai dan dibayar dicatat dari halaman Booking &amp; Walk-in.</p>
    </div>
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
                @if($booking->serviceCatalog)
                    <input type="hidden" name="service_catalog_id" value="{{ $booking->serviceCatalog->id }}">
                    <p class="invoice-selected-service">
                        {{ $quote['workRequest'] ? ($quote['workRequest']->status === 'recorded' ? 'Jasa dicatat Mekanik:' : 'Jasa disetujui Customer:') : 'Pilihan customer:' }}
                        <strong>{{ $quote['workRequest']?->service_name ?? $booking->serviceCatalog->name }} · Rp {{ number_format($quote['labor'], 0, ',', '.') }}</strong>
                    </p>
                    @if($quote['workRequest'])
                        <small>Diagnosa Mekanik: {{ $quote['workRequest']->diagnosis }}</small>
                        @if($quote['workRequest']->part_name && $quote['workRequest']->quantity === 0)
                            <small>Jasa terkait {{ $quote['workRequest']->part_name }} · barang sudah disetujui terpisah</small>
                        @endif
                    @endif
                @else
                    <p class="inline-warning">Sparepart yang disetujui belum mencakup jasa pengerjaan. Mekanik perlu mencatat jasa pemasangan terkait dari katalog Manager; jasa tidak perlu persetujuan terpisah.</p>
                @endif
                <button class="ops-primary" type="submit" @disabled(! $booking->serviceCatalog || $booking->partRequests->contains('status', 'pending') || $booking->serviceWorkRequests->contains('status', 'pending'))>Terbitkan invoice</button>
            </form>
        </div>
        @if($booking->partRequests->contains('status', 'pending'))
            <p class="inline-warning">Invoice menunggu keputusan Customer untuk permintaan sparepart.</p>
        @endif
        @if($booking->serviceWorkRequests->contains('status', 'pending'))
            <p class="inline-warning">Invoice menunggu persetujuan Customer atas usulan jasa servis.</p>
        @endif
        <div class="invoice-breakdown" aria-label="Rincian invoice">
            @if($quote['catalog'])
                <p><span>Jasa · {{ $quote['workRequest']?->service_name ?? $quote['catalog']->name }}</span><b>Rp {{ number_format($quote['labor'], 0, ',', '.') }}</b></p>
                @if($quote['workRequest'] && $quote['workRequest']->quantity > 0)
                    <p><span>Sparepart paket · {{ $quote['workRequest']->part_name }} × {{ $quote['workRequest']->quantity }}</span><b>Rp {{ number_format($quote['catalogParts'], 0, ',', '.') }}</b></p>
                @elseif($quote['catalog']->sparePart)
                    <p><span>Sparepart · {{ $quote['catalog']->sparePart->name }} × {{ $quote['catalog']->spare_part_quantity }}</span><b>Rp {{ number_format($quote['catalogParts'], 0, ',', '.') }}</b></p>
                @endif
            @else
                <p><span>Jasa pengerjaan</span><b>Menunggu usulan tarif Mekanik</b></p>
            @endif
            @foreach($quote['requestedParts'] as $partRequest)
                <p><span>Disetujui Customer · {{ $partRequest->part_name }} × {{ $partRequest->quantity }}</span><b>Rp {{ number_format((float) $partRequest->unit_price * $partRequest->quantity, 0, ',', '.') }}</b></p>
            @endforeach
            @if($quote['delivery'])
                <p><span>Antar-jemput</span><b>Rp {{ number_format($quote['delivery'], 0, ',', '.') }}</b></p>
            @endif
            @if($quote['discount'])
                <p class="discount"><span>Diskon Manager</span><b>− Rp {{ number_format($quote['discount'], 0, ',', '.') }}</b></p>
            @endif
            @if($quote['catalog'])
                <p class="total"><span>Total tagihan</span><b>Rp {{ number_format($quote['total'], 0, ',', '.') }}</b></p>
            @else
                <p class="total"><span>Biaya terkonfirmasi · belum termasuk jasa</span><b>Rp {{ number_format($quote['parts'] + $quote['delivery'], 0, ',', '.') }}</b></p>
            @endif
        </div>
        @unless($quote['catalog'])
            <p class="inline-warning">Antar-jemput adalah biaya pengiriman, bukan jasa pengerjaan. Setelah Mekanik mencatat jasa pemasangan yang sesuai dari katalog Manager, jasa dan sparepart yang sudah disetujui akan masuk ke invoice.</p>
        @endunless
    </section>
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">INVOICE</span>
        <h2>Tidak ada servis selesai yang menunggu invoice</h2>
    </section>
@endforelse

<section class="ops-card cashier-archive-link">
    <div>
        <span class="kicker">ARSIP INVOICE</span>
        <h2>Invoice terbit dan pembayaran</h2>
        <p>Riwayat transaksi menyediakan daftar invoice lengkap dan tautan ke nota masing-masing.</p>
    </div>
    <a class="ops-secondary" href="{{ route('workspace.section', 'transactions') }}">Buka riwayat transaksi</a>
</section>
