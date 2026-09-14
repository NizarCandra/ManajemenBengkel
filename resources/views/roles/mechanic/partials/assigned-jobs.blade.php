@php
    $phaseLabels = [
        'pickup' => ['Menunggu mekanik jemput', 'Mekanik menuju lokasi', 'Kendaraan dijemput', 'Sampai bengkel'],
        'service' => ['Menunggu servis', 'Sedang dikerjakan 50%', 'Menunggu approval sparepart', 'Sudah selesai', 'Menunggu mekanik antar'],
        'delivery' => ['Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'],
    ];
    $jobs = $assignments->filter(function ($assignment) use ($phase) {
        return match ($phase) {
            'pickup' => $assignment->booking->pickup_type === 'pickup' && ! in_array($assignment->booking->status, ['Sampai bengkel', 'Sedang dikerjakan 50%', 'Sudah selesai', 'Menunggu mekanik antar', 'Kendaraan diantar'], true),
            'service' => ! in_array($assignment->booking->status, ['Menunggu mekanik jemput', 'Mekanik menuju lokasi', 'Kendaraan dijemput', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'], true),
            'delivery' => in_array($assignment->booking->status, ['Menunggu mekanik antar', 'Mekanik menuju rumah'], true),
        };
    });
@endphp

<section class="ops-hero compact">
    <div>
        <span>JOB {{ strtoupper($phase) }}</span>
        <h2>{{ $jobs->count() }} tugas aktif.</h2>
        <p>Perubahan status disimpan dan langsung terlihat di tracking Customer.</p>
    </div>
</section>

@forelse($jobs as $assignment)
    <section class="ops-grid two">
        <article class="ops-card">
            <span class="kicker">{{ $assignment->booking->booking_code }}</span>
            <h2>{{ $assignment->booking->user->name }}</h2>
            <p>{{ $assignment->booking->service }} · {{ $assignment->booking->complaint }}</p>
            <p><b>Status sekarang:</b> {{ $assignment->booking->status }}</p>
        </article>

        <form method="post" action="{{ route('assignments.status', $assignment) }}" class="ops-card form-card">
            @csrf
            <h2>Perbarui {{ $phase }}</h2>
            <label>Status
                <select name="status" required>
                    @foreach($phaseLabels[$phase] as $status)
                        <option value="{{ $status }}" @selected($assignment->booking->status === $status)>{{ $status }}</option>
                    @endforeach
                </select>
            </label>
            <label>Progres
                <input type="number" name="progress_percent" min="0" max="100" value="{{ $phase === 'service' ? 50 : 0 }}">
            </label>
            <label>Catatan
                <textarea name="note" rows="2" placeholder="Kondisi kendaraan atau informasi serah-terima"></textarea>
            </label>
            <button class="ops-primary" type="submit">Simpan status</button>
        </form>
    </section>
@empty
    <section class="ops-card"><h2>Belum ada job {{ $phase }} aktif.</h2><p>Job akan muncul setelah Manager melakukan penugasan.</p></section>
@endforelse

