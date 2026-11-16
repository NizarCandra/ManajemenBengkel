@php
    $finishedStatuses = ['Kendaraan diantar', 'Siap diambil customer'];
    $activeAssignments = $assignments->filter(fn ($assignment) => ! in_array($assignment->booking->status, $finishedStatuses, true));
    $completedAssignments = $assignments->filter(fn ($assignment) => in_array($assignment->booking->status, $finishedStatuses, true));

    $nextStep = function ($assignment): array {
        $booking = $assignment->booking;

        return match ($booking->status) {
            'Menunggu mekanik jemput' => ['Jemput kendaraan', 'Buka job ini saat mulai berangkat ke lokasi Customer.', 'Mulai menuju lokasi', 'Mekanik menuju lokasi'],
            'Mekanik menuju lokasi' => ['Terima kendaraan', 'Pastikan unit diterima dari Customer sebelum melanjutkan ke bengkel.', 'Kendaraan sudah dijemput', 'Kendaraan dijemput'],
            'Kendaraan dijemput' => ['Bawa ke bengkel', 'Konfirmasi saat unit telah tiba di bengkel.', 'Unit sudah tiba di bengkel', 'Sampai bengkel'],
            'Menunggu servis' => ['Terima unit dan mulai pemeriksaan', 'Konfirmasi kendaraan sudah ada di bengkel. Setelah ini Anda dapat mulai servis.', 'Buka pekerjaan servis', 'Sampai bengkel'],
            'Sampai bengkel' => ['Mulai pengerjaan servis', 'Kerjakan sesuai keluhan dan layanan pada job card.', 'Mulai servis', 'Sedang dikerjakan'],
            'Sedang dikerjakan' => ['Lakukan QC akhir', 'Pastikan pekerjaan selesai dan kendaraan lolos pemeriksaan akhir.', 'QC selesai', 'QC selesai'],
            'QC selesai' => ['Selesaikan servis', 'Kasir akan menerbitkan invoice setelah Anda menandai pekerjaan selesai.', 'Tandai servis selesai', 'Sudah selesai'],
            'Sudah selesai' => $booking->pickup_type === 'pickup'
                ? ['Menunggu pembayaran', 'Kasir menerbitkan invoice. Pengantaran akan muncul otomatis hanya setelah invoice lunas.', null, null]
                : ['Menunggu Kasir', 'Kasir menerbitkan invoice dan mengatur pengambilan kendaraan oleh Customer.', null, null],
            'Menunggu mekanik antar' => ['Antar kendaraan', 'Invoice sudah lunas. Mulai pengantaran sesuai jadwal.', 'Mulai pengantaran', 'Mekanik menuju rumah'],
            'Mekanik menuju rumah' => ['Selesaikan serah-terima', 'Konfirmasi setelah kendaraan diterima Customer.', 'Kendaraan sudah diantar', 'Kendaraan diantar'],
            default => ['Menunggu pembaruan', 'Tidak ada tindakan Mekanik yang diperlukan saat ini.', null, null],
        };
    };
@endphp

<section class="ops-hero compact">
    <div>
        <span>JOB SAYA</span>
        <h2>Satu daftar, satu tindakan berikutnya.</h2>
        <p>Kerjakan tombol pada job Anda. Invoice, pembayaran, dan izin pengantaran ditangani Kasir secara otomatis.</p>
    </div>
</section>

<section class="mechanic-workflow" aria-label="Alur ringkas mekanik">
    <article><strong>1</strong><div><b>Terima atau jemput unit</b><small>Hanya bila job memerlukan penjemputan.</small></div></article>
    <article><strong>2</strong><div><b>Kerjakan dan QC</b><small>Perbarui saat mulai dan selesai.</small></div></article>
    <article><strong>3</strong><div><b>Kasir tagih dan terima bayar</b><small>Mekanik tidak mengurus pembayaran.</small></div></article>
    <article><strong>4</strong><div><b>Antar bila sudah lunas</b><small>Job antar terbuka otomatis setelah pelunasan.</small></div></article>
</section>

<section class="job-next-list" aria-label="Daftar tindakan job">
    <div class="job-next-heading">
        <span class="kicker">TINDAKAN BERIKUTNYA</span>
        <h2>{{ $activeAssignments->count() }} job aktif</h2>
    </div>

    @forelse($activeAssignments as $assignment)
        @php([$title, $description, $button, $nextStatus] = $nextStep($assignment))
        <article class="ops-card mechanic-next-job">
            <div>
                <span class="kicker">{{ $assignment->booking->booking_code }} · {{ $assignment->booking->pickup_type === 'pickup' ? 'ANTAR JEMPUT' : 'DATANG SENDIRI' }}</span>
                <h2>{{ $title }}</h2>
                <p><strong>{{ $assignment->booking->customer_display_name }}</strong> · {{ $assignment->booking->service }}</p>
                <small>{{ $description }}</small>
                @if($assignment->pickup_scheduled_at)<small>Jemput: {{ $assignment->pickup_scheduled_at->translatedFormat('d M, H:i') }}</small>@endif
                @if($assignment->service_scheduled_at)<small>Servis: {{ $assignment->service_scheduled_at->translatedFormat('d M, H:i') }}</small>@endif
                @if($assignment->delivery_scheduled_at)<small>Antar: {{ $assignment->delivery_scheduled_at->translatedFormat('d M, H:i') }}</small>@endif
            </div>
            <div class="mechanic-next-job-action">
                <span class="status waiting">{{ $assignment->booking->status }}</span>
                @if($nextStatus)
                    <form method="post" action="{{ route('assignments.status', $assignment) }}">
                        @csrf
                        <input type="hidden" name="status" value="{{ $nextStatus }}">
                        <button class="ops-primary" type="submit">{{ $button }}</button>
                    </form>
                @endif
            </div>
        </article>
    @empty
        <article class="ops-card ops-empty-state">
            <span class="kicker">JOB MEKANIK</span>
            <h2>Belum ada job aktif</h2>
        </article>
    @endforelse
</section>

@if($completedAssignments->isNotEmpty())
    <section class="ops-card table-card">
        <h2>Job tuntas</h2>
        <table>
            <thead><tr><th>Booking</th><th>Customer</th><th>Layanan</th><th>Penyelesaian</th></tr></thead>
            <tbody>
                @foreach($completedAssignments as $assignment)
                    <tr><td>{{ $assignment->booking->booking_code }}</td><td>{{ $assignment->booking->customer_display_name }}</td><td>{{ $assignment->booking->service }}</td><td><span class="status done">{{ $assignment->booking->status }}</span></td></tr>
                @endforeach
            </tbody>
        </table>
    </section>
@endif
