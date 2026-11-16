
<section class="ops-hero compact">
    <div>
        <span>BOOKING ONLINE</span>
        <h2>Jadwalkan servis tanpa antre.</h2>
    </div>
</section>

<form class="ops-card booking-form" method="post" enctype="multipart/form-data" action="{{ route('booking.store') }}" novalidate data-booking-form>
    @csrf
    <div class="form-message error hidden" data-booking-error aria-live="polite"></div>
    <div class="form-row">
        <label>Tanggal servis
            <input type="date" name="date" min="{{ now()->toDateString() }}" value="{{ old('date') }}" required>
        </label>
        <label>Jam servis
            <select name="time" required data-service-slot data-slot-url="{{ route('booking.slots') }}" disabled>
                <option value="">Pilih tanggal terlebih dahulu</option>
                @if(old('time'))<option value="{{ old('time') }}" selected>{{ old('time') }} WIB</option>@endif
            </select>
            <small data-slot-help>Slot 1 jam, maksimal 1 booking online. Booking minimal 2 jam sebelum jadwal.</small>
        </label>
    </div>

    <label>Jenis layanan <small>(opsional, untuk estimasi awal)</small>
        <select name="service_catalog_id">
            <option value="">Belum yakin — konsultasikan keluhan saya</option>
            @foreach($serviceCatalogs->where('is_active', true) as $catalog)
                @php($available = ! $catalog->spare_part_id || ($catalog->sparePart && $catalog->sparePart->stock >= $catalog->spare_part_quantity))
                <option value="{{ $catalog->id }}" @selected((string) old('service_catalog_id') === (string) $catalog->id) @disabled(! $available)>
                    {{ $catalog->name }} — jasa mulai Rp {{ number_format($catalog->labor_price, 0, ',', '.') }}{{ ! $available ? ' (stok pendukung habis)' : '' }}
                </option>
            @endforeach
        </select>
        <small>Biaya final dikonfirmasi Kasir setelah pemeriksaan kendaraan.</small>
    </label>

    <label>Keluhan kendaraan
        <textarea name="complaint" rows="3" minlength="5" placeholder="Tulis keluhan sendiri.">{{ old('complaint') }}</textarea>
    </label>
    <label>Foto keluhan
        <input type="file" name="complaint_photo" accept="image/*">
    </label>

    <fieldset>
        <legend>Opsi kedatangan</legend>
        <label class="radio"><input type="radio" name="pickup" value="self" checked data-pickup-choice> Datang sendiri</label>
        <label class="radio"><input type="radio" name="pickup" value="pickup" data-pickup-choice> Minta antar jemput</label>
    </fieldset>

    <div class="pickup-fields hidden" data-pickup-fields>
        <div class="form-row">
            <label>Alamat jemput<textarea name="address" rows="2"></textarea></label>
            <label>Jam jemput<input type="time" name="pickup_time"></label>
        </div>
        <label>Catatan untuk mekanik<textarea name="note" rows="2"></textarea></label>
    </div>

    <button class="ops-primary" type="submit">Buat booking</button>
</form>
