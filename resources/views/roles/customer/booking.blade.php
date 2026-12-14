
<section class="ops-hero compact">
    <div>
        <span>BOOKING SERVIS</span>
        <h2>Buat jadwal servis kendaraan.</h2>
        <p>Pilih jadwal terlebih dahulu. Detail layanan dan keluhan boleh dikosongkan untuk diperiksa Mekanik.</p>
    </div>
</section>

<form
    class="ops-card booking-form"
    method="POST"
    enctype="multipart/form-data"
    action="{{ route('booking.store') }}"
    data-booking-form
>
    @csrf

    <div class="form-message error hidden"
         data-booking-error
         aria-live="polite"></div>

    <section class="booking-step">
        <h3><span>01</span> Pilih jadwal</h3>
        <div class="form-row">
            <label>
                Tanggal servis
                <input
                    type="date"
                    name="date"
                    min="{{ now()->toDateString() }}"
                    value="{{ old('date') }}"
                    required
                    data-service-date
                >
            </label>

            <label>
                Jam servis
                <select
                    name="time"
                    required
                    data-service-slot
                    data-slot-url="{{ route('booking.slots') }}"
                    data-old-time="{{ old('time') }}"
                    disabled
                >
                    <option value="">Pilih tanggal terlebih dahulu</option>
                </select>
                <small class="sr-only" data-slot-help aria-live="polite"></small>
            </label>
        </div>

    </section>

    <section class="booking-step">
        <h3><span>02</span> Kebutuhan awal <small>(opsional)</small></h3>
        <p class="booking-step-help">Pilih layanan atau sparepart hanya jika sudah tahu. Anda boleh mengosongkan keduanya; Mekanik akan memeriksa kendaraan lalu mengirim pilihan dan harga untuk persetujuan Anda.</p>
        <label>
            Jenis layanan <small>(opsional)</small>
            <select name="service_catalog_id">
                <option value="">Belum tahu — periksa dulu oleh Mekanik</option>
                @foreach($serviceCatalogs->where('is_active', true)->whereNull('spare_part_id') as $catalog)
                    @php
                        $available = ! $catalog->spare_part_id ||
                            ($catalog->sparePart &&
                            $catalog->sparePart->stock >= $catalog->spare_part_quantity);
                    @endphp
                    <option
                        value="{{ $catalog->id }}"
                        @selected((string) old('service_catalog_id') === (string) $catalog->id)
                        @disabled(! $available)
                    >
                        {{ $catalog->name }} — jasa Rp {{ number_format($catalog->labor_price, 0, ',', '.') }}
                        @if($catalog->sparePart && $catalog->spare_part_quantity > 0)
                            + {{ $catalog->sparePart->name }} Rp {{ number_format($catalog->sparePart->selling_price * $catalog->spare_part_quantity, 0, ',', '.') }}
                            (total Rp {{ number_format($catalog->labor_price + ($catalog->sparePart->selling_price * $catalog->spare_part_quantity), 0, ',', '.') }})
                        @endif
                        {{ ! $available ? '(stok pendukung habis)' : '' }}
                    </option>
                @endforeach
            </select>
            <small>Memilih layanan tidak menghalangi Anda memilih sparepart, dan sebaliknya.</small>
        </label>

        <details class="booking-part-selector">
            <summary>Sparepart yang ingin diganti <small>(opsional)</small></summary>
            <p>Pilih bila Anda sudah tahu barang yang ingin diperiksa. Ini hanya permintaan awal, bukan tagihan.</p>
            <label class="booking-part-search">
                <span>Cari sparepart</span>
                <input type="search" placeholder="Contoh: oli, kampas rem" data-sparepart-search>
            </label>
            <div class="booking-part-options" data-sparepart-options>
                @forelse($spareParts->where('stock', '>', 0)->sortBy('name') as $part)
                    <label class="booking-part-choice" data-sparepart-name="{{ \Illuminate\Support\Str::lower($part->name) }}">
                        <input type="checkbox" name="spare_part_ids[]" value="{{ $part->id }}" @checked(in_array($part->id, array_map('intval', (array) old('spare_part_ids', [])), true))>
                        <span>{{ $part->name }}</span>
                        <small>Rp {{ number_format($part->selling_price, 0, ',', '.') }}</small>
                    </label>
                @empty
                    <small>Belum ada sparepart tersedia.</small>
                @endforelse
            </div>
            <small class="booking-part-empty hidden" data-sparepart-empty>Sparepart tidak ditemukan.</small>
        </details>
    </section>

    <section class="booking-step">
        <h3><span>03</span> Keterangan kendaraan <small>(opsional)</small></h3>
        <label>
            Keluhan atau permintaan khusus <small>(opsional)</small>
            <textarea name="complaint" rows="3" maxlength="1000" placeholder="Contoh: rem berbunyi saat diinjak. Boleh dikosongkan jika ingin pemeriksaan umum.">{{ old('complaint') }}</textarea>
        </label>
        <label>
            Foto keluhan <small>(opsional, maksimal 4 MB)</small>
            <input type="file" name="complaint_photo" accept="image/*">
        </label>
    </section>

    <fieldset class="booking-step booking-arrival-step">
        <legend><span>04</span> Cara kendaraan datang</legend>
        <div class="booking-arrival-options">
            <label class="radio {{ old('pickup', 'self') === 'self' ? 'selected' : '' }}">
                <input type="radio" name="pickup" value="self" @checked(old('pickup', 'self') === 'self') data-pickup-choice>
                Datang sendiri
            </label>
            <label class="radio {{ old('pickup') === 'pickup' ? 'selected' : '' }}">
                <input type="radio" name="pickup" value="pickup" @checked(old('pickup') === 'pickup') data-pickup-choice>
                Minta antar jemput
            </label>
        </div>

        <div class="pickup-fields hidden" data-pickup-fields>
            <div class="form-row">
                <label>
                    Alamat jemput
                    <textarea name="address" rows="2">{{ old('address') }}</textarea>
                </label>
                <label>
                    Jam jemput
                    <select name="pickup_time" data-pickup-time data-old-time="{{ old('pickup_time') }}" disabled>
                        <option value="">Pilih jam servis terlebih dahulu</option>
                        @if(old('pickup_time'))<option value="{{ old('pickup_time') }}" selected>{{ old('pickup_time') }} WIB</option>@endif
                    </select>
                    <small data-pickup-time-help aria-live="polite">Jadwal jemput minimal 2 jam sebelum servis.</small>
                </label>
            </div>
            <label>
                Catatan untuk mekanik <small>(opsional)</small>
                <textarea name="note" rows="2" maxlength="500">{{ old('note') }}</textarea>
            </label>
        </div>
    </fieldset>

    {{-- Katalog panjang dihapus dari halaman booking; pemilihan dilakukan di langkah 01. --}}
    {{--
        <div>
            <span class="kicker">KATALOG SPAREPART</span>
            <h3>Harga barang dan jasa pemasangannya</h3>
            <p>Harga pemasangan ditampilkan terpisah dari harga barang. Tarif awal dapat berubah setelah pemeriksaan kendaraan.</p>
        </div>
        @forelse($spareParts->sortBy('name') as $part)
            @php
                $installationService = $serviceCatalogs->first(fn ($catalog) => (int) $catalog->spare_part_id === $part->id && $catalog->is_active);
                $partAvailable = $part->stock > 0;
            @endphp
            <article class="customer-part-request">
                <div>
                    <strong>{{ $part->name }}</strong>
                    <small>Harga sparepart · Rp {{ number_format($part->selling_price, 0, ',', '.') }} / {{ $part->unit }}</small>
                    @if($installationService)
                        <small>Jasa pemasangan · {{ $installationService->name }} · Rp {{ number_format($installationService->labor_price, 0, ',', '.') }}</small>
                        @if($installationService->spare_part_quantity > 0)
                            <small>Total paket {{ $installationService->spare_part_quantity }} item + pemasangan · Rp {{ number_format(($part->selling_price * $installationService->spare_part_quantity) + $installationService->labor_price, 0, ',', '.') }}</small>
                        @endif
                    @else
                        <small>Tarif pemasangan belum diatur; konfirmasi ke Kasir sebelum pengerjaan.</small>
                    @endif
                </div>
                <span class="status {{ $partAvailable ? 'done' : 'waiting' }}">{{ $partAvailable ? 'Tersedia' : 'Stok habis' }}</span>
            </article>
        @empty
            <p class="inline-warning">Belum ada sparepart di katalog bengkel.</p>
        @endforelse
    --}}

    <div class="booking-submit">
        <p>Setelah Kasir menyetujui booking, Mekanik memeriksa kendaraan lalu mengirim usulan layanan atau sparepart beserta harga untuk Anda setujui. Tidak ada biaya tambahan tanpa persetujuan.</p>
        <button class="ops-primary" type="submit">Kirim booking</button>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // ELEMENT FORM
    const form = document.querySelector('[data-booking-form]');

    if (!form) return;

    const dateInput = form.querySelector('[data-service-date]');
    const timeSelect = form.querySelector('[data-service-slot]');
    const slotHelp = form.querySelector('[data-slot-help]');
    const errorBox = form.querySelector('[data-booking-error]');

    const pickupChoices = form.querySelectorAll('[data-pickup-choice]');
    const pickupFields = form.querySelector('[data-pickup-fields]');
    const sparePartSearch = form.querySelector('[data-sparepart-search]');
    const sparePartChoices = form.querySelectorAll('[data-sparepart-name]');
    const sparePartEmpty = form.querySelector('[data-sparepart-empty]');

    let currentRequest = null;
    let requestNumber = 0;

    // MENAMPILKAN PESAN ERROR
    function showError(message) {
        errorBox.textContent = message;
        errorBox.classList.remove('hidden');
    }

    function hideError() {
        errorBox.textContent = '';
        errorBox.classList.add('hidden');
    }

    // RESET PILIHAN JAM
    function resetTime(message) {
        timeSelect.innerHTML = '';

        const option = document.createElement('option');
        option.value = '';
        option.textContent = message;

        timeSelect.appendChild(option);
        timeSelect.disabled = true;
    }

    // MENGAMBIL JAM SERVIS DARI SERVER
    async function loadServiceSlots() {

        const selectedDate = dateInput.value;
        const oldTime = timeSelect.dataset.oldTime || '';

        hideError();

        if (!selectedDate) {
            resetTime('Pilih tanggal terlebih dahulu');
            return;
        }

        // Batalkan request sebelumnya jika tanggal berubah
        if (currentRequest) {
            currentRequest.abort();
        }

        currentRequest = new AbortController();

        const thisRequest = ++requestNumber;

        resetTime('Memuat jam tersedia...');
        slotHelp.textContent = 'Sedang memeriksa jadwal servis...';

        try {

            const url = new URL(
                timeSelect.dataset.slotUrl,
                window.location.origin
            );

            url.searchParams.set('date', selectedDate);

            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                signal: currentRequest.signal
            });

            if (!response.ok) {
                throw new Error('Gagal mengambil jadwal servis.');
            }

            const result = await response.json();

            if (thisRequest !== requestNumber) return;

            if (result.success === false) {
                throw new Error(
                    result.message || 'Jadwal tidak dapat dimuat.'
                );
            }

            // Mendukung format array langsung atau { slots: [...] }
            const slots = Array.isArray(result)
                ? result
                : (result.slots || result.available_slots || []);

            timeSelect.innerHTML = '';

            if (!Array.isArray(slots) || slots.length === 0) {
                resetTime('Tidak ada jam tersedia');
                slotHelp.textContent =
                    'Silakan pilih tanggal servis lainnya.';
                return;
            }

            const placeholder = document.createElement('option');

            placeholder.value = '';
            placeholder.textContent = 'Pilih jam servis';

            timeSelect.appendChild(placeholder);

            let availableCount = 0;
            let oldTimeFound = false;

            slots.forEach(function (slot) {

                const time = typeof slot === 'string'
                    ? slot
                    : (slot.time || slot.value || slot.start_time);

                if (!time) return;

                const normalizedTime = String(time).slice(0, 5);

                const available = typeof slot === 'string'
                    ? true
                    : slot.available !== false &&
                      slot.is_available !== false;

                const option = document.createElement('option');

                option.value = normalizedTime;
                option.textContent = typeof slot === 'string'
                    ? normalizedTime + ' WIB'
                    : (slot.label || normalizedTime + ' WIB');

                if (!available) {
                    option.disabled = true;
                    option.textContent += ' (Penuh)';
                } else {
                    availableCount++;

                    if (normalizedTime === oldTime) {
                        oldTimeFound = true;
                        option.selected = true;
                    }
                }

                timeSelect.appendChild(option);
            });

            if (availableCount === 0) {
                resetTime('Semua jadwal sudah penuh');

                slotHelp.textContent =
                    'Tidak ada slot kosong pada tanggal ini.';

                return;
            }

            // AKTIFKAN DROPDOWN JAM
            timeSelect.disabled = false;

            slotHelp.textContent = 'Jam booking tersedia setiap 2 jam, maksimal 2 booking pada setiap jam.';

            if (oldTimeFound) {
                timeSelect.value = oldTime;
            }

            timeSelect.dispatchEvent(new Event('change', { bubbles: true }));

            // Hanya gunakan old time satu kali
            timeSelect.dataset.oldTime = '';

        } catch (error) {

            if (error.name === 'AbortError') return;

            if (thisRequest !== requestNumber) return;

            resetTime('Gagal memuat jadwal');

            slotHelp.textContent =
                'Terjadi kesalahan saat mengambil jadwal.';

            showError(error.message || 'Terjadi kesalahan saat memuat jadwal.');

            console.error('Booking slots error:', error);
        }
    }

    // JALANKAN SAAT TANGGAL BERUBAH
    dateInput.addEventListener('change', function () {
        loadServiceSlots();
    });

    // JIKA FORM MEMILIKI TANGGAL LAMA
    if (dateInput.value) {
        loadServiceSlots();
    }

    // TOGGLE ANTAR JEMPUT
    function updatePickupFields() {

        const selected = form.querySelector(
            '[data-pickup-choice]:checked'
        );

        const isPickup = selected && selected.value === 'pickup';

        pickupFields.classList.toggle('hidden', !isPickup);
        pickupChoices.forEach(function (choice) {
            choice.closest('.radio').classList.toggle('selected', choice.checked);
        });
    }

    pickupChoices.forEach(function (choice) {
        choice.addEventListener('change', updatePickupFields);
    });

    if (sparePartSearch) {
        sparePartSearch.addEventListener('input', function () {
            const query = sparePartSearch.value.trim().toLocaleLowerCase('id-ID');
            let visible = 0;

            sparePartChoices.forEach(function (choice) {
                const matches = !query || choice.dataset.sparepartName.includes(query);
                choice.hidden = !matches;
                visible += matches ? 1 : 0;
            });

            if (sparePartEmpty) {
                sparePartEmpty.classList.toggle('hidden', visible !== 0);
            }
        });
    }

    updatePickupFields();

});
</script>
