<section class="ops-hero compact">
    <div>
        <span>LAYANAN & PROMO</span>
        <h2>Atur harga layanan dengan cepat.</h2>
        <p>Tarif jasa, biaya antar-jemput, dan diskon akan dipakai otomatis saat Kasir membuat invoice.</p>
    </div>
</section>

<section class="ops-grid two manager-pricing-top">
    <form class="ops-card form-card" method="post" action="{{ route('manager.service-catalogs.store') }}">
        @csrf
        <span class="kicker">LAYANAN BARU</span>
        <h2>Tambah jasa servis</h2>
        <p>Cukup isi nama layanan dan tarif jasa. Kode layanan dibuat otomatis.</p>
        <div class="form-row">
            <label>Nama layanan<input name="name" required maxlength="255" placeholder="Contoh: Ganti oli mesin"></label>
            <label>Tarif jasa<input name="labor_price" type="number" min="0" inputmode="numeric" value="0" required></label>
        </div>
        <button class="ops-primary" type="submit">Tambah layanan</button>
    </form>

    <form class="ops-card form-card" method="post" action="{{ route('manager.pricing-rule.store') }}">
        @csrf
        <span class="kicker">ATURAN BIAYA</span>
        <h2>Antar-jemput dan promo</h2>
        <p>Satu pengaturan untuk semua invoice baru.</p>
        <div class="form-row">
            <label>Biaya antar-jemput<input name="pickup_delivery_fee" type="number" min="0" inputmode="numeric" value="{{ (int) $pricingRule->pickup_delivery_fee }}" required></label>
            <label>Jenis diskon<select name="discount_type"><option value="none" @selected($pricingRule->discount_type === 'none')>Tidak ada diskon</option><option value="percent" @selected($pricingRule->discount_type === 'percent')>Persentase (%)</option><option value="fixed" @selected($pricingRule->discount_type === 'fixed')>Nominal (Rp)</option></select></label>
            <label>Nilai diskon<input name="discount_value" type="number" min="0" inputmode="numeric" value="{{ (int) $pricingRule->discount_value }}"></label>
        </div>
        <button class="ops-primary" type="submit">Simpan aturan biaya</button>
    </form>
</section>

<section class="ops-card service-management">
    <div class="manager-section-heading"><div><span class="kicker">DAFTAR LAYANAN</span><h2>Tarif jasa aktif</h2></div><small>Ubah nominal lalu tekan Simpan harga pada layanan yang dipilih.</small></div>
    <div class="service-list">
        @forelse($serviceCatalogs as $catalog)
            <article class="service-item">
                <div><h3>{{ $catalog->name }}</h3><p>Kode layanan: {{ $catalog->code }}</p></div>
                <form method="post" action="{{ route('manager.service-catalogs.price', $catalog) }}" class="service-price-form">
                    @csrf
                    <span>Rp</span><label class="sr-only" for="service-price-{{ $catalog->id }}">Tarif {{ $catalog->name }}</label><input id="service-price-{{ $catalog->id }}" name="labor_price" type="number" min="0" inputmode="numeric" value="{{ (int) $catalog->labor_price }}" required>
                    <button class="ops-secondary" type="submit">Simpan harga</button>
                </form>
            </article>
        @empty
            <div class="empty-state"><strong>Belum ada layanan</strong><small>Tambahkan layanan servis pertama melalui formulir di atas.</small></div>
        @endforelse
    </div>
</section>
