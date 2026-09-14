<section class="ops-hero compact">
    <div>
        <span>ANTRIAN HARI INI</span>
        <h2>Jemput, servis, dan antar sesuai urutan.</h2>
        <p>Job berasal dari penugasan Manager, bukan data tiruan.</p>
    </div>
</section>

<section class="ops-card table-card">
    <table>
        <thead><tr><th>Booking</th><th>Customer</th><th>Layanan</th><th>Status</th></tr></thead>
        <tbody>
            @forelse($assignments as $assignment)
                <tr><td>{{ $assignment->booking->booking_code }}</td><td>{{ $assignment->booking->user->name }}</td><td>{{ $assignment->booking->service }}</td><td>{{ $assignment->booking->status }}</td></tr>
            @empty
                <tr><td colspan="4">Belum ada job yang ditugaskan kepada Anda.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
