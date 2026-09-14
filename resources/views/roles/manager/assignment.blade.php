@php
    $unassignedBookings = $bookings->filter(fn ($booking) => ! $booking->assignment);
@endphp

<section class="ops-hero compact">
    <div>
        <span>PENUGASAN TERINTEGRASI</span>
        <h2>Satu mekanik menangani Jemput → Servis → Antar.</h2>
        <p>Setelah disimpan, job langsung muncul pada akun mekanik dan tracking Customer.</p>
    </div>
</section>

<section class="ops-grid two">
    <article class="ops-card">
        <span class="kicker">ANTRIAN BELUM DITUGASKAN</span>
        <h2>{{ $unassignedBookings->count() }} booking menunggu</h2>
        @forelse($unassignedBookings->take(4) as $booking)
            <p><b>{{ $booking->booking_code }}</b> · {{ $booking->user->name }} · {{ $booking->service }}</p>
        @empty
            <p>Tidak ada booking yang menunggu penugasan.</p>
        @endforelse
    </article>

    <form class="ops-card form-card" method="post" action="{{ route('assignments.store') }}">
        @csrf
        <h2>Assign mekanik</h2>
        <label>Booking
            <select name="service_booking_id" required>
                <option value="">Pilih booking</option>
                @foreach($unassignedBookings as $booking)
                    <option value="{{ $booking->id }}">{{ $booking->booking_code }} · {{ $booking->user->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Mekanik
            <select name="mechanic_id" required>
                <option value="">Pilih mekanik</option>
                @foreach($mechanics as $mechanic)
                    <option value="{{ $mechanic->id }}">{{ $mechanic->name }}</option>
                @endforeach
            </select>
        </label>
        <label>Jadwal jemput<input type="datetime-local" name="pickup_scheduled_at"></label>
        <label>Jadwal servis<input type="datetime-local" name="service_scheduled_at"></label>
        <label>Jadwal antar<input type="datetime-local" name="delivery_scheduled_at"></label>
        <button class="ops-primary" type="submit" @disabled($unassignedBookings->isEmpty() || $mechanics->isEmpty())>Simpan penugasan</button>
    </form>
</section>

<section class="ops-card table-card">
    <h2>Penugasan aktif</h2>
    <table>
        <thead><tr><th>Booking</th><th>Mekanik</th><th>Status</th><th>Jadwal</th></tr></thead>
        <tbody>
            @forelse($assignments as $assignment)
                <tr>
                    <td>{{ $assignment->booking->booking_code }}</td>
                    <td>{{ $assignment->mechanic->name }}</td>
                    <td><span class="status waiting">{{ $assignment->booking->status }}</span></td>
                    <td>{{ optional($assignment->pickup_scheduled_at)->format('d M H:i') ?? 'Belum dijadwalkan' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Belum ada penugasan.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
