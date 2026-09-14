@php
    $activeJobs = $assignments->whereNotIn('booking.status', ['Kendaraan diantar']);
    $pickupJobs = $assignments->filter(fn ($assignment) => $assignment->booking->pickup_type === 'pickup');
    $currentJob = $assignments->first();
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'JADWAL KERJA HARI INI',
        'title' => 'Job mekanik yang ditugaskan Manager.',
        'description' => 'Setiap status yang diperbarui akan langsung mengubah tracking kendaraan Customer.',
        'link' => route('workspace.section', 'jobs'),
        'action' => 'Buka job list',
    ],
    'metrics' => [
        ['Job aktif', $activeJobs->count(), 'Dari penugasan Manager'],
        ['Antar jemput', $pickupJobs->count(), 'Jemput dan antar kendaraan'],
        ['Status saat ini', $currentJob?->booking?->status ?? 'Belum ada job', $currentJob?->booking?->booking_code ?? '—'],
        ['Job selesai', $assignments->where('booking.status', 'Kendaraan diantar')->count(), 'Riwayat penugasan'],
    ],
    'cards' => [
        ['kicker' => 'JEMPUT', 'title' => 'Tahap antar jemput', 'description' => 'Terima job, menuju lokasi, foto kondisi, dan serah terima.', 'link' => route('workspace.section', 'pickup'), 'action' => 'Buka job jemput →'],
        ['kicker' => 'SERVIS', 'title' => 'Tahap pengerjaan', 'description' => 'Perbarui progres, approval sparepart, dan status selesai.', 'link' => route('workspace.section', 'service'), 'action' => 'Buka job servis →'],
        ['kicker' => 'ANTAR', 'title' => 'Tahap pengantaran', 'description' => 'Antar kembali, KM akhir, serah terima, dan COD.', 'link' => route('workspace.section', 'delivery'), 'action' => 'Buka job antar →'],
    ],
])
