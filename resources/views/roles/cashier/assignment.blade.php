@php
    $awaitingCashier = $bookings->whereIn('status', ['Menunggu persetujuan kasir', 'Menunggu konfirmasi bengkel']);
    $unassignedBookings = $bookings->filter(fn ($booking) => $booking->status === 'Menunggu penugasan mekanik' && ! $booking->assignment);
    $activeAssignments = $assignments->filter(fn ($assignment) => $assignment->booking->status !== 'Kendaraan diantar');
    $selectedBookingId = (int) request('booking');
    $canAssign = $unassignedBookings->isNotEmpty() && $mechanics->isNotEmpty();
@endphp

<section class="ops-hero compact">
    <div>
        <span>PENUGASAN JOB MEKANIK</span>
        <h2>Booking disetujui, pilih mekanik untuk meneruskan job.</h2>
    </div>
</section>

<section class="ops-grid two assignment-queues">
    <article class="ops-card">
        <span class="kicker">MENUNGGU PERSETUJUAN</span>
        <h2>{{ $awaitingCashier->count() }} booking menunggu keputusan</h2>
        @forelse($awaitingCashier->take(4) as $booking)
            <p><b>{{ $booking->booking_code }}</b> · {{ $booking->customer_display_name }} · {{ $booking->booking_source === 'offline' ? 'Offline' : 'Online' }}</p>
        @empty
            <div class="empty-state"><strong>Antrean persetujuan kosong</strong></div>
        @endforelse
        @if($awaitingCashier->isNotEmpty())<a href="{{ route('workspace.section', 'booking') }}">Buka persetujuan booking</a>@endif
    </article>

    <article class="ops-card">
        <span class="kicker">SIAP DITUGASKAN</span>
        <h2>{{ $unassignedBookings->count() }} booking menunggu mekanik</h2>
        @forelse($unassignedBookings->take(4) as $booking)
            <p>
                <b>{{ $booking->booking_code }}</b> · {{ $booking->customer_display_name }}<br>
                @if($booking->pickup_type === 'pickup')
                    Jemput {{ $booking->service_date }} pukul {{ substr($booking->pickup_time, 0, 5) }}
                @else
                    Servis {{ $booking->service_date }} pukul {{ substr($booking->service_time, 0, 5) }}
                @endif
            </p>
        @empty
            <div class="empty-state"><strong>Belum ada job baru untuk ditugaskan</strong></div>
        @endforelse
    </article>
</section>

@if(!($isRolePreview ?? false))
<form class="ops-card form-card assignment-form" method="post" action="{{ route('assignments.store') }}">
    @csrf
    <div class="assignment-form-heading">
        <span class="kicker">TUGASKAN JOB</span>
        <h2>Pilih booking dan mekanik</h2>
    </div>
    <label>Booking
        <select name="service_booking_id" required>
            <option value="">Pilih booking</option>
            @foreach($unassignedBookings as $booking)
                <option value="{{ $booking->id }}" @selected($selectedBookingId === $booking->id)>{{ $booking->booking_code }} · {{ $booking->customer_display_name }} · {{ $booking->booking_source === 'offline' ? 'Offline' : 'Online' }}</option>
            @endforeach
        </select>
    </label>
    <label>Mekanik
        <select name="mechanic_id" required>
            <option value="">Pilih mekanik</option>
            @foreach($mechanics as $mechanic)
                <option value="{{ $mechanic->id }}">{{ $mechanic->name }} · {{ $mechanic->email }}</option>
            @endforeach
        </select>
    </label>
    <div class="assignment-form-action">
        <button class="ops-primary" type="submit" @disabled(! $canAssign)>Kirim job ke mekanik</button>
    </div>
</form>
@else
<section class="ops-card"><p>Manager sedang memantau penugasan. Perubahan hanya dapat dilakukan dari akun Kasir.</p></section>
@endif

<section class="ops-card table-card">
    <h2>Pekerjaan aktif semua mekanik</h2>
    <table>
        <thead><tr><th>Booking</th><th>Mekanik</th><th>Status</th><th>Jadwal</th></tr></thead>
        <tbody>
            @forelse($activeAssignments as $assignment)
                <tr>
                    <td>{{ $assignment->booking->booking_code }} · {{ $assignment->booking->customer_display_name }}</td>
                    <td>{{ $assignment->mechanic->name }}</td>
                    <td><span class="status waiting">{{ $assignment->booking->status }}</span></td>
                    <td>
                        @if($assignment->pickup_scheduled_at)Jemput {{ $assignment->pickup_scheduled_at->format('d M H:i') }}<br>@endif
                        Servis {{ optional($assignment->service_scheduled_at)->format('d M H:i') ?? '—' }}
                        @if($assignment->delivery_scheduled_at)<br>Antar {{ $assignment->delivery_scheduled_at->format('d M H:i') }}@endif
                    </td>
                </tr>
            @empty
                <tr class="empty-row"><td colspan="4"><div class="empty-state"><strong>Belum ada pekerjaan aktif</strong></div></td></tr>
            @endforelse
        </tbody>
    </table>
</section>
