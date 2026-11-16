@php
    $jobs = $assignments->filter(function ($assignment) use ($phase) {
        return match ($phase) {
            'pickup' => $assignment->booking->pickup_type === 'pickup' && in_array($assignment->booking->status, ['Menunggu mekanik jemput', 'Mekanik menuju lokasi', 'Kendaraan dijemput'], true),
            'service' => in_array($assignment->booking->status, ['Menunggu servis', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai'], true),
            'delivery' => in_array($assignment->booking->status, ['Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah'], true),
        };
    });
@endphp

<section class="ops-hero compact">
    <div>
        <span>JOB {{ strtoupper($phase) }}</span>
        <h2>{{ $jobs->count() }} tugas aktif.</h2>
    </div>
</section>

@forelse($jobs as $assignment)
    <section class="ops-grid two">
        <article class="ops-card">
            <span class="kicker">{{ $assignment->booking->booking_code }}</span>
            <h2>{{ $assignment->booking->customer_display_name }}</h2>
            <p>{{ $assignment->booking->service }} · {{ $assignment->booking->complaint }}</p>
            <p><b>Status sekarang:</b> {{ $assignment->booking->status }}</p>
            @if($assignment->pickup_scheduled_at)<p><b>Jadwal jemput:</b> {{ $assignment->pickup_scheduled_at->translatedFormat('d M Y, H:i') }}</p>@endif
            @if($assignment->service_scheduled_at)<p><b>Jadwal servis:</b> {{ $assignment->service_scheduled_at->translatedFormat('d M Y, H:i') }}</p>@endif
            @if($assignment->delivery_scheduled_at)<p><b>Jadwal antar:</b> {{ $assignment->delivery_scheduled_at->translatedFormat('d M Y, H:i') }}</p>@endif
        </article>

        @php($nextStatus = $assignment->booking->nextStatuses()[0] ?? null)
        <form method="post" action="{{ route('assignments.status', $assignment) }}" class="ops-card form-card">
            @csrf
            <h2>{{ $nextStatus ?? 'Pekerjaan selesai' }}</h2>
            <input type="hidden" name="status" value="{{ $nextStatus }}">
            @if($phase === 'service' && in_array('Menunggu mekanik antar', $assignment->booking->nextStatuses(), true))
                <label>Jadwal antar
                    <input type="datetime-local" name="delivery_scheduled_at" value="{{ now()->format('Y-m-d\\TH:i') }}">
                </label>
            @endif
            <button class="ops-primary" type="submit" @disabled(! $nextStatus)>Konfirmasi</button>
        </form>
    </section>
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">JOB {{ strtoupper($phase) }}</span>
        <h2>Belum ada job {{ $phase }} aktif</h2>
        <a href="{{ route('workspace.section', 'jobs') }}">Lihat semua job</a>
    </section>
@endforelse

