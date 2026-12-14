@php
    $onlineBookings = $bookings->where('booking_source', 'online')->whereIn('status', ['Menunggu persetujuan kasir', 'Menunggu konfirmasi bengkel']);
    $unassignedBookings = $bookings->filter(fn ($booking) => $booking->status === 'Menunggu penugasan mekanik' && ! $booking->assignment);
    $activeAssignments = $assignments->reject(fn ($assignment) => in_array($assignment->booking->status, ['Selesai', 'Siap diambil customer', 'Sudah diambil customer'], true));
    $doneStatuses = ['QC selesai', 'Sudah selesai', 'Kendaraan diantar', 'Selesai', 'Siap diambil customer', 'Sudah diambil customer'];
    $hasMechanics = $mechanics->isNotEmpty();
@endphp

<section class="ops-hero compact">
    <div>
        <span>BOOKING, PENUGASAN &amp; WALK-IN</span>
        <h2>Setujui booking dan teruskan job ke mekanik dari satu halaman.</h2>
    </div>
</section>

@forelse($onlineBookings as $booking)
    <section class="ops-grid two">
        <article class="ops-card">
            <span class="kicker">{{ $booking->booking_code }} · BOOKING ONLINE</span>
            <h2>{{ $booking->customer_display_name }}</h2>
            @if($booking->customer_display_contact)<p><strong>Kontak:</strong> {{ $booking->customer_display_contact }}</p>@endif
            <p><strong>Jadwal servis:</strong> {{ $booking->service_date }} pukul {{ substr($booking->service_time, 0, 5) }}</p>
            <p><strong>Keluhan:</strong> {{ $booking->complaint }}</p>
            <p><strong>Mode kedatangan:</strong> {{ $booking->pickup_type === 'pickup' ? 'Minta antar jemput' : 'Datang sendiri' }}</p>
            @if($booking->pickup_type === 'pickup')
                <p><strong>Alamat jemput:</strong> {{ $booking->pickup_address }}</p>
                <p><strong>Jam jemput:</strong> {{ $booking->pickup_time ? substr($booking->pickup_time, 0, 5) : 'Belum diisi' }}</p>
            @endif
            @if($booking->note)<p><strong>Catatan tambahan:</strong> {{ $booking->note }}</p>@endif
        </article>

        <div class="ops-card approval-action">
            <span class="kicker">TINDAKAN KASIR</span>
            <h2>Data booking sudah lengkap</h2>
            @if(!($isRolePreview ?? false))
                <form method="post" action="{{ route('cashier.bookings.approve', $booking) }}">
                    @csrf
                    <label>Mekanik yang ditugaskan
                        <select name="mechanic_id" @required($hasMechanics) @disabled(! $hasMechanics)>
                            <option value="">{{ $hasMechanics ? 'Pilih mekanik' : 'Belum ada mekanik — tugaskan nanti' }}</option>
                            @foreach($mechanics as $mechanic)
                                <option value="{{ $mechanic->id }}">{{ $mechanic->name }} · {{ $mechanic->email }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="ops-primary" type="submit">{{ $hasMechanics ? 'Setujui & tugaskan mekanik' : 'Setujui booking' }}</button>
                </form>
                @if(! $hasMechanics)<p class="inline-warning">Booking tetap bisa disetujui. Job masuk ke antrean sampai akun mekanik tersedia.</p>@endif
            @else
                <p>Manager sedang memantau booking. Perubahan hanya dapat dilakukan dari akun Kasir.</p>
            @endif
        </div>
    </section>
@empty
    <section class="ops-card ops-empty-state">
        <span class="kicker">ANTREAN KASIR</span>
        <h2>Tidak ada booking menunggu persetujuan</h2>
    </section>
@endforelse

<section class="ops-card table-card cashier-assignment-queue">
    <div class="cashier-section-heading">
        <div>
            <span class="kicker">SIAP DITUGASKAN</span>
            <h2>{{ $unassignedBookings->count() }} booking menunggu mekanik</h2>
        </div>
    </div>
    <table>
        <thead><tr><th>Booking</th><th>Customer</th><th>Jadwal</th><th>Tugaskan ke mekanik</th></tr></thead>
        <tbody>
            @forelse($unassignedBookings as $booking)
                <tr>
                    <td>{{ $booking->booking_code }} · {{ $booking->booking_source === 'offline' ? 'Offline' : 'Online' }}</td>
                    <td>{{ $booking->customer_display_name }}</td>
                    <td>
                        {{ $booking->pickup_type === 'pickup' ? 'Jemput' : 'Servis' }}
                        {{ $booking->service_date }} · {{ substr($booking->pickup_type === 'pickup' ? ($booking->pickup_time ?: $booking->service_time) : $booking->service_time, 0, 5) }}
                    </td>
                    <td>
                        @if(!($isRolePreview ?? false))
                            <form class="cashier-assignment-form" method="post" action="{{ route('assignments.store') }}">
                                @csrf
                                <input type="hidden" name="service_booking_id" value="{{ $booking->id }}">
                                <label class="sr-only" for="mechanic-assignment-{{ $booking->id }}">Mekanik untuk {{ $booking->booking_code }}</label>
                                <select id="mechanic-assignment-{{ $booking->id }}" name="mechanic_id" required @disabled(! $hasMechanics)>
                                    <option value="">Pilih mekanik</option>
                                    @foreach($mechanics as $mechanic)
                                        <option value="{{ $mechanic->id }}">{{ $mechanic->name }}</option>
                                    @endforeach
                                </select>
                                <button class="ops-primary" type="submit" @disabled(! $hasMechanics)>Tugaskan</button>
                            </form>
                        @else
                            <span>Manager hanya dapat memantau.</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">Tidak ada booking yang menunggu penugasan.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>

@if($activeAssignments->isNotEmpty())
    <details class="ops-card cashier-active-work">
        <summary>
            <span class="kicker">PEMANTAUAN JOB</span>
            <strong>{{ $activeAssignments->count() }} pekerjaan aktif di bengkel</strong>
        </summary>
        <table>
            <thead><tr><th>Booking</th><th>Mekanik</th><th>Status</th><th>Jadwal</th></tr></thead>
            <tbody>
                @foreach($activeAssignments as $assignment)
                    <tr>
                        <td>{{ $assignment->booking->booking_code }} · {{ $assignment->booking->customer_display_name }}</td>
                        <td>{{ $assignment->mechanic->name }}</td>
                        <td><span class="status {{ in_array($assignment->booking->status, $doneStatuses, true) ? 'done' : 'waiting' }}">{{ $assignment->booking->status }}</span></td>
                        <td>
                            @if($assignment->pickup_scheduled_at)Jemput {{ $assignment->pickup_scheduled_at->format('d M H:i') }}<br>@endif
                            Servis {{ optional($assignment->service_scheduled_at)->format('d M H:i') ?? '—' }}
                            @if($assignment->delivery_scheduled_at)<br>Antar {{ $assignment->delivery_scheduled_at->format('d M H:i') }}@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </details>
@endif

<section class="ops-grid two cashier-walk-in-options">
    <details class="ops-card cashier-offline-booking">
        <summary>
            <span class="kicker">BOOKING WHATSAPP / WALK-IN</span>
            <strong>Catat permintaan servis customer</strong>
        </summary>
        <div class="cashier-offline-content">
            <p>Untuk booking dari chat WhatsApp atau customer yang datang langsung. Konfirmasi slot dengan customer sebelum menyimpan.</p>
            <form method="post" action="{{ route('cashier.bookings.offline') }}" data-booking-slots>
                @csrf
                <div class="form-message error hidden" data-booking-error aria-live="polite"></div>
                <div class="form-row">
                    <label>Nama Customer<input name="customer_name" maxlength="100" required></label>
                    <label>Nomor telepon<input name="customer_phone" type="tel" maxlength="30" required></label>
                    <label>Email<input name="customer_email" type="email" maxlength="255"></label>
                </div>
                <div class="form-row">
                    <label>Tanggal servis<input type="date" name="service_date" data-service-date min="{{ now()->toDateString() }}" value="{{ old('service_date') }}" required></label>
                    <label>Jam servis
                        <select name="service_time" required data-service-slot data-slot-url="{{ route('booking.slots') }}" data-old-time="{{ old('service_time') }}" disabled>
                            <option value="">Pilih tanggal terlebih dahulu</option>
                        </select>
                        <small data-slot-help aria-live="polite">Slot mengikuti jadwal bengkel dan kapasitas yang tersedia.</small>
                    </label>
                    <label>Layanan
                        <select name="service_catalog_id" required>
                            <option value="">Pilih layanan</option>
                            @foreach($serviceCatalogs->where('is_active', true)->whereNull('spare_part_id') as $catalog)
                                @php($available = ! $catalog->spare_part_id || ($catalog->sparePart && $catalog->sparePart->stock >= $catalog->spare_part_quantity))
                                <option value="{{ $catalog->id }}" @disabled(! $available)>
                                    {{ $catalog->name }} · Jasa Rp {{ number_format($catalog->labor_price, 0, ',', '.') }}
                                    @if($catalog->sparePart && $catalog->spare_part_quantity > 0)
                                        + {{ $catalog->sparePart->name }} Rp {{ number_format($catalog->sparePart->selling_price * $catalog->spare_part_quantity, 0, ',', '.') }}
                                    @endif
                                    {{ ! $available ? ' · Stok habis' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>Tugaskan mekanik <small>(opsional)</small>
                        <select name="mechanic_id" @disabled(! $hasMechanics)>
                            <option value="">Pilih nanti dari antrean</option>
                            @foreach($mechanics as $mechanic)
                                <option value="{{ $mechanic->id }}" @selected((string) old('mechanic_id') === (string) $mechanic->id)>{{ $mechanic->name }}</option>
                            @endforeach
                        </select>
                        <small>Pilih sekarang agar job langsung masuk ke mekanik.</small>
                    </label>
                </div>
                <label>Keluhan kendaraan<textarea name="complaint" rows="2" minlength="5" required></textarea></label>
                <label>Penanganan
                    <select name="pickup_type" required data-pickup-mode>
                        <option value="self">Datang sendiri / sudah di bengkel</option>
                        <option value="pickup">Perlu dijemput</option>
                    </select>
                </label>
                <div class="form-row">
                    <label>Alamat jemput jika diperlukan<input name="pickup_address" maxlength="1000"></label>
                    <label>Jam jemput jika diperlukan
                        <select name="pickup_time" data-pickup-time data-old-time="" disabled>
                            <option value="">Pilih jam servis terlebih dahulu</option>
                        </select>
                        <small data-pickup-time-help aria-live="polite">Jadwal jemput minimal 2 jam sebelum servis.</small>
                    </label>
                </div>
                <button class="ops-primary" type="submit">Simpan booking</button>
            </form>
        </div>
    </details>

    <details class="ops-card cashier-offline-booking">
        <summary>
            <span class="kicker">WALK-IN SIAP BAYAR</span>
            <strong>Servis selesai di tempat · buat invoice</strong>
        </summary>
        <div class="cashier-offline-content">
            <p>Untuk servis sederhana yang sudah selesai dan langsung dibayar, tanpa antrean mekanik.</p>
            <form method="post" action="{{ route('cashier.invoices.offline') }}">
                @csrf
                <label>Nama customer<input name="customer_name" maxlength="100" required></label>
                <label>No. telepon <small>(opsional)</small><input name="customer_phone" type="tel" maxlength="30"></label>
                <label>Jasa servis
                    <select name="service_catalog_id" required @disabled($serviceCatalogs->where('is_active', true)->whereNull('spare_part_id')->isEmpty())>
                        <option value="">Pilih jasa</option>
                        @foreach($serviceCatalogs->where('is_active', true)->whereNull('spare_part_id') as $catalog)
                            <option value="{{ $catalog->id }}">
                                {{ $catalog->name }} · Jasa Rp {{ number_format($catalog->labor_price, 0, ',', '.') }}
                                @if($catalog->sparePart && $catalog->spare_part_quantity > 0)
                                    + {{ $catalog->sparePart->name }} Rp {{ number_format($catalog->sparePart->selling_price * $catalog->spare_part_quantity, 0, ',', '.') }}
                                    (total Rp {{ number_format($catalog->labor_price + ($catalog->sparePart->selling_price * $catalog->spare_part_quantity), 0, ',', '.') }})
                                @endif
                            </option>
                        @endforeach
                    </select>
                </label>
                <label>Catatan <small>(opsional)</small><input name="note" maxlength="500" placeholder="Contoh: ganti oli dan pemeriksaan rem"></label>
                <button class="ops-primary" type="submit" @disabled($serviceCatalogs->where('is_active', true)->whereNull('spare_part_id')->isEmpty())>Buat invoice walk-in</button>
                @if($serviceCatalogs->where('is_active', true)->whereNull('spare_part_id')->isEmpty())<p class="inline-warning">Tambahkan layanan servis di menu Manager terlebih dahulu.</p>@endif
            </form>
        </div>
    </details>
</section>
