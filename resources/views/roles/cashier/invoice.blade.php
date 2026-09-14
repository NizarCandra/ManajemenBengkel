@php
    $invoiceCandidates = $bookings->filter(fn ($booking) => ! $booking->invoice);
@endphp

<section class="ops-hero compact">
    <div>
        <span>INVOICE TERHUBUNG</span>
        <h2>Tarik booking yang sudah selesai.</h2>
        <p>Biaya antar jemput otomatis ditambahkan jika Customer memilih layanan tersebut.</p>
    </div>
</section>

<form method="post" action="{{ route('invoices.store') }}" class="ops-card form-card">
    @csrf
    <div class="form-row">
        <label>Booking
            <select name="service_booking_id" required>
                <option value="">Pilih booking</option>
                @foreach($invoiceCandidates as $booking)
                    <option value="{{ $booking->id }}">{{ $booking->booking_code }} · {{ $booking->user->name }} · {{ $booking->service }}</option>
                @endforeach
            </select>
        </label>
        <label>Biaya jasa<input name="labor_total" type="number" min="0" value="100000" required></label>
        <label>Sparepart<input name="parts_total" type="number" min="0" value="0" required></label>
    </div>
    <label>Diskon<input name="discount_total" type="number" min="0" value="0"></label>
    <button class="ops-primary" type="submit" @disabled($invoiceCandidates->isEmpty())>Buat invoice</button>
</form>

<section class="ops-card table-card">
    <h2>Invoice diterbitkan</h2>
    <table>
        <thead><tr><th>Nomor</th><th>Booking</th><th>Total</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($invoices as $invoice)
                <tr><td>{{ $invoice->invoice_number }}</td><td>{{ $invoice->booking->user->name }}</td><td>Rp {{ number_format($invoice->grand_total, 0, ',', '.') }}</td><td>{{ $invoice->status }}</td></tr>
            @empty
                <tr><td colspan="4">Belum ada invoice.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
