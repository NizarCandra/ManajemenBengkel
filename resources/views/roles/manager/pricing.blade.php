<form class="ops-card form-card manager-page-card manager-pricing-form" method="post" action="{{ route('manager.pricing-rule.store') }}">
    @csrf
    <span class="kicker">PROMO & BIAYA</span>
    <h2>Pengaturan yang dipakai Kasir</h2>
    <p>Atur biaya antar-jemput dan satu promo yang diterapkan pada invoice baru.</p>
    <div class="manager-pricing-fields">
        <section class="manager-pricing-block">
            <span class="manager-field-title">Antar-jemput</span>
            <label>Biaya layanan
                <input name="pickup_delivery_fee" type="number" min="0" inputmode="numeric" value="{{ (int) $pricingRule->pickup_delivery_fee }}" required>
                <small>Biaya default untuk booking yang memakai layanan jemput.</small>
            </label>
        </section>
        <section class="manager-pricing-block manager-promo-control">
            <span class="manager-field-title">Promo invoice</span>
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
            <p class="manager-promo-note">Satu promo berlaku otomatis pada invoice baru, untuk total jasa, sparepart, dan antar-jemput. Invoice lama tidak berubah.</p>
            <p class="manager-promo-status" data-discount-summary aria-live="polite"></p>
        </section>
    </div>
    <button class="ops-primary" type="submit">Simpan pengaturan</button>
</form>

<script>
    const discountType = document.querySelector('[data-discount-type]');
    const discountValue = document.querySelector('[data-discount-value]');
    const discountUnit = document.querySelector('[data-discount-unit]');
    const discountHelp = document.querySelector('[data-discount-help]');
    const discountValueWrap = document.querySelector('[data-discount-value-wrap]');
    const discountSummary = document.querySelector('[data-discount-summary]');

    function updateDiscountFields() {
        const type = discountType.value;
        const disabled = type === 'none';
        discountValue.disabled = disabled;
        discountValue.required = !disabled;
        discountValueWrap.hidden = disabled;
        discountUnit.textContent = type === 'percent' ? '%' : 'Rp';

        if (type === 'percent') {
            discountValue.max = '100';
            discountHelp.textContent = 'Masukkan persentase 0 sampai 100.';
            discountSummary.textContent = `Diskon ${discountValue.value || 0}% akan diterapkan pada setiap invoice baru.`;
        } else if (type === 'fixed') {
            discountValue.removeAttribute('max');
            discountHelp.textContent = 'Potongan nominal dalam rupiah.';
            discountSummary.textContent = `Potongan Rp ${Number(discountValue.value || 0).toLocaleString('id-ID')} akan diterapkan pada setiap invoice baru.`;
        } else {
            discountValue.removeAttribute('max');
            discountHelp.textContent = 'Pilih jenis promo untuk mengisi nilainya.';
            discountSummary.textContent = 'Promo tidak aktif. Invoice baru dibuat tanpa potongan.';
        }
    }

    discountType.addEventListener('change', updateDiscountFields);
    discountValue.addEventListener('input', updateDiscountFields);
    updateDiscountFields();
</script>
