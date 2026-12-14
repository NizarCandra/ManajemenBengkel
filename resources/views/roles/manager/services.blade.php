<form class="ops-card form-card manager-page-card manager-catalog-form" method="post" action="{{ route('manager.service-catalogs.store') }}">
    @csrf
    <input type="hidden" name="catalog_type" value="service">
    <span class="kicker">LAYANAN SERVIS</span>
    <h2>Tambah layanan servis</h2>
    <p>Layanan ini dapat dipilih Customer dan Kasir ketika membuat booking. Sparepart tidak termasuk di dalam layanan servis.</p>
    <label>Nama layanan
        <input name="name" required maxlength="255" placeholder="Contoh: Servis AC atau spooring roda">
    </label>
    <label>Tarif layanan
        <input name="labor_price" type="number" min="0" inputmode="numeric" value="0" required>
        <small>Harga jasa servis, tidak termasuk sparepart.</small>
    </label>
    <button class="ops-primary" type="submit">Tambah layanan</button>
</form>

<section class="ops-card service-management">
    <div class="manager-section-heading">
        <div><span class="kicker">LAYANAN SERVIS</span><h2>Daftar layanan</h2></div>
        <small>Ubah tarif atau hapus layanan yang belum dipakai booking.</small>
    </div>
    <div class="service-list">
        @forelse($serviceCatalogs->whereNull('spare_part_id') as $catalog)
            <article class="service-item">
                <div class="service-item-details"><h3>{{ $catalog->name }}</h3><p>Kode layanan: {{ $catalog->code }}</p></div>
                <div class="service-item-actions">
                    <form method="post" action="{{ route('manager.service-catalogs.price', $catalog) }}" class="service-price-form">
                        @csrf
                        <span class="service-price-prefix" aria-hidden="true">Rp</span>
                        <label class="sr-only" for="service-price-{{ $catalog->id }}">Tarif {{ $catalog->name }}</label>
                        <input id="service-price-{{ $catalog->id }}" name="labor_price" type="number" min="0" inputmode="numeric" value="{{ (int) $catalog->labor_price }}" required>
                        <button class="ops-secondary" type="submit">Simpan</button>
                    </form>
                    <form method="post" action="{{ route('manager.service-catalogs.delete', $catalog) }}" class="service-delete-form" onsubmit="return confirm('Hapus layanan ini? Layanan yang sudah dipakai pada booking tidak dapat dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button class="ops-danger" type="submit">Hapus</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="empty-state"><strong>Belum ada layanan servis.</strong></div>
        @endforelse
    </div>
</section>
