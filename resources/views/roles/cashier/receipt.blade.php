@php
    $requestedInvoiceId = request()->query('invoice_id');
    $validRequestedInvoiceId = is_scalar($requestedInvoiceId) && filter_var($requestedInvoiceId, FILTER_VALIDATE_INT) !== false;
    $selectedInvoiceId = $validRequestedInvoiceId ? (int) $requestedInvoiceId : null;
    $invoice = request()->query->has('invoice_id')
        ? ($selectedInvoiceId ? $invoices->firstWhere('id', $selectedInvoiceId) : null)
        : $invoices->first();
@endphp

<section class="ops-card cashier-receipt-picker">
    <form method="get" action="{{ route('workspace.section', 'receipt') }}">
        <label for="receipt-invoice">Pilih invoice
            <select id="receipt-invoice" name="invoice_id" required @disabled($invoices->isEmpty())>
                <option value="">Pilih invoice untuk melihat nota</option>
                @foreach($invoices as $candidate)
                    <option value="{{ $candidate->id }}" @selected($invoice?->id === $candidate->id)>
                        {{ $candidate->invoice_number }} · {{ $candidate->booking->customer_display_name }} · Rp {{ number_format($candidate->grand_total, 0, ',', '.') }}
                    </option>
                @endforeach
            </select>
        </label>
        <button class="ops-secondary" type="submit" @disabled($invoices->isEmpty())>Tampilkan nota</button>
    </form>
</section>

@if($invoice)
    @php
        $demoPaid = $invoice->payments->where('method', 'demo')->where('status', 'paid')->sum('amount');
        $realPaid = $invoice->payments->where('status', 'paid')->where('method', '!=', 'demo')->sum('amount');
    @endphp
    <section class="receipt ops-card cashier-receipt">
        <span class="kicker">KarterGo · NOTA SERVIS</span>
        <h2>{{ $invoice->invoice_number }}</h2>
        <p>{{ $invoice->booking->customer_display_name }} · {{ $invoice->booking->service }}</p>
        <p class="receipt-meta">{{ $invoice->booking->booking_code }} · {{ $invoice->issued_at?->format('d M Y H:i') ?? 'Tanggal tidak tersedia' }}</p>
        <hr>
        @foreach($invoice->items as $item)
            <p><span>{{ $item->description }} × {{ $item->quantity }}</span><b>Rp {{ number_format($item->line_total, 0, ',', '.') }}</b></p>
        @endforeach
        <hr>
        <p><span>Biaya Jasa</span><b>Rp {{ number_format($invoice->labor_total, 0, ',', '.') }}</b></p>
        <p><span>Sparepart</span><b>Rp {{ number_format($invoice->parts_total, 0, ',', '.') }}</b></p>
        <p><span>Biaya Antar Jemput</span><b>Rp {{ number_format($invoice->pickup_delivery_fee, 0, ',', '.') }}</b></p>
        @if($invoice->discount_total > 0)
            <p class="receipt-discount"><span>Diskon</span><b>− Rp {{ number_format($invoice->discount_total, 0, ',', '.') }}</b></p>
        @endif
        <hr>
        <p class="total"><span>Total</span><b>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</b></p>
        <p><span>Status pembayaran</span><b>{{ $demoPaid > 0 && $invoice->status === 'paid' ? 'Lunas · DEMO' : ucfirst($invoice->status) }}</b></p>
        <p><span>Dibayar sungguhan</span><b>Rp {{ number_format($realPaid, 0, ',', '.') }}</b></p>
        @if($demoPaid > 0)
            <p><span>Simulasi DEMO (bukan uang diterima)</span><b>Rp {{ number_format($demoPaid, 0, ',', '.') }}</b></p>
        @endif
        @if($invoice->grand_total > $invoice->paid_total)
            <p><span>Sisa tagihan</span><b>Rp {{ number_format($invoice->grand_total - $invoice->paid_total, 0, ',', '.') }}</b></p>
        @endif
        <button class="ops-primary" type="button" data-print>Cetak nota</button>
    </section>
@elseif(request()->query->has('invoice_id'))
    <section class="ops-card ops-empty-state cashier-receipt-empty">
        <span class="kicker">NOTA SERVIS</span>
        <h2>Invoice tidak ditemukan.</h2>
        <p>Pilih invoice yang tersedia untuk menampilkan nota.</p>
    </section>
@else
    <section class="ops-card ops-empty-state cashier-receipt-empty">
        <span class="kicker">NOTA SERVIS</span>
        <h2>Belum ada nota untuk dicetak.</h2>
    </section>
@endif
