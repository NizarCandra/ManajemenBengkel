@if($hasRealBooking)
    @php
        $trackingSteps = $pickup
            ? ['Menunggu persetujuan kasir', 'Menunggu penugasan mekanik', 'Menunggu mekanik jemput', 'Mekanik menuju lokasi', 'Kendaraan dijemput', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai', 'Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar']
            : ['Menunggu persetujuan kasir', 'Menunggu penugasan mekanik', 'Menunggu servis', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai', 'Sudah selesai', 'Siap diambil customer'];
        $progresses = $latestBooking->progresses->groupBy('status')->map(fn ($items) => $items->last());
        $currentIndex = array_search($latestBooking->status, $trackingSteps, true);
        $currentIndex = $currentIndex === false ? 0 : $currentIndex;
    @endphp

    <section class="ops-hero compact">
        <div>
            <span>TRACKING BOOKING ASLI · {{ $latestBooking->booking_code }}</span>
            <h2>{{ $latestBooking->status }}</h2>
        </div>
    </section>

    <section class="ops-grid two">
        <article class="ops-card">
            <span class="kicker">PROGRES PESANAN</span>
            <h3>{{ $latestBooking->service }}</h3>
            <div class="timeline">
                @foreach($trackingSteps as $index => $step)
                    <div class="{{ $index <= $currentIndex ? 'done' : '' }}">
                        <i></i>
                        <strong>{{ $step }}</strong>
                        <small>{{ $progresses->get($step)?->created_at?->translatedFormat('d M, H:i') ?? ($step === 'Menunggu persetujuan kasir' ? 'Booking dibuat · '.\Carbon\Carbon::parse($latestBooking->created_at)->translatedFormat('d M, H:i') : 'Menunggu pembaruan') }}</small>
                    </div>
                @endforeach
            </div>
                @if($latestBooking->progresses->isNotEmpty())
                    <h3>Riwayat pembaruan</h3>
                    <ol class="progress-history">
                        @foreach($latestBooking->progresses->sortBy('created_at') as $progress)
                            <li>
                                <strong>{{ $progress->status }}</strong>
                                <small>{{ $progress->created_at->translatedFormat('d M Y, H:i') }} · {{ $progress->updater?->name ?? 'Tim bengkel' }}</small>
                                @if($progress->note)<p>{{ $progress->note }}</p>@endif
                            </li>
                        @endforeach
                    </ol>
                @endif
        </article>

        <article class="ops-card">
            <span class="kicker">DETAIL BOOKING</span>
            <h3>{{ \Carbon\Carbon::parse($latestBooking->service_date)->translatedFormat('l, d F Y') }}</h3>
            <dl class="detail-list">
                <div><dt>Jam servis</dt><dd>{{ \Carbon\Carbon::parse($latestBooking->service_time)->format('H:i') }}</dd></div>
                <div><dt>Kedatangan</dt><dd>{{ $pickup ? 'Minta antar jemput' : 'Datang sendiri' }}</dd></div>
                <div><dt>Mekanik</dt><dd>{{ $latestBooking->assignment?->mechanic?->name ?? 'Menunggu penugasan' }}</dd></div>
                @if($latestBooking->customer_phone)<div><dt>Kontak</dt><dd>{{ $latestBooking->customer_phone }}</dd></div>@endif
                @if($pickup)
                    <div><dt>Alamat jemput</dt><dd>{{ $latestBooking->pickup_address }}</dd></div>
                    <div><dt>Jam jemput</dt><dd>{{ \Carbon\Carbon::parse($latestBooking->pickup_time)->format('H:i') }}</dd></div>
                    <div><dt>Jadwal antar</dt><dd>{{ $latestBooking->assignment?->delivery_scheduled_at?->translatedFormat('d M Y, H:i') ?? 'Dijadwalkan setelah servis selesai' }}</dd></div>
                @endif
                <div><dt>Keluhan</dt><dd>{{ $latestBooking->complaint }}</dd></div>
            </dl>
            @if($latestBooking->complaint_photo_path)
                <img class="booking-photo" src="{{ asset('storage/'.$latestBooking->complaint_photo_path) }}" alt="Foto keluhan kendaraan">
            @endif
        </article>
    </section>
@else
    @include('roles.partials.cards', [
        'hero' => [
            'kicker' => 'TRACKING REAL-TIME',
            'title' => 'Kendaraan sedang dikerjakan.',
            'description' => 'Contoh progres akan berubah menjadi data booking Anda setelah Anda membuat booking.',
            'link' => route('workspace.section', 'booking'),
            'action' => '+ Buat booking',
        ],
        'metrics' => [
            ['Status', 'Dikerjakan 50%', 'Estimasi selesai 15:30'],
            ['Mekanik', 'Doni Saputra', '0812-xxx-889'],
            ['Lokasi', 'Bengkel Utama', 'Jl. Merdeka 88'],
            ['Serah terima', 'Tersimpan', 'Foto & KM awal'],
        ],
    ])
@endif
