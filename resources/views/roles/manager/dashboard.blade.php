@php
    $monthInvoices = $invoices->filter(fn ($invoice) => $invoice->issued_at?->isCurrentMonth());
    $monthRevenue = $monthInvoices->sum('paid_total');
    $pickupBookings = $bookings->where('pickup_type', 'pickup');
    $pickupRevenue = $monthInvoices->sum('pickup_delivery_fee');
    $topMechanic = $assignments->groupBy('mechanic_id')->sortByDesc->count()->first();
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'CONTROL CENTER',
        'title' => 'Seluruh bengkel dalam satu pandangan.',
        'description' => 'Data booking, pekerjaan, invoice, dan pembayaran terhubung dalam satu alur.',
        'link' => route('workspace.section', 'assignment'),
        'action' => 'Atur penugasan',
    ],
    'metrics' => [
        ['Omzet bulan ini', 'Rp '.number_format($monthRevenue, 0, ',', '.'), $monthInvoices->count().' invoice bulan ini'],
        ['Jumlah servis', $bookings->count(), $bookings->where('status', 'Sudah selesai')->count().' selesai'],
        ['Order antar jemput', $pickupBookings->count().' trip', 'Rp '.number_format($pickupRevenue, 0, ',', '.').' pendapatan trip'],
        ['Mekanik produktif', $topMechanic?->first()?->mechanic?->name ?? 'Belum ada', $topMechanic?->count().' penugasan'],
    ],
    'cards' => [
        ['kicker' => 'PENUGASAN', 'title' => $bookings->whereNull('assignment')->count().' booking menunggu', 'description' => 'Assign mekanik agar job muncul di dashboard mekanik.', 'link' => route('workspace.section', 'assignment'), 'action' => 'Buka penugasan →'],
        ['kicker' => 'KEUANGAN', 'title' => $invoices->whereIn('status', ['unpaid', 'partial'])->count().' invoice belum lunas', 'description' => 'Kasir dapat mencatat Transfer, QRIS, Cash, DP, Cicilan, atau COD.', 'link' => route('workspace.section', 'notifications'), 'action' => 'Lihat notifikasi →'],
    ],
])
