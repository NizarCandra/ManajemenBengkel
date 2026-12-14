<section class="ops-hero compact">
    <div>
        <span>LAYANAN & PROMO</span>
        <h2>Kelola tarif dan satu promo aktif.</h2>
        <p>Katalog layanan umum bengkel mobil, biaya antar-jemput, dan diskon otomatis untuk invoice baru. Tarif awal layanan adalah contoh.</p>
    </div>
</section>

<section class="ops-grid two manager-pricing-top">
    <form class="ops-card form-card manager-service-create" method="post" action="{{ route('manager.service-catalogs.store') }}">
        @csrf
        <span class="kicker">LAYANAN BARU</span>
        <h2>Tambah layanan</h2>
        <p>Masukkan nama dan tarif pemasangan. Hubungkan dengan sparepart agar tarifnya terlihat di booking Customer dan dapat dipilih Mekanik untuk barang yang sudah disetujui.</p>
        <p>Tarif awal layanan umum adalah contoh; sesuaikan dengan harga bengkel Anda.</p>
        <div class="form-row">
            <label>Nama layanan<input name="name" required maxlength="255" placeholder="Contoh: Ganti oli mesin"></label>
            <label>Tarif jasa<input name="labor_price" type="number" min="0" inputmode="numeric" value="0" required></label>
        </div>
        <div class="form-row">
            <label>Sparepart terkait
                <select name="spare_part_id">
                    <option value="">Tidak terkait ke sparepart tertentu</option>
                    @foreach($spareParts->sortBy('name') as $part)
                        <option value="{{ $part->id }}">{{ $part->name }}</option>
                    @endforeach
                </select>
            </label>
            <label>Jumlah sparepart dalam paket
                <input name="spare_part_quantity" type="number" min="0" inputmode="numeric" value="0">
                <small>Isi 1 jika Customer memilih paket barang + pemasangan. Isi 0 jika barang diminta dan disetujui terpisah.</small>
            </label>
        </div>
        <button class="ops-primary" type="submit">Tambah layanan</button>
    </form>

    <form class="ops-card form-card manager-pricing-form" method="post" action="{{ route('manager.pricing-rule.store') }}">
        @csrf
        <span class="kicker">PROMO & BIAYA</span>
        <h2>Pengaturan yang dipakai Kasir</h2>
        <div class="manager-pricing-fields">
            <label>Biaya antar-jemput
                <input name="pickup_delivery_fee" type="number" min="0" inputmode="numeric" value="{{ (int) $pricingRule->pickup_delivery_fee }}" required>
                <small>Biaya default untuk booking yang memakai layanan jemput.</small>
            </label>
            <div class="manager-promo-control">
                <label for="discount-type">Promo aktif
                    <select id="discount-type" name="discount_type" data-discount-type>
                        <option value="none" @selected($pricingRule->discount_type === 'none')>Tidak ada promo</option>
                        <option value="percent" @selected($pricingRule->discount_type === 'percent')>Diskon persentase</option>
                        <option value="fixed" @selected($pricingRule->discount_type === 'fixed')>Potongan nominal</option>
                    </select>
                </label>
                <label for="discount-value" class="manager-promo-value" data-discount-value-wrap>Nilai diskon
                    <span class="manager-discount-input">
                        <span data-discount-unit>{{ $pricingRule->discount_type === 'percent' ? '%' : 'Rp' }}</span>
                        <input id="discount-value" name="discount_value" type="number" min="0" inputmode="numeric" value="{{ (int) $pricingRule->discount_value }}" data-discount-value>
                    </span>
                    <small data-discount-help>Diskon diterapkan otomatis.</small>
                </label>
                <p class="manager-promo-note">Satu promo berlaku otomatis pada invoice baru yang memakai katalog layanan. Invoice lama tidak berubah.</p>
            </div>
        </div>
        <button class="ops-primary" type="submit">Simpan pengaturan</button>
    </form>
</section>

<section class="ops-card service-management">
    <div class="manager-section-heading"><div><span class="kicker">DAFTAR LAYANAN</span><h2>Tarif jasa</h2></div><small>Ubah tarif atau hapus layanan yang belum dipakai booking.</small></div>
    <div class="service-list">
        @forelse($serviceCatalogs as $catalog)
            <article class="service-item">
                <div>
                    <h3>{{ $catalog->name }}</h3>
                    <p>Kode layanan: {{ $catalog->code }}</p>
                    @if($catalog->sparePart)
                        <p>Jasa terkait: {{ $catalog->sparePart->name }}{{ $catalog->spare_part_quantity > 0 ? ' · paket '.$catalog->spare_part_quantity.' item + pemasangan' : ' · pemasangan saja, barang ditagih terpisah' }}</p>
                    @endif
                </div>
                <div class="service-item-actions">
                    <form method="post" action="{{ route('manager.service-catalogs.price', $catalog) }}" class="service-price-form">
                        @csrf
                        <span>Rp</span><label class="sr-only" for="service-price-{{ $catalog->id }}">Tarif {{ $catalog->name }}</label><input id="service-price-{{ $catalog->id }}" name="labor_price" type="number" min="0" inputmode="numeric" value="{{ (int) $catalog->labor_price }}" required>
                        <button class="ops-secondary" type="submit">Simpan harga</button>
                    </form>
                    <form method="post" action="{{ route('manager.service-catalogs.delete', $catalog) }}" class="service-delete-form" onsubmit="return confirm('Hapus layanan ini? Layanan yang sudah dipakai pada booking tidak dapat dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button class="ops-danger" type="submit">Hapus</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="empty-state"><strong>Belum ada layanan</strong><small>Tambahkan layanan servis pertama melalui formulir di atas.</small></div>
        @endforelse
    </div>
</section>

<script>
    const discountType = document.querySelector('[data-discount-type]');
    const discountValue = document.querySelector('[data-discount-value]');
    const discountUnit = document.querySelector('[data-discount-unit]');
    const discountHelp = document.querySelector('[data-discount-help]');
    const discountValueWrap = document.querySelector('[data-discount-value-wrap]');

    function updateDiscountFields() {
        const type = discountType.value;
        const disabled = type === 'none';
        discountValue.disabled = disabled;
        discountValue.required = !disabled;
        discountValueWrap.hidden = disabled;
        discountUnit.textContent = type === 'percent' ? '%' : 'Rp';

        if (type === 'percent') {
            discountValue.max = '100';
            discountHelp.textContent = 'Masukkan persentase 0–100.';
        } else if (type === 'fixed') {
            discountValue.removeAttribute('max');
            discountHelp.textContent = 'Potongan nominal dalam rupiah.';
        } else {
            discountValue.removeAttribute('max');
            discountHelp.textContent = 'Pilih jenis promo untuk mengisi nilainya.';
        }
    }

    discountType.addEventListener('change', updateDiscountFields);
    updateDiscountFields();
</script>
