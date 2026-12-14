@php
    $finishedStatuses = ['Selesai', 'Siap diambil customer', 'Sudah diambil customer'];
    $phaseLabels = [
        'all' => 'Semua job',
        'pickup' => 'Antar jemput',
        'service' => 'Servis',
        'delivery' => 'Pengantaran',
    ];
    $requestedPhase = request()->query('phase', 'all');
    $selectedPhase = is_string($requestedPhase) && array_key_exists($requestedPhase, $phaseLabels)
        ? $requestedPhase
        : 'all';
    $matchesPhase = fn ($assignment, $phase) => match ($phase) {
        'pickup' => $assignment->booking->pickup_type === 'pickup'
            && in_array($assignment->booking->status, ['Menunggu mekanik jemput', 'Mekanik menuju lokasi', 'Kendaraan dijemput'], true),
        'service' => in_array($assignment->booking->status, ['Menunggu servis', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai'], true),
        'delivery' => $assignment->booking->pickup_type === 'pickup'
            && in_array($assignment->booking->status, ['Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'], true),
        default => true,
    };
    $activeAssignments = $assignments
        ->filter(fn ($assignment) => ! in_array($assignment->booking->status, $finishedStatuses, true))
        ->sortBy(fn ($assignment) => $assignment->pickup_scheduled_at ?? $assignment->service_scheduled_at ?? $assignment->created_at);
    $phaseCounts = collect($phaseLabels)->map(fn ($label, $phase) => $activeAssignments->filter(fn ($assignment) => $matchesPhase($assignment, $phase))->count());
    $visibleAssignments = $activeAssignments->filter(fn ($assignment) => $matchesPhase($assignment, $selectedPhase));
@endphp

<section class="ops-hero compact">
    <div>
        <span>JOB SAYA</span>
        <h2>Lihat detail dan lanjutkan job dari satu kartu.</h2>
        <p>Gunakan satu tombol untuk langkah berikutnya. Kasir menangani invoice dan pembayaran.</p>
    </div>
</section>

<nav class="mechanic-job-filters" aria-label="Filter job">
    @foreach($phaseLabels as $phase => $label)
        <a class="mechanic-job-filter {{ $selectedPhase === $phase ? 'active' : '' }}"
           href="{{ $phase === 'all' ? route('workspace.section', 'jobs') : route('workspace.section', ['section' => 'jobs', 'phase' => $phase]) }}"
           @if($selectedPhase === $phase) aria-current="page" @endif>
            {{ $label }} <span>{{ $phaseCounts[$phase] }}</span>
        </a>
    @endforeach
</nav>

<section class="job-next-list" aria-label="Daftar tindakan job">
    <div class="job-next-heading">
        <span class="kicker">TINDAKAN BERIKUTNYA</span>
        <h2>{{ $visibleAssignments->count() }} {{ strtolower($phaseLabels[$selectedPhase]) }}</h2>
    </div>

    @forelse($visibleAssignments as $assignment)
        @include('roles.mechanic.partials.next-action', ['assignment' => $assignment])
    @empty
        <article class="ops-card ops-empty-state">
            <span class="kicker">JOB MEKANIK</span>
            <h2>{{ $selectedPhase === 'all' ? 'Belum ada job aktif' : 'Belum ada job pada kategori ini' }}</h2>
            @if($selectedPhase !== 'all')
                <a href="{{ route('workspace.section', 'jobs') }}">Lihat semua job</a>
            @endif
        </article>
    @endforelse
</section>
