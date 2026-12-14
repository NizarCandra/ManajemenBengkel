@php
    $booking = $assignment->booking;
    $pendingPartRequests = $booking->partRequests->where('status', 'pending');
    $approvedPartRequests = $booking->partRequests->where('status', 'approved');
    $approvedPartIds = $approvedPartRequests->pluck('spare_part_id')->filter()->unique();
    $serviceCatalogChoices = $serviceCatalogs->where('is_active', true);
    if ($approvedPartIds->isNotEmpty()) {
        $serviceCatalogChoices = $serviceCatalogChoices->whereIn('spare_part_id', $approvedPartIds);
    } else {
        $serviceCatalogChoices = $serviceCatalogChoices->whereNull('spare_part_id')->where('spare_part_quantity', 0);
    }
    $pendingServiceWorkRequests = $booking->serviceWorkRequests->where('status', 'pending');
    $serviceWorkRequired = ! $booking->service_catalog_id && ! $booking->serviceWorkRequests->contains(fn ($workRequest) => in_array($workRequest->status, ['approved', 'recorded'], true));
    [$title, $description, $button, $nextStatus] = match ($booking->status) {
        'Menunggu mekanik jemput' => ['Jemput kendaraan', 'Mulai perjalanan ke alamat customer.', 'Mulai jemput', 'Mekanik menuju lokasi'],
        'Mekanik menuju lokasi' => ['Bawa kendaraan ke bengkel', 'Setelah unit tiba, lanjutkan langsung ke servis. Sistem mencatat proses jemput dan kedatangan sekaligus.', 'Unit tiba · mulai servis', 'Sedang dikerjakan'],
        'Kendaraan dijemput' => ['Kendaraan tiba di bengkel', 'Pastikan unit sudah di area servis sebelum memulai pekerjaan.', 'Mulai servis', 'Sedang dikerjakan'],
        'Menunggu servis', 'Sampai bengkel' => ['Mulai pengerjaan', 'Periksa keluhan customer, lalu mulai servis.', 'Mulai servis', 'Sedang dikerjakan'],
        'Sedang dikerjakan' => ['Selesaikan servis dan QC', 'Pastikan pemeriksaan akhir selesai sebelum mengirim status ke customer dan Kasir.', 'Selesai + QC', 'Sudah selesai'],
        'QC selesai' => ['Konfirmasi pekerjaan selesai', 'Kasir akan menyiapkan invoice setelah pekerjaan ditandai selesai.', 'Tandai selesai', 'Sudah selesai'],
        'Sudah selesai' => $booking->pickup_type === 'pickup'
            ? ['Menunggu pembayaran', 'Kasir akan menerbitkan invoice. Job antar terbuka setelah pembayaran lunas.', null, null]
            : ['Menunggu Kasir', 'Kasir akan menerbitkan invoice dan mengatur pengambilan kendaraan.', null, null],
        'Menunggu mekanik antar' => ['Antar kendaraan', 'Invoice lunas. Mulai perjalanan antar sesuai jadwal.', 'Mulai antar', 'Mekanik menuju rumah'],
        'Mekanik menuju rumah' => ['Serah-terima kendaraan', 'Konfirmasi setelah customer menerima kendaraannya.', 'Kendaraan sudah diterima', 'Kendaraan diantar'],
        'Kendaraan diantar' => ['Tutup job pengantaran', 'Kendaraan sudah diterima customer. Tandai job selesai untuk menutup pekerjaan.', 'Tandai selesai', 'Selesai'],
        default => ['Menunggu pembaruan', 'Tidak ada tindakan Mekanik yang diperlukan saat ini.', null, null],
    };
@endphp

