@php($invoice = $invoices->first())

@if($invoice)
    <section class="receipt ops-card">
        <span class="kicker">BENGKEL APPS · NOTA SERVIS</span>
        <h2>{{ $invoice->invoice_number }}</h2>
        <p>{{ $invoice->booking->user->name }} · {{ $invoice->booking->service }}</p>
        <hr>
        <p><span>Biaya Jasa</span><b>Rp {{ number_format($invoice->labor_total, 0, ',', '.') }}</b></p>
        <p><span>Sparepart</span><b>Rp {{ number_format($invoice->parts_total, 0, ',', '.') }}</b></p>
        <p><span>Biaya Antar Jemput</span><b>Rp {{ number_format($invoice->pickup_delivery_fee, 0, ',', '.') }}</b></p>
        <hr>
        <p class="total"><span>Total</span><b>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</b></p>
        <button class="ops-primary" type="button" data-print>Cetak nota</button>
    </section>
@else
    <section class="ops-card"><h2>Belum ada nota untuk dicetak.</h2><p>Buat invoice terlebih dahulu dari menu Buat Invoice.</p></section>
@endif
