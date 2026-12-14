@php
    $installationCatalogs = $serviceCatalogs->whereNotNull('spare_part_id');
    $linkedPartIds = $installationCatalogs->pluck('spare_part_id')->map(fn ($id) => (int) $id);
    $partsWithoutInstallationLabor = $spareParts->whereNotIn('id', $linkedPartIds)->sortBy('name');
@endphp

<form class="ops-card form-card manager-page-card manager-catalog-form" method="post" action="{{ route('manager.service-catalogs.store') }}">
    @csrf
    <input type="hidden" name="catalog_type" value="installation">
    <input type="hidden" name="spare_part_quantity" value="0">
    <span class="kicker">JASA SPAREPART</span>
    <h2>Tambah jasa pemasangan</h2>
    <p>Pilih sparepart yang belum memiliki jasa pemasangan, lalu tetapkan tarifnya. Satu sparepart hanya dapat memiliki satu tarif pemasangan.</p>
    <label>Sparepart terkait
        <select name="spare_part_id" required @disabled($partsWithoutInstallationLabor->isEmpty())>
            <option value="">{{ $partsWithoutInstallationLabor->isEmpty() ? 'Semua sparepart sudah memiliki jasa' : 'Pilih sparepart' }}</option>
            @foreach($partsWithoutInstallationLabor as $part)
                <option value="{{ $part->id }}">{{ $part->name }}</option>
            @endforeach
        </select>
    </label>
    <label>Tarif pemasangan
        <input name="labor_price" type="number" min="0" inputmode="numeric" value="0" required>
        <small>Nama jasa dibuat otomatis berdasarkan sparepart yang dipilih.</small>
    </label>
    @if($partsWithoutInstallationLabor->isEmpty())
        <p class="manager-form-note">Semua sparepart sudah memiliki tarif pemasangan. Ubah tarif melalui daftar jasa di bawah.</p>
    @endif
    <button class="ops-primary" type="submit" @disabled($partsWithoutInstallationLabor->isEmpty())>Simpan jasa pemasangan</button>
</form>

<section class="ops-card service-management">
    <div class="manager-section-heading">
        <div><span class="kicker">JASA SPAREPART</span><h2>Daftar jasa pemasangan</h2></div>
        <small>Jasa ini dipilih Mekanik setelah sparepart disetujui Customer.</small>
    </div>
    <div class="service-list">
        @forelse($installationCatalogs as $catalog)
            <article class="service-item">
                <div class="service-item-details"><h3>{{ $catalog->name }}</h3><p>Sparepart: {{ $catalog->sparePart?->name }}</p></div>
                <div class="service-item-actions">
                    <form method="post" action="{{ route('manager.service-catalogs.price', $catalog) }}" class="service-price-form">
                        @csrf
                        <span class="service-price-prefix" aria-hidden="true">Rp</span>
                        <label class="sr-only" for="service-price-{{ $catalog->id }}">Tarif {{ $catalog->name }}</label>
                        <input id="service-price-{{ $catalog->id }}" name="labor_price" type="number" min="0" inputmode="numeric" value="{{ (int) $catalog->labor_price }}" required>
                        <button class="ops-secondary" type="submit">Simpan</button>
                    </form>
                    <form method="post" action="{{ route('manager.service-catalogs.delete', $catalog) }}" class="service-delete-form" onsubmit="return confirm('Hapus jasa ini? Jasa yang sudah dipakai pada pekerjaan tidak dapat dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button class="ops-danger" type="submit">Hapus</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="empty-state"><strong>Belum ada jasa pemasangan sparepart.</strong></div>
        @endforelse
    </div>
</section>
