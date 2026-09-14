<section class="ops-hero compact">
    <div>
        <span>BOOKING ONLINE</span>
        <h2>Jadwalkan servis tanpa antre.</h2>
        <p>Pilih datang sendiri atau minta mekanik antar jemput kendaraan.</p>
    </div>
</section>

<form class="ops-card booking-form" method="post" enctype="multipart/form-data" action="{{ route('booking.store') }}">
    @csrf
    <div class="form-row">
        <label>Tanggal servis
            <input type="date" name="date" min="{{ now()->toDateString() }}" required>
        </label>
        <label>Jam servis
            <input type="time" name="time" required>
        </label>
        <label>Jenis servis
            <select name="service" required>
                <option>Ganti oli + tune up</option>
                <option>Servis AC</option>
                <option>Ganti kampas rem</option>
                <option>Inspeksi kendaraan</option>
            </select>
        </label>
    </div>

    <label>Keluhan kendaraan
        <textarea name="complaint" rows="3" required minlength="5" placeholder="Tulis keluhan sendiri.">{{ old('complaint') }}</textarea>
    </label>
    <label>Foto keluhan <small>(opsional, maks. 4 MB)</small>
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