<article class="ops-card mechanic-next-job">
    <div class="mechanic-next-job-content">
        <div class="mechanic-job-heading">
            <span class="kicker">{{ $booking->booking_code }} · {{ $booking->pickup_type === 'pickup' ? 'ANTAR JEMPUT' : 'DATANG SENDIRI' }}</span>
            <span class="status waiting">{{ $booking->status }}</span>
        </div>
        <h2>{{ $title }}</h2>
        <p><strong>{{ $booking->customer_display_name }}</strong> · {{ $booking->service }}</p>
        @if($booking->customer_phone)
            <p><a href="tel:{{ $booking->customer_phone }}">{{ $booking->customer_phone }}</a></p>
        @elseif($booking->customer_display_contact)
            <p>{{ $booking->customer_display_contact }}</p>
        @endif
        <p><strong>Keluhan:</strong> {{ $booking->complaint }}</p>
        @if($booking->pickup_type === 'pickup' && $booking->pickup_address)
            <p><strong>Alamat jemput:</strong> {{ $booking->pickup_address }}</p>
        @endif
        @if($assignment->pickup_scheduled_at)
            <p><strong>Jadwal jemput:</strong> {{ $assignment->pickup_scheduled_at->translatedFormat('d M Y, H:i') }}</p>
        @endif
        @if($assignment->service_scheduled_at)
            <p><strong>Jadwal servis:</strong> {{ $assignment->service_scheduled_at->translatedFormat('d M Y, H:i') }}</p>
        @endif
        @if($assignment->delivery_scheduled_at)
            <p><strong>Jadwal antar:</strong> {{ $assignment->delivery_scheduled_at->translatedFormat('d M Y, H:i') }}</p>
        @endif
        @if($booking->complaint_photo_path)
            <a class="mechanic-job-photo" href="{{ asset('storage/'.$booking->complaint_photo_path) }}" target="_blank" rel="noopener">
                <img src="{{ asset('storage/'.$booking->complaint_photo_path) }}" alt="Foto keluhan {{ $booking->booking_code }}">
                <span>Lihat foto keluhan</span>
            </a>
        @endif
        @php
            $requestedBookingParts = $spareParts->whereIn('id', $booking->requested_spare_part_ids ?? []);
        @endphp
        @if($requestedBookingParts->isNotEmpty())
            <section class="mechanic-part-requests">
                <span class="kicker">PERMINTAAN AWAL CUSTOMER</span>
                <p>Customer ingin memeriksa/ganti item berikut. Ini belum disetujui dan belum masuk tagihan.</p>
                @foreach($requestedBookingParts as $part)
                    <div class="mechanic-part-request">
                        <div>
                            <strong>{{ $part->name }}</strong>
                            <small>Harga saat ini Rp {{ number_format($part->selling_price, 0, ',', '.') }} / {{ $part->unit }}</small>
                        </div>
                        <span class="status waiting">Perlu pemeriksaan</span>
                    </div>
                @endforeach
            </section>
        @endif
        <p class="mechanic-next-instruction">{{ $description }}</p>
        @if($booking->partRequests->isNotEmpty())
            <section class="mechanic-part-requests">
                <span class="kicker">PERMINTAAN SPAREPART</span>
                @foreach($booking->partRequests->sortByDesc('created_at') as $partRequest)
                    <div class="mechanic-part-request">
                        <div>
                            <strong>{{ $partRequest->part_name }} × {{ $partRequest->quantity }}</strong>
                            <small>Rp {{ number_format((float) $partRequest->unit_price * $partRequest->quantity, 0, ',', '.') }}</small>
                        </div>
                        <span class="status {{ $partRequest->status === 'approved' ? 'done' : ($partRequest->status === 'rejected' ? 'rejected' : 'waiting') }}">
                            {{ match ($partRequest->status) { 'pending' => 'Menunggu Customer', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', default => $partRequest->status } }}
                        </span>
                    </div>
                @endforeach
            </section>
        @endif
        @if($booking->serviceWorkRequests->isNotEmpty())
            <section class="mechanic-part-requests">
                <span class="kicker">USULAN JASA SERVIS</span>
                @foreach($booking->serviceWorkRequests->sortByDesc('created_at') as $workRequest)
                    <div class="mechanic-part-request">
                        <div>
                            <strong>{{ $workRequest->service_name }}</strong>
                            <small>{{ $workRequest->diagnosis }}</small>
                            <small>Jasa Rp {{ number_format((float) $workRequest->labor_price, 0, ',', '.') }}</small>
                            @if($workRequest->quantity > 0)
                                <small>{{ $workRequest->part_name }} × {{ $workRequest->quantity }} · Rp {{ number_format((float) $workRequest->unit_price * $workRequest->quantity, 0, ',', '.') }}</small>
                            @elseif($workRequest->part_name)
                                <small>Jasa terkait {{ $workRequest->part_name }} · barang sudah disetujui terpisah</small>
                            @endif
                        </div>
                        <span class="status {{ in_array($workRequest->status, ['approved', 'recorded'], true) ? 'done' : ($workRequest->status === 'rejected' ? 'rejected' : 'waiting') }}">
                            {{ match ($workRequest->status) { 'pending' => 'Perlu ditinjau', 'approved' => 'Disetujui', 'recorded' => 'Dicatat', 'rejected' => 'Ditolak', default => $workRequest->status } }}
                        </span>
                    </div>
                @endforeach
            </section>
        @endif
        @if(in_array($booking->status, ['Sedang dikerjakan', 'Sudah selesai'], true) && ! $booking->invoice)
            @if($serviceWorkRequired && $pendingServiceWorkRequests->isEmpty())
                <section class="mechanic-part-request-form">
                    <span class="kicker">AJUKAN LAYANAN</span>
                    @if($booking->status === 'Sudah selesai')
                        <p>Pekerjaan sudah ditandai selesai, tetapi invoice belum terbit. Ajukan tarif jasa kepada Customer sebelum invoice dibuat.</p>
                    @else
                        <p>Pilih layanan dari katalog Manager berdasarkan hasil pemeriksaan. Customer akan menerima notifikasi dan harus menyetujui harga jasa terlebih dahulu.</p>
                    @endif
                    @if($serviceCatalogChoices->isNotEmpty())
                        <form method="post" action="{{ route('assignments.service-work-requests.store', $assignment) }}">
                            @csrf
                            <label>{{ $approvedPartIds->isNotEmpty() ? 'Jasa pengerjaan untuk sparepart yang disetujui' : 'Jasa servis yang diusulkan' }}
                                <select name="service_catalog_id" required>
                                    <option value="">Pilih jasa pengerjaan</option>
                                    @foreach($serviceCatalogChoices as $catalog)
                                        @php
                                            $requestedPartQuantity = $approvedPartRequests
                                                ->where('spare_part_id', $catalog->spare_part_id)
                                                ->sum('quantity');
                                            $packagePartQuantity = (int) $catalog->spare_part_quantity;
                                            $packagePartAvailable = $packagePartQuantity <= $requestedPartQuantity;
                                        @endphp
                                        <option value="{{ $catalog->id }}" @selected((string) old('service_catalog_id') === (string) $catalog->id) @disabled(! $packagePartAvailable)>
                                            {{ $catalog->name }} · Jasa Rp {{ number_format($catalog->labor_price, 0, ',', '.') }}
                                            @if($catalog->sparePart && $approvedPartIds->isNotEmpty())
                                                · terkait {{ $catalog->sparePart->name }} (barang sudah disetujui terpisah)
                                            @endif
                                            {{ ! $packagePartAvailable ? '(jumlah barang belum disetujui)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Hasil pemeriksaan / masalah
                                <textarea name="diagnosis" rows="2" minlength="5" maxlength="1000" required>{{ old('diagnosis') }}</textarea>
                            </label>
                            @error('service_catalog_id')<small class="form-error">{{ $message }}</small>@enderror
                            @error('diagnosis')<small class="form-error">{{ $message }}</small>@enderror
                            <button class="ops-secondary" type="submit">Kirim usulan layanan</button>
                        </form>
                    @else
                        @if($approvedPartIds->isNotEmpty())
                            <p class="inline-warning">Belum ada tarif jasa yang dihubungkan ke sparepart yang disetujui. Minta Manager menambahkan jasa dan mengaitkannya dengan barang tersebut.</p>
                        @else
                            <p class="inline-warning">Belum ada layanan yang diatur Manager. Minta Manager menambahkan daftar jasa dan harga.</p>
                        @endif
                    @endif
                </section>
            @elseif($pendingServiceWorkRequests->isNotEmpty())
                <p class="inline-warning">Menunggu Customer menyetujui jasa dan harga sebelum pekerjaan tambahan dilanjutkan.</p>
            @endif
            @if($booking->status === 'Sedang dikerjakan')
                <section class="mechanic-part-request-form">
                    <span class="kicker">BUTUH SPAREPART?</span>
                    <p>Pilih produk dari stok. Customer melihat harga dan menyetujui sebelum stok dicatat keluar.</p>
                    @if($spareParts->where('stock', '>', 0)->isNotEmpty())
                        <form method="post" action="{{ route('assignments.part-requests.store', $assignment) }}">
                            @csrf
                            <label>Sparepart
                                <select name="spare_part_id" required>
                                    <option value="">Pilih sparepart</option>
                                    @foreach($spareParts->where('stock', '>', 0) as $part)
                                        <option value="{{ $part->id }}" @selected((string) old('spare_part_id') === (string) $part->id)>
                                            {{ $part->name }} · stok {{ $part->stock }} {{ $part->unit }} · Rp {{ number_format($part->selling_price, 0, ',', '.') }}/{{ $part->unit }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Jumlah
                                <input type="number" name="quantity" min="1" max="100" value="{{ old('quantity', 1) }}" required>
                            </label>
                            <button class="ops-secondary" type="submit">Minta persetujuan Customer</button>
                        </form>
                    @else
                        <p class="inline-warning">Tidak ada sparepart yang memiliki stok. Hubungi Kasir atau Manager.</p>
                    @endif
                </section>
            @endif
        @endif
    </div>
    @if($nextStatus)
        <form class="mechanic-next-job-action" method="post" action="{{ route('assignments.status', $assignment) }}">
            @csrf
            <input type="hidden" name="status" value="{{ $nextStatus }}">
            @if($nextStatus === 'Sudah selesai' && $pendingPartRequests->isNotEmpty())
                <p class="inline-warning">Tunggu keputusan Customer untuk {{ $pendingPartRequests->count() }} permintaan sparepart sebelum menyelesaikan servis.</p>
            @endif
            @if($nextStatus === 'Sudah selesai' && $pendingServiceWorkRequests->isNotEmpty())
                <p class="inline-warning">Tunggu persetujuan Customer atas usulan jasa servis sebelum menyelesaikan pekerjaan.</p>
            @elseif($nextStatus === 'Sudah selesai' && $serviceWorkRequired)
                <p class="inline-warning">Catat tarif jasa pengerjaan dari katalog Manager sebelum menyelesaikan servis.</p>
            @endif
            <button class="ops-primary" type="submit" @disabled($nextStatus === 'Sudah selesai' && ($pendingPartRequests->isNotEmpty() || $pendingServiceWorkRequests->isNotEmpty() || $serviceWorkRequired))>{{ $button }}</button>
        </form>
    @endif
</article>
