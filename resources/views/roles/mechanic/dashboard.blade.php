@php
    $activeJobs = $assignments->filter(fn ($assignment) => ! in_array($assignment->booking->status, ['Kendaraan diantar', 'Siap diambil customer'], true));
    $pickupJobs = $activeJobs->filter(fn ($assignment) => $assignment->booking->pickup_type === 'pickup');
    $currentJob = $activeJobs->first();
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'JADWAL KERJA HARI INI',
        'title' => 'Job dari Kasir, siap ditindaklanjuti.',
        'description' => 'Semua job ada dalam satu daftar. Ikuti satu tindakan berikutnya; Kasir menangani invoice dan pembayaran.',
        'link' => route('workspace.section', 'jobs'),
        'action' => 'Buka job saya',
    ],
    'metrics' => [
        ['Job aktif', $activeJobs->count(), 'Dari penugasan Kasir'],
        ['Antar jemput', $pickupJobs->count(), 'Jemput dan antar kendaraan'],
        ['Status saat ini', $currentJob?->booking?->status ?? 'Belum ada job', $currentJob?->booking?->booking_code ?? '—'],
        ['Job selesai', $assignments->filter(fn ($assignment) => in_array($assignment->booking->status, ['Kendaraan diantar', 'Siap diambil customer'], true))->count(), 'Riwayat penugasan'],
    ],
])
