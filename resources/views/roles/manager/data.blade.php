@php
    $lowStockParts = $spareParts->filter(fn ($part) => $part->stock <= $part->minimum_stock);
@endphp

@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'INVENTARIS',
        'title' => 'Stok sparepart yang mudah dipantau.',
        'description' => 'Lihat item yang perlu dibeli, lalu tambah atau kurangi stok dari item yang sama.',
    ],
    'heroCompact' => true,
    'metrics' => [
        ['Total item', $spareParts->count(), 'Jenis sparepart'],
        ['Perlu restok', $lowStockParts->count(), $lowStockParts->isEmpty() ? 'Stok dalam batas aman' : 'Di bawah batas minimum'],
        ['Stok tersedia', $spareParts->sum('stock'), 'Total unit'],
        ['Mutasi terbaru', $inventoryMovements->count(), 'Riwayat perubahan'],
    ],
])

<section class="ops-grid two manager-stock-top">
    <form class="ops-card form-card" method="post" action="{{ route('manager.spare-parts.store') }}">
        @csrf
        <span class="kicker">TAMBAH ITEM</span>
        <h2>Sparepart baru</h2>
        <p>Masukkan nama, harga jual, dan stok awal. Sistem membuat kode item otomatis.</p>
        <div class="form-row">
            <label>Nama sparepart<input name="name" required maxlength="255" placeholder="Contoh: Oli mesin 10W-40"></label>
            <label>Harga jual<input name="selling_price" type="number" min="0" inputmode="numeric" value="0" required></label>
            <label>Stok awal<input name="stock" type="number" min="0" inputmode="numeric" value="0" required></label>
        </div>
        <button class="ops-primary" type="submit">Tambah sparepart</button>
    </form>

    <aside class="ops-card stock-attention">
        <span class="kicker">PERLU DITINDAKLANJUTI</span>
        <h2>{{ $lowStockParts->isEmpty() ? 'Semua stok aman' : $lowStockParts->count().' item perlu restok' }}</h2>
        @forelse($lowStockParts->take(4) as $part)
            <p><strong>{{ $part->name }}</strong><span>{{ $part->stock }} {{ $part->unit }} tersisa · min. {{ $part->minimum_stock }}</span></p>
        @empty
            <p>Belum ada sparepart yang berada di bawah batas minimum.</p>
        @endforelse
    </aside>
</section>

<section class="ops-card inventory-management">
    <div class="manager-section-heading">
        <div><span class="kicker">DAFTAR STOK</span><h2>Pilih item, lalu ubah harga atau stoknya</h2></div>
        <small>“Stok masuk” untuk belanja/restok; “stok keluar” untuk barang yang dipakai atau rusak.</small>
    </div>
    <div class="inventory-list">
        @forelse($spareParts as $part)
            <article class="inventory-item {{ $part->stock <= $part->minimum_stock ? 'is-low' : '' }}">
                <div class="inventory-item-info">
                    <span class="inventory-sku">{{ $part->sku }}</span>
                    <h3>{{ $part->name }}</h3>
                    <p><strong>{{ $part->stock }} {{ $part->unit }}</strong> tersedia · batas minimum {{ $part->minimum_stock }}</p>
                    @if($part->stock <= $part->minimum_stock)<span class="status waiting">Perlu restok</span>@endif
                </div>
                <div class="inventory-item-actions">
                    <form method="post" action="{{ route('manager.spare-parts.price', $part) }}" class="inventory-price-form">
                        @csrf
                        <label for="part-price-{{ $part->id }}">Harga jual<input id="part-price-{{ $part->id }}" name="selling_price" type="number" min="0" inputmode="numeric" value="{{ (int) $part->selling_price }}" required></label>
                        <button class="ops-secondary" type="submit">Simpan harga</button>
                    </form>
                    <form method="post" action="{{ route('manager.spare-parts.stock', $part) }}" class="inventory-stock-form">
                        @csrf
                        <select name="direction" aria-label="Jenis perubahan stok"><option value="in">+ Stok masuk</option><option value="out">− Stok keluar</option></select>
                        <input name="quantity" type="number" min="1" inputmode="numeric" value="1" aria-label="Jumlah" required>
                        <input name="note" maxlength="255" placeholder="Catatan (opsional)" aria-label="Catatan perubahan stok">
                        <button class="ops-primary" type="submit">Simpan stok</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="empty-state"><strong>Belum ada sparepart</strong><small>Tambahkan sparepart pertama melalui formulir di atas.</small></div>
        @endforelse
    </div>
</section>

<section class="ops-card table-card">
    <div class="manager-section-heading"><div><span class="kicker">RIWAYAT</span><h2>Mutasi stok terakhir</h2></div></div>
    <table>
        <thead><tr><th>Waktu</th><th>Sparepart</th><th>Perubahan</th><th>Catatan</th><th>Dicatat oleh</th></tr></thead>
        <tbody>
            @forelse($inventoryMovements as $movement)
                <tr><td>{{ $movement->created_at->format('d M H:i') }}</td><td>{{ $movement->sparePart->name }}</td><td>{{ $movement->type === 'stock_in' ? '+ Masuk' : '− Keluar' }} {{ $movement->quantity }}</td><td>{{ $movement->note ?? '—' }}</td><td>{{ $movement->creator?->name ?? 'Sistem' }}</td></tr>
            @empty
                <tr><td colspan="5">Belum ada perubahan stok.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
