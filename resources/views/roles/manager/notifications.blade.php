@php
    $lowStock = $spareParts->filter(fn ($part) => $part->stock <= $part->minimum_stock)->count();
    $latePickups = $assignments->filter(fn ($assignment) => $assignment->pickup_scheduled_at?->isPast() && $assignment->booking->status === 'Menunggu mekanik jemput')->count();
    $unassigned = $bookings->filter(fn ($booking) => ! $booking->assignment)->count();
@endphp

@include('roles.partials.cards', [
    'cards' => [
        ['kicker' => 'PENUGASAN', 'title' => $unassigned.' booking belum ditugaskan', 'description' => 'Pilih mekanik untuk meneruskan booking ke Job List mekanik.', 'link' => route('workspace.section', 'assignment'), 'action' => 'Atur penugasan →'],
        ['kicker' => 'JEMPUT', 'title' => $latePickups.' jadwal jemput terlambat', 'description' => 'Terhitung dari jadwal jemput dan status kendaraan saat ini.', 'link' => route('workspace.section', 'assignment'), 'action' => 'Periksa penugasan →'],
        ['kicker' => 'STOK', 'title' => $lowStock.' stok perlu perhatian', 'description' => 'Notifikasi stok akan memakai data sparepart setelah stok diisi.', 'action' => 'Catat tindak lanjut'],
    ],
])
