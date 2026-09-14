<section class="ops-hero compact">
    <div>
        <span>RIWAYAT SERVIS</span>
        <h2>Semua perawatan kendaraan tersimpan.</h2>
        <p>Cari riwayat berdasarkan plat nomor dan lihat mekanik yang menangani antar jemput.</p>
    </div>
</section>

<section class="ops-card table-card">
    <div class="table-heading">
        <div>
            <span class="kicker">RIWAYAT TERBARU</span>
            <h2>{{ $customerBookings->isNotEmpty() ? 'Riwayat kendaraan Anda' : 'Belum ada riwayat servis' }}</h2>
        </div>
        <input type="search" placeholder="Cari plat nomor">
    </div>

    <table>
        <thead><tr><th>Tanggal</th><th>Layanan</th><th>Plat nomor</th><th>Mekanik</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($customerBookings as $booking)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($booking->service_date)->translatedFormat('d M Y') }}</td>
                    <td>{{ $booking->service }}</td>
                    <td>{{ $booking->vehicle?->plate_number ?? 'Belum diisi' }}</td>
                    <td>{{ $booking->assignment?->mechanic?->name ?? 'Menunggu penugasan' }}</td>
                    <td><span class="status {{ $booking->status === 'Kendaraan diantar' ? 'done' : 'waiting' }}">{{ $booking->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5">Belum ada booking. Buat booking servis pertama Anda.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
