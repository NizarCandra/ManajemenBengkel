@php
    $phaseLabel = match ($phase) {
        'pickup' => 'Antar jemput',
        'service' => 'Pekerjaan servis',
        'delivery' => 'Pengantaran',
    };
    $jobs = $assignments->filter(function ($assignment) use ($phase) {
        return match ($phase) {
            'pickup' => $assignment->booking->pickup_type === 'pickup' && in_array($assignment->booking->status, ['Menunggu mekanik jemput', 'Mekanik menuju lokasi', 'Kendaraan dijemput'], true),
            'service' => in_array($assignment->booking->status, ['Menunggu servis', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai'], true),
            'delivery' => $assignment->booking->pickup_type === 'pickup' && in_array($assignment->booking->status, ['Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'], true),
        };
    })->sortBy(fn ($assignment) => match ($phase) {
        'pickup' => $assignment->pickup_scheduled_at ?? $assignment->created_at,
        'service' => $assignment->service_scheduled_at ?? $assignment->created_at,
        'delivery' => $assignment->delivery_scheduled_at ?? $assignment->created_at,
    });
@endphp

<section class="ops-hero compact">
    <div>
        <span>JOB {{ strtoupper($phase) }}</span>
        <h2>{{ $jobs->count() }} {{ strtolower($phaseLabel) }} aktif.</h2>
        <p>Daftar job yang sesuai tahap kerja. Perbarui status langsung dari kartu tanpa mengisi ulang detail.</p>
    </div>
</section>

@forelse($jobs as $assignment)
    @include('roles.mechanic.partials.next-action', ['assignment' => $assignment])
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">JOB {{ strtoupper($phase) }}</span>
        <h2>Belum ada {{ strtolower($phaseLabel) }} aktif</h2>
        <a href="{{ route('workspace.section', 'jobs') }}">Lihat semua job</a>
    </section>
@endforelse

