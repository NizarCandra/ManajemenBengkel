@php
    $completedAssignments = $assignments
        ->filter(fn ($assignment) => in_array($assignment->booking->status, ['Selesai', 'Kendaraan diantar', 'Siap diambil customer', 'Sudah diambil customer'], true))
        ->sortByDesc(fn ($assignment) => $assignment->booking->updated_at ?? $assignment->updated_at);
@endphp

<section class="ops-hero compact">
    <div>
        <span>RIWAYAT JOB</span>
        <h2>{{ $completedAssignments->count() }} job tuntas.</h2>
        <p>Catatan pekerjaan yang sudah diserahkan, siap diambil, atau telah diambil customer.</p>
    </div>
</section>

<section class="ops-card table-card">
    <h2>Job selesai</h2>
    <table>
        <thead>
            <tr><th>Kode booking</th><th>Customer</th><th>Layanan</th><th>Tanggal servis</th><th>Status akhir</th></tr>
        </thead>
        <tbody>
            @forelse($completedAssignments as $assignment)
                <tr>
                    <td>{{ $assignment->booking->booking_code }}</td>
                    <td>{{ $assignment->booking->customer_display_name }}</td>
                    <td>{{ $assignment->booking->service }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($assignment->booking->service_date)->translatedFormat('d M Y') }}</td>
                    <td><span class="status done">{{ $assignment->booking->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="5">Belum ada job yang tuntas.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
