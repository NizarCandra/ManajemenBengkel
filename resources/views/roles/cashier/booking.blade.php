@php($onlineBookings = $bookings->where('booking_source', 'online')->whereIn('status', ['Menunggu persetujuan kasir', 'Menunggu konfirmasi bengkel']))
@php($awaitingDispatch = $bookings->where('status', 'Menunggu penugasan mekanik'))
@php($hasMechanics = $mechanics->isNotEmpty())

<section class="ops-hero compact">
    <div>
        <span>ANTRIAN BOOKING CUSTOMER</span>
        <h2>{{ $onlineBookings->count() }} booking online menunggu keputusan.</h2>
    </div>
</section>

@forelse($onlineBookings as $booking)
    <section class="ops-grid two">
        <article class="ops-card">
            <span class="kicker">{{ $booking->booking_code }} · BOOKING ONLINE</span>
            <h2>{{ $booking->customer_display_name }}</h2>
            @if($booking->customer_display_contact)<p><strong>Kontak:</strong> {{ $booking->customer_display_contact }}</p>@endif
            <p><strong>Jadwal servis:</strong> {{ $booking->service_date }} pukul {{ substr($booking->service_time, 0, 5) }}</p>
            <p><strong>Keluhan:</strong> {{ $booking->complaint }}</p>
            <p><strong>Mode kedatangan:</strong> {{ $booking->pickup_type === 'pickup' ? 'Minta antar jemput' : 'Datang sendiri' }}</p>
            @if($booking->pickup_type === 'pickup')
                <p><strong>Alamat jemput:</strong> {{ $booking->pickup_address }}</p>
                <p><strong>Jam jemput:</strong> {{ $booking->pickup_time ? substr($booking->pickup_time, 0, 5) : 'Belum diisi' }}</p>
            @endif
            @if($booking->note)<p><strong>Catatan tambahan:</strong> {{ $booking->note }}</p>@endif
        </article>

        <div class="ops-card approval-action">
            <span class="kicker">TINDAKAN KASIR</span>
            <h2>Data booking sudah lengkap</h2>
            <form method="post" action="{{ route('cashier.bookings.approve', $booking) }}">
                @csrf
                <label>Mekanik yang ditugaskan
                    <select name="mechanic_id" required @disabled(! $hasMechanics)>
                        <option value="">Pilih mekanik</option>
                        @foreach($mechanics as $mechanic)
                            <option value="{{ $mechanic->id }}">{{ $mechanic->name }} · {{ $mechanic->email }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="ops-primary" type="submit" @disabled(! $hasMechanics)>Setujui &amp; tugaskan mekanik</button>
            </form>
            @if(! $hasMechanics)<p class="inline-warning">Belum ada akun mekanik aktif untuk menerima job ini.</p>@endif
        </div>
    </section>
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">ANTREAN KASIR</span>
        <h2>Tidak ada booking menunggu persetujuan</h2>
    </section>
@endforelse

<section class="ops-card table-card">
    <h2>Booking disetujui · siap ditugaskan Kasir</h2>
    <table>
        <thead><tr><th>Booking</th><th>Customer</th><th>Mode</th><th>Jadwal</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($awaitingDispatch as $booking)
                <tr>
                    <td>{{ $booking->booking_code }}</td>
                    <td>{{ $booking->customer_display_name }}</td>
                    <td>{{ $booking->pickup_type === 'pickup' ? 'Jemput' : 'Datang sendiri' }}</td>
                    <td>{{ $booking->service_date }} · {{ substr($booking->service_time, 0, 5) }}</td>
                    <td><a class="ops-secondary" href="{{ route('workspace.section', ['section' => 'assignment', 'booking' => $booking->id]) }}">Tugaskan mekanik</a></td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="5"><div class="empty-state"><strong>Belum ada booking yang disetujui</strong></div></td></tr>
            @endforelse
        </tbody>
    </table>
</section>

<section class="ops-card form-card">
    <span class="kicker">BOOKING OFFLINE / WALK-IN</span>
    <h2>Catat customer yang datang langsung</h2>
    <form method="post" action="{{ route('cashier.bookings.offline') }}">
        @csrf
        <div class="form-row">
            <label>Nama Customer<input name="customer_name" maxlength="100" required></label>
            <label>Nomor telepon<input name="customer_phone" type="tel" maxlength="30" required></label>
            <label>Email<input name="customer_email" type="email" maxlength="255"></label>
        </div>
        <div class="form-row">
            <label>Tanggal servis<input type="date" name="service_date" min="{{ now()->toDateString() }}" required></label>
            <label>Jam servis<input type="time" name="service_time" required></label>
            <label>Layanan
                <select name="service_catalog_id" required>
                    <option value="">Pilih layanan</option>
                    @foreach($serviceCatalogs->where('is_active', true) as $catalog)
                        @php($available = ! $catalog->spare_part_id || ($catalog->sparePart && $catalog->sparePart->stock >= $catalog->spare_part_quantity))
                        <option value="{{ $catalog->id }}" @disabled(! $available)>{{ $catalog->name }}{{ ! $available ? ' · Stok habis' : '' }}</option>
                    @endforeach
                </select>
            </label>
        </div>
        <label>Keluhan kendaraan<textarea name="complaint" rows="2" minlength="5" required></textarea></label>
        <label>Penanganan
            <select name="pickup_type" required>
                <option value="self">Datang sendiri / sudah di bengkel</option>
                <option value="pickup">Perlu dijemput</option>
            </select>
        </label>
        <div class="form-row">
            <label>Alamat jemput jika diperlukan<input name="pickup_address" maxlength="1000"></label>
            <label>Jam jemput jika diperlukan<input type="time" name="pickup_time"></label>
        </div>
        <button class="ops-primary" type="submit">Simpan booking offline untuk mekanik</button>
    </form>
</section>
