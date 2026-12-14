<!doctype html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Booking servis | KarterGo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ops-page">
    <main class="ops-content guest-booking-page">
        <a class="ops-preview-return" href="{{ route('landing') }}">Kembali ke beranda</a>
        <section class="ops-hero compact">
            <div>
                @if($customer)
                    <span>BOOKING ONLINE CUSTOMER</span>
                    <h1>Jadwalkan servis kendaraan.</h1>
                    <p>Pilih jadwal dan cara kedatangan. Kasir mengonfirmasi total akhir setelah pemeriksaan.</p>
                @else
                    <span>BOOKING SERVIS VIA WHATSAPP</span>
                    <h1>Chat Kasir untuk booking.</h1>
                    <p>Kasir akan memeriksa ketersediaan jadwal dan mencatat booking Anda di sistem bengkel.</p>
                @endif
            </div>
        </section>

        @if(session('success'))<div class="ops-alert success">{{ session('success') }}</div>@endif
        @if(session('status'))<div class="ops-alert success">{{ session('status') }}</div>@endif
        @if($errors->any())<div class="ops-alert error">{{ $errors->first() }}</div>@endif

        @if(! $customer)
            <section class="ops-card whatsapp-booking-card">
                <span class="kicker">ALUR BOOKING</span>
                <ol>
                    <li>Kirim nama, kendaraan/nomor polisi, keluhan, pilihan tanggal dan jam, serta kebutuhan jemput.</li>
                    <li>Kasir mengecek slot, lalu memasukkan booking ke sistem. Jadwal belum dipesan sebelum Kasir mengonfirmasi.</li>
                    <li>Simpan kode booking yang dikirim Kasir untuk mengecek status servis.</li>
                </ol>
                @if($whatsappBookingUrl)
                    <a class="ops-primary" href="{{ $whatsappBookingUrl }}" target="_blank" rel="noopener noreferrer">Chat Kasir via WhatsApp</a>
                @else
                    <p class="inline-warning">Nomor WhatsApp resmi bengkel belum disiapkan. Booking via WhatsApp belum aktif.</p>
                    <a class="ops-secondary" href="{{ route('register') }}">Daftar akun untuk booking lewat web</a>
                @endif
                <a class="ops-link-button" href="{{ route('booking.check') }}">Sudah punya kode booking? Cek status</a>
            </section>
        @else
        <form class="ops-card booking-form" method="post" enctype="multipart/form-data" action="{{ route('booking.store') }}" novalidate data-booking-form data-booking-slots>
            @csrf
            <div class="form-message error hidden" data-booking-error aria-live="polite"></div>
            <div class="form-row">
                <label>Nama Customer<input name="customer_name" maxlength="100" value="{{ old('customer_name') }}" required></label>
                <label>Nomor telepon<input type="tel" name="customer_phone" maxlength="30" value="{{ old('customer_phone') }}" required></label>
                <label>Email <small>(opsional)</small><input type="email" name="customer_email" maxlength="255" value="{{ old('customer_email') }}"></label>
            </div>
            <div class="form-row">
                <label>Tanggal servis<input type="date" name="date" data-service-date min="{{ now()->toDateString() }}" value="{{ old('date') }}" required></label>
                <label>Jam datang / servis
                    <select name="time" required data-service-slot data-slot-url="{{ route('booking.slots') }}" data-old-time="{{ old('time') }}" disabled>
                        <option value="">Pilih tanggal terlebih dahulu</option>
                        @if(old('time'))<option value="{{ old('time') }}" selected>{{ old('time') }} WIB</option>@endif
                    </select>
                    <small data-slot-help>Jam booking tersedia setiap 2 jam dengan maksimal 2 booking pada setiap jam. Istirahat Dzuhur dan Ashar tidak tersedia. Booking minimal 2 jam sebelum jadwal.</small>
                </label>
            </div>
            <label>Jenis layanan <small>(opsional, untuk estimasi awal)</small>
                <select name="service_catalog_id">
                    <option value="">Belum yakin — konsultasikan keluhan saya</option>
                    @foreach($serviceCatalogs->where('is_active', true)->whereNull('spare_part_id') as $catalog)
                        @php($available = ! $catalog->spare_part_id || ($catalog->sparePart && $catalog->sparePart->stock >= $catalog->spare_part_quantity))
                        <option value="{{ $catalog->id }}" @selected((string) old('service_catalog_id') === (string) $catalog->id) @disabled(! $available)>
                            {{ $catalog->name }} — jasa mulai Rp {{ number_format($catalog->labor_price, 0, ',', '.') }}{{ ! $available ? ' (stok pendukung habis)' : '' }}
                        </option>
                    @endforeach
                </select>
                <small>Biaya sparepart dan pekerjaan tambahan akan dikonfirmasi bengkel sebelum invoice diterbitkan.</small>
            </label>
            <label>Keluhan kendaraan <small>(opsional)</small><textarea name="complaint" rows="3" maxlength="1000" placeholder="Boleh dikosongkan bila ingin pemeriksaan umum oleh Mekanik">{{ old('complaint') }}</textarea></label>
            <label>Foto keluhan <small>(opsional, maks. 4 MB)</small><input type="file" name="complaint_photo" accept="image/*"></label>
            <fieldset>
                <legend>Mode kedatangan</legend>
                <label class="radio"><input type="radio" name="pickup" value="self" @checked(old('pickup', 'self') === 'self') data-pickup-choice> Datang sendiri</label>
                <label class="radio"><input type="radio" name="pickup" value="pickup" @checked(old('pickup') === 'pickup') data-pickup-choice> Minta dijemput dan diantar</label>
            </fieldset>
            <div class="pickup-fields {{ old('pickup') === 'pickup' ? '' : 'hidden' }}" data-pickup-fields>
                <div class="form-row">
                    <label>Alamat jemput<textarea name="address" rows="2" maxlength="1000">{{ old('address') }}</textarea></label>
                    <label>Jam jemput
                        <select name="pickup_time" data-pickup-time data-old-time="{{ old('pickup_time') }}" disabled>
                            <option value="">Pilih jam servis terlebih dahulu</option>
                            @if(old('pickup_time'))<option value="{{ old('pickup_time') }}" selected>{{ old('pickup_time') }} WIB</option>@endif
                        </select>
                        <small data-pickup-time-help aria-live="polite">Jadwal jemput minimal 2 jam sebelum servis.</small>
                    </label>
                </div>
            </div>
            <label>Catatan tambahan <small>(opsional)</small><textarea name="note" rows="2" maxlength="500">{{ old('note') }}</textarea></label>
            <button class="ops-primary" type="submit" data-booking-submit>Kirim booking ke Kasir</button>
            <a class="ops-link-button" href="{{ route('booking.check') }}">Sudah pernah booking? Cek status booking</a>
        </form>
        @endif
    </main>
</body>
</html>
