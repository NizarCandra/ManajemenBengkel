<section class="ops-hero compact">
    <div>
        <span>RIWAYAT SERVIS</span>
        <h2>Semua booking dan perawatan kendaraan.</h2>
        <p>Periksa jadwal, status, dan tagihan dari setiap kunjungan.</p>
    </div>
</section>

<section class="ops-card table-card">
    <div class="table-heading">
        <div>
            <span class="kicker">CATATAN SERVIS</span>
            <h2>{{ $customerBookings->count() ? 'Riwayat kendaraan Anda' : 'Belum ada riwayat servis' }}</h2>
        </div>
        @if($customerBookings->isNotEmpty())
            <span class="customer-record-count">{{ $customerBookings->count() }} booking</span>
        @endif
    </div>

    <table>
        <thead>
            <tr><th>Tanggal</th><th>Booking</th><th>Layanan</th><th>Kendaraan</th><th>Status</th><th>Aksi</th></tr>
        </thead>
        <tbody>
            @forelse($customerBookings as $booking)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($booking->service_date)->translatedFormat('d M Y') }}</td>
                    <td>{{ $booking->booking_code }}</td>
                    <td>{{ $booking->service }}</td>
                    <td>{{ $booking->vehicle?->plate_number ?? 'Belum dicatat' }}</td>
                    <td><span class="status {{ in_array($booking->status, ['QC selesai', 'Sudah selesai', 'Kendaraan diantar', 'Selesai', 'Siap diambil customer', 'Sudah diambil customer'], true) ? 'done' : 'waiting' }}">{{ $booking->status }}</span></td>
                    <td>
                        <div class="customer-history-actions">
                            @if(! in_array($booking->status, ['Selesai', 'Siap diambil customer', 'Sudah diambil customer'], true))
                                <a href="{{ route('workspace.section', 'tracking') }}">Tracking</a>
                            @endif
                            @if($booking->invoice)
                                <a href="{{ route('workspace.section', 'invoice') }}">Invoice</a>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">Booking yang Anda buat akan tersimpan di sini.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
