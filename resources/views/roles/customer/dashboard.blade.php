@if($hasRealBooking)
    @include('roles.partials.cards', [
        'hero' => [
            'kicker' => 'BOOKING AKTIF · '.$latestBooking->booking_code,
            'title' => $latestBooking->service,
            'description' => 'Booking asli Anda sedang diproses.',
            'link' => route('workspace.section', 'tracking'),
            'action' => 'Pantau kendaraan',
        ],
        'metrics' => [
            ['Tanggal servis', \Carbon\Carbon::parse($latestBooking->service_date)->translatedFormat('d M'), 'Pukul '.$latestBooking->service_time],
            ['Kedatangan', $pickup ? 'Antar jemput' : 'Datang sendiri', $pickup ? 'Jemput '.$latestBooking->pickup_time : 'Ke bengkel'],
            ['Jenis servis', $latestBooking->service, 'Keluhan sudah dikirim'],
            ['Status', $latestBooking->status, 'Menunggu update bengkel'],
        ],
        'cards' => [
            ['kicker' => 'KELUHAN ANDA', 'title' => 'Catatan kendaraan', 'description' => $latestBooking->complaint, 'link' => route('workspace.section', 'tracking'), 'action' => 'Lihat tracking →'],
            ['kicker' => 'INVOICE', 'title' => 'Belum diterbitkan', 'description' => 'Invoice tersedia setelah pekerjaan dikonfirmasi.', 'link' => route('workspace.section', 'invoice'), 'action' => 'Buka e-invoice →'],
        ],
    ])
@else
    @include('roles.partials.cards', [
        'hero' => [
            'kicker' => 'HALO',
            'title' => 'Kendaraanmu dalam pantauan.',
            'description' => 'Booking, progres servis, dan tagihan tersedia dari satu dashboard.',
            'link' => route('workspace.section', 'booking'),
            'action' => '+ Booking servis',
        ],
        'metrics' => [
            ['Status kendaraan', 'Di bengkel', 'Dikerjakan 50%'],
            ['Estimasi selesai', '15:30', 'Hari ini'],
            ['Invoice aktif', 'Rp 280 rb', 'Belum dibayar'],
            ['Riwayat servis', '4 kali', 'B 2390 KSV'],
        ],
    ])
@endif
