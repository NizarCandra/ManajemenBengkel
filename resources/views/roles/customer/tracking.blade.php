@php
    $completedStatuses = ['Selesai', 'Siap diambil customer', 'Sudah diambil customer'];
    $doneStatuses = ['QC selesai', 'Sudah selesai', 'Kendaraan diantar', ...$completedStatuses];
    $activeBookings = $customerBookings->reject(fn ($booking) => in_array($booking->status, $completedStatuses, true));
    $trackingBookings = $activeBookings->values();
    $latestCompletedBooking = $customerBookings->first(fn ($booking) => in_array($booking->status, $completedStatuses, true));
    if ($latestCompletedBooking) {
        $trackingBookings->push($latestCompletedBooking);
    }
@endphp

<section class="ops-hero compact">
    <div>
        <span>STATUS SERVIS</span>
        <h2>Pantau progres kendaraan Anda.</h2>
        <p>Perubahan status dari bengkel akan tercatat di setiap booking.</p>
    </div>
</section>

@forelse($trackingBookings as $booking)
    @php
        $pickup = $booking->pickup_type === 'pickup';
        $trackingSteps = $pickup
            ? ['Menunggu persetujuan kasir', 'Menunggu penugasan mekanik', 'Menunggu mekanik jemput', 'Mekanik menuju lokasi', 'Kendaraan dijemput', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai', 'Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar', 'Selesai']
            : ['Menunggu persetujuan kasir', 'Menunggu penugasan mekanik', 'Menunggu servis', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai', 'Sudah selesai', 'Siap diambil customer', 'Sudah diambil customer'];
        $progresses = $booking->progresses->groupBy('status')->map(fn ($items) => $items->last());
        $currentIndex = array_search($booking->status, $trackingSteps, true);
        $currentIndex = $currentIndex === false ? 0 : $currentIndex;
    @endphp

    <section class="customer-tracking-booking">
        <div class="customer-booking-card-heading">
            <div>
                <span class="kicker">{{ $booking->booking_code }}</span>
                <h2>{{ $booking->service }}</h2>
            </div>
            <span class="status {{ in_array($booking->status, $doneStatuses, true) ? 'done' : 'waiting' }}">{{ $booking->status }}</span>
        </div>

        @if($booking->status === 'Siap diambil customer')
            <article class="customer-pickup-ready">
                <span class="kicker">LANGKAH TERAKHIR</span>
                <h3>Kendaraan sudah bisa diambil</h3>
                <p>Datang ke Kasir bengkel dan tunjukkan kode booking <strong>{{ $booking->booking_code }}</strong>. Kasir akan mengonfirmasi serah-terima; tidak ada tombol pengambilan online agar kendaraan tidak diserahkan tanpa verifikasi.</p>
                @if($booking->invoice)<a class="ops-secondary" href="{{ route('workspace.section', 'invoice') }}">Lihat invoice lunas</a>@endif
            </article>
        @elseif($booking->status === 'Sudah diambil customer')
            <p class="customer-picked-state">Kendaraan sudah diserahkan dan serah-terima telah dikonfirmasi Kasir.</p>
        @endif

        <div class="ops-grid two customer-tracking-grid">
            <article class="ops-card">
                <span class="kicker">PROGRES SERVIS</span>
                <div class="timeline">
                    @foreach($trackingSteps as $index => $step)
                        <div class="{{ $index <= $currentIndex ? 'done' : '' }}">
                            <i></i>
                            <strong>{{ $step }}</strong>
                            <small>{{ $progresses->get($step)?->created_at?->translatedFormat('d M, H:i') ?? ($step === 'Menunggu persetujuan kasir' ? 'Booking dibuat · '.\Carbon\Carbon::parse($booking->created_at)->translatedFormat('d M, H:i') : 'Menunggu pembaruan') }}</small>
                        </div>
                    @endforeach
                </div>
                @if($booking->progresses->isNotEmpty())
                    <details class="customer-progress-details">
                        <summary>Riwayat pembaruan ({{ $booking->progresses->count() }})</summary>
                        <ol class="progress-history">
                            @foreach($booking->progresses->sortBy('created_at') as $progress)
                                <li>
                                    <strong>{{ $progress->status }}</strong>
                                    <small>{{ $progress->created_at->translatedFormat('d M Y, H:i') }} · {{ $progress->updater?->name ?? 'Tim bengkel' }}</small>
                                    @if($progress->note)<p>{{ $progress->note }}</p>@endif
                                </li>
                            @endforeach
                        </ol>
                    </details>
                @endif
            </article>

            <article class="ops-card">
                <span class="kicker">DETAIL BOOKING</span>
                <h3>{{ \Carbon\Carbon::parse($booking->service_date)->translatedFormat('l, d F Y') }}</h3>
                <dl class="detail-list">
                    <div><dt>Jam servis</dt><dd>{{ \Carbon\Carbon::parse($booking->service_time)->format('H:i') }}</dd></div>
                    <div><dt>Kedatangan</dt><dd>{{ $pickup ? 'Minta antar jemput' : 'Datang sendiri' }}</dd></div>
                    <div><dt>Mekanik</dt><dd>{{ $booking->assignment?->mechanic?->name ?? 'Menunggu penugasan' }}</dd></div>
                    @if($booking->customer_phone)<div><dt>Kontak</dt><dd>{{ $booking->customer_phone }}</dd></div>@endif
                    @if($pickup)
                        @if($booking->pickup_address)<div><dt>Alamat jemput</dt><dd>{{ $booking->pickup_address }}</dd></div>@endif
                        @if($booking->pickup_time)<div><dt>Jam jemput</dt><dd>{{ \Carbon\Carbon::parse($booking->pickup_time)->format('H:i') }}</dd></div>@endif
                        <div><dt>Jadwal antar</dt><dd>{{ $booking->assignment?->delivery_scheduled_at?->translatedFormat('d M Y, H:i') ?? 'Dijadwalkan setelah servis selesai' }}</dd></div>
                    @endif
                    <div><dt>Keluhan</dt><dd>{{ $booking->complaint }}</dd></div>
                </dl>
                @php
                    $requestedBookingParts = $spareParts->whereIn('id', $booking->requested_spare_part_ids ?? []);
                @endphp
                @if($requestedBookingParts->isNotEmpty())
                    <div class="customer-booking-requested-parts">
                        <strong>Permintaan sparepart awal</strong>
                        <small>{{ $requestedBookingParts->pluck('name')->join(', ') }}</small>
                        <small>Belum ditagihkan. Mekanik akan memeriksa dan mengajukan persetujuan bila diperlukan.</small>
                    </div>
                @endif
                @if($booking->complaint_photo_path)
                    <img class="booking-photo" src="{{ asset('storage/'.$booking->complaint_photo_path) }}" alt="Foto keluhan {{ $booking->booking_code }}">
                @endif
                @if($booking->invoice)
                    <a class="ops-secondary" href="{{ route('workspace.section', 'invoice') }}">Lihat tagihan</a>
                @endif
            </article>
        </div>
        @if($booking->serviceWorkRequests->isNotEmpty())
            <article class="ops-card customer-part-requests">
                <span class="kicker">PERSETUJUAN LAYANAN</span>
                <h3>Usulan layanan dari Mekanik</h3>
                <p>Periksa hasil pemeriksaan dan harga jasa. Layanan baru masuk ke invoice setelah Anda menyetujuinya.</p>
                @foreach($booking->serviceWorkRequests->sortByDesc('created_at') as $workRequest)
                    @php($workRequestTotal = (float) $workRequest->labor_price + ((float) $workRequest->unit_price * $workRequest->quantity))
                    <div class="customer-part-request">
                        <div>
                            <strong>{{ $workRequest->service_name }}</strong>
                            <small>Hasil pemeriksaan: {{ $workRequest->diagnosis }}</small>
                            <small>Jasa · Rp {{ number_format((float) $workRequest->labor_price, 0, ',', '.') }}</small>
                            @if($workRequest->quantity > 0)
                                <small>{{ $workRequest->part_name }} × {{ $workRequest->quantity }} · Rp {{ number_format((float) $workRequest->unit_price * $workRequest->quantity, 0, ',', '.') }}</small>
                            @elseif($workRequest->part_name)
                                <small>Jasa terkait {{ $workRequest->part_name }} · barang sudah disetujui terpisah</small>
                            @endif
                            <small>Rincian jasa dan barang · Rp {{ number_format($workRequestTotal, 0, ',', '.') }}</small>
                        </div>
                        <span class="status {{ in_array($workRequest->status, ['approved', 'recorded'], true) ? 'done' : ($workRequest->status === 'rejected' ? 'rejected' : 'waiting') }}">
                            {{ match ($workRequest->status) { 'pending' => 'Perlu ditinjau', 'approved' => 'Disetujui', 'recorded' => 'Dicatat Mekanik', 'rejected' => 'Ditolak', default => $workRequest->status } }}
                        </span>
                        @if($workRequest->status === 'recorded')
                            <small>Tarif jasa sudah dicatat pada booking lama.</small>
                        @elseif($workRequest->status === 'pending')
                            <form method="post" action="{{ route('customer.service-work-requests.decision', $workRequest) }}">
                                @csrf
                                <button class="ops-primary" type="submit" name="decision" value="approve">Setujui layanan</button>
                                <button class="ops-secondary" type="submit" name="decision" value="reject">Tolak usulan</button>
                            </form>
                        @elseif($workRequest->status === 'approved')
                            <small>{{ $workRequest->invoice_id ? 'Jasa dan sparepart paket sudah tercatat di invoice.' : 'Jasa dan sparepart paket ini akan tercatat di invoice.' }}</small>
                        @else
                            <small>Mekanik dapat mengajukan pilihan layanan lain.</small>
                        @endif
                    </div>
                @endforeach
            </article>
        @endif
        @if($booking->partRequests->isNotEmpty())
            <article class="ops-card customer-part-requests">
                <span class="kicker">PERSETUJUAN SPAREPART</span>
                <h3>Permintaan dari Mekanik</h3>
                <p>Periksa nama, jumlah, dan harga. Stok baru dicatat keluar setelah Anda menyetujui.</p>
                @foreach($booking->partRequests->sortByDesc('created_at') as $partRequest)
                    <div class="customer-part-request">
                        <div>
                            <strong>{{ $partRequest->part_name }} × {{ $partRequest->quantity }} {{ $partRequest->sparePart->unit }}</strong>
                            <small>Rp {{ number_format((float) $partRequest->unit_price, 0, ',', '.') }} per {{ $partRequest->sparePart->unit }} · total Rp {{ number_format((float) $partRequest->unit_price * $partRequest->quantity, 0, ',', '.') }}</small>
                        </div>
                        <span class="status {{ $partRequest->status === 'approved' ? 'done' : ($partRequest->status === 'rejected' ? 'rejected' : 'waiting') }}">
                            {{ match ($partRequest->status) { 'pending' => 'Menunggu keputusan Anda', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', default => $partRequest->status } }}
                        </span>
                        @if($partRequest->status === 'pending')
                            <form method="post" action="{{ route('customer.part-requests.decision', $partRequest) }}">
                                @csrf
                                <button class="ops-primary" type="submit" name="decision" value="approve">Setujui sparepart</button>
                                <button class="ops-secondary" type="submit" name="decision" value="reject">Tolak</button>
                            </form>
                        @elseif($partRequest->status === 'approved')
                            <small>Biaya akan muncul di invoice setelah servis selesai.</small>
                        @else
                            <small>Mekanik dapat melanjutkan tanpa item ini atau mengajukan pengganti.</small>
                        @endif
                    </div>
                @endforeach
            </article>
        @endif
    </section>
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">TIDAK ADA SERVIS BERJALAN</span>
        <h2>Belum ada kendaraan yang sedang diproses.</h2>
        <p>Setelah booking dibuat, status kendaraan dan pembaruan dari bengkel akan tampil di sini.</p>
        <div class="customer-booking-actions">
            <a class="ops-primary" href="{{ route('workspace.section', 'booking') }}">Buat booking</a>
            <a class="ops-link-button" href="{{ route('workspace.section', 'history') }}">Lihat riwayat servis</a>
        </div>
    </section>
@endforelse
