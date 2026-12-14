@php
    $activeJobs = $assignments->filter(fn ($assignment) => ! in_array($assignment->booking->status, ['Selesai', 'Siap diambil customer', 'Sudah diambil customer'], true));
    $pickupJobs = $activeJobs->filter(fn ($assignment) => $assignment->booking->pickup_type === 'pickup');
    $currentJob = $activeJobs
        ->sortBy(fn ($assignment) => $assignment->pickup_scheduled_at ?? $assignment->service_scheduled_at ?? $assignment->created_at)
        ->first();
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'JADWAL KERJA HARI INI',
        'title' => 'Job dari Kasir, siap ditindaklanjuti.',
        'description' => 'Lihat tindakan job utama di sini; tidak perlu membuka halaman lain untuk mulai bekerja.',
        'link' => route('workspace.section', 'jobs'),
        'action' => 'Semua job',
    ],
    'metrics' => [
        ['Job aktif', $activeJobs->count(), 'Dari penugasan Kasir'],
        ['Antar jemput', $pickupJobs->count(), 'Jemput dan antar kendaraan'],
        ['Status saat ini', $currentJob?->booking?->status ?? 'Belum ada job', $currentJob?->booking?->booking_code ?? '—'],
        ['Job selesai', $assignments->filter(fn ($assignment) => in_array($assignment->booking->status, ['Selesai', 'Kendaraan diantar', 'Siap diambil customer', 'Sudah diambil customer'], true))->count(), 'Riwayat penugasan'],
    ],
])

@if($currentJob)
    @include('roles.mechanic.partials.next-action', ['assignment' => $currentJob])
@else
    <section class="ops-card ops-empty-state">
        <span class="kicker">JOB MEKANIK</span>
        <h2>Belum ada job aktif dari Kasir</h2>
        <p>Job baru akan muncul di sini saat Kasir menugaskan kendaraan kepada Anda.</p>
    </section>
@endif
