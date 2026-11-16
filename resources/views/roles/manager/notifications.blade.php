@php
    $lowStock = $spareParts->filter(fn ($part) => $part->stock <= $part->minimum_stock)->count();
    $latePickups = $assignments->filter(fn ($assignment) => $assignment->pickup_scheduled_at?->isPast() && $assignment->booking->status === 'Menunggu mekanik jemput')->count();
    $unassigned = $bookings->filter(fn ($booking) => ! $booking->assignment)->count();
@endphp

@include('roles.partials.cards', [
    'cards' => [
        ['kicker' => 'PENUGASAN', 'title' => $unassigned.' booking menunggu penugasan Kasir', 'description' => 'Kasir memilih mekanik setelah menyetujui booking.', 'link' => route('dashboard'), 'action' => 'Kembali ke ringkasan →'],
        ['kicker' => 'JEMPUT', 'title' => $latePickups.' jadwal jemput terlambat', 'description' => 'Terhitung dari jadwal jemput dan status kendaraan saat ini.', 'link' => route('dashboard'), 'action' => 'Lihat pekerjaan →'],
        ['kicker' => 'STOK', 'title' => $lowStock.' stok perlu perhatian', 'description' => 'Notifikasi stok akan memakai data sparepart setelah stok diisi.', 'action' => 'Catat tindak lanjut'],
    ],
])

@include('roles.partials.notifications')
