@php
    $notificationContext = [
        'manager' => ['label' => 'INVENTARIS', 'message' => 'Stok sparepart menipis akan tampil di sini agar dapat segera direstok.'],
        'cashier' => ['label' => 'LAYANAN CUSTOMER', 'message' => 'Booking customer baru dan pekerjaan yang selesai akan tampil di sini.'],
        'mechanic' => ['label' => 'JOB & PERSETUJUAN', 'message' => 'Penugasan job dan keputusan Customer atas sparepart akan tampil di sini.'],
        'customer' => ['label' => 'STATUS SERVIS', 'message' => 'Pembaruan pengerjaan, jasa yang dicatat Mekanik, dan permintaan persetujuan sparepart akan tampil di sini.'],
    ][$workspaceRole] ?? ['label' => 'PEMBARUAN AKUN', 'message' => 'Aktivitas bengkel akan tampil di sini.'];

    $notificationLabels = [
        'new_booking' => 'Booking baru',
        'service_completed' => 'Servis selesai',
        'job_assigned' => 'Penugasan baru',
        'booking_progress' => 'Progres servis',
        'low_stock' => 'Stok menipis',
        'booking_approved' => 'Booking disetujui',
        'invoice_issued' => 'Invoice tersedia',
        'payment_recorded' => 'Pembayaran',
        'payment_reversed' => 'Transaksi dibatalkan atau dikembalikan',
        'payment_adjustment_review' => 'Penyesuaian transaksi perlu diperiksa',
        'payment_verification' => 'Verifikasi pembayaran',
        'delivery_ready' => 'Pengantaran siap',
        'part_approval' => 'Persetujuan sparepart',
        'part_decision' => 'Keputusan sparepart',
        'service_approval' => 'Persetujuan jasa servis',
        'service_decision' => 'Keputusan jasa servis',
        'service_recorded' => 'Jasa pengerjaan dicatat',
        'demo_payment' => 'Simulasi pembayaran DEMO',
    ];
@endphp

<section class="ops-card" data-notification-center>
    <span class="kicker">{{ $notificationContext['label'] }}</span>
    <h2>{{ $notifications->whereNull('read_at')->count() }} belum dibaca</h2>
    <p class="notification-context">{{ $notificationContext['message'] }}</p>
    <div class="notification-list">
        @forelse($notifications as $notification)
            <article class="notification-item {{ $notification->read_at ? 'read' : 'unread' }}">
                <div>
                    <span class="notification-type">{{ $notificationLabels[$notification->type] ?? 'Pembaruan' }}</span>
                    <strong>{{ $notification->title }}</strong>
                    <p>{{ $notification->body }}</p>
                    <small>{{ $notification->created_at->translatedFormat('d M Y, H:i') }}</small>
                </div>
            </article>
        @empty
            <div class="empty-state"><strong>Belum ada pembaruan</strong></div>
        @endforelse
    </div>
</section>
