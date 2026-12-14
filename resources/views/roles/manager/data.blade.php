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
    <form class="ops-card form-card manager-stock-add" method="post" action="{{ route('manager.spare-parts.store') }}">
        @csrf
        <span class="kicker">TAMBAH ITEM</span>
        <h2>Sparepart baru</h2>
        <p>Isi tiga data utama. Kode item dan unit pcs akan dibuat otomatis.</p>
        <p>Daftar awal berisi contoh sparepart umum. Cocokkan harga dan stok dengan barang bengkel Anda.</p>
        <div class="manager-stock-create-fields">
            <label>Nama sparepart<input name="name" required maxlength="255" placeholder="Contoh: Oli mesin 10W-40"></label>
            <label>Harga jual<input name="selling_price" type="number" min="0" inputmode="numeric" value="0" required></label>
            <label>Stok awal<input name="stock" type="number" min="0" inputmode="numeric" value="0" required></label>
        </div>
        <details class="manager-stock-advanced">
            <summary>Pengaturan tambahan</summary>
            <div class="manager-stock-extra-fields">
                <label>Satuan<input name="unit" maxlength="20" value="pcs"></label>
                <label>Batas minimum<input name="minimum_stock" type="number" min="0" inputmode="numeric" value="1"></label>
                <label>Harga modal (opsional)<input name="purchase_price" type="number" min="0" inputmode="numeric" value="0"></label>
            </div>
        </details>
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
        <div><span class="kicker">DAFTAR STOK</span><h2>Restok langsung dari daftar</h2></div>
        <small>Masukkan jumlah yang dibeli, lalu tekan Restok. Harga, stok keluar, dan hapus ada di Aksi lain.</small>
    </div>
    <div class="inventory-list">
        @forelse($spareParts as $part)
            <article class="inventory-item {{ $part->stock <= $part->minimum_stock ? 'is-low' : '' }}">
                <div class="inventory-item-info">
                    <span class="inventory-sku">{{ $part->sku }}</span>
                    <h3>{{ $part->name }}</h3>
                    <p><strong>{{ $part->stock }} {{ $part->unit }}</strong> tersedia · minimum {{ $part->minimum_stock }} · harga jual Rp {{ number_format($part->selling_price, 0, ',', '.') }}</p>
                    @if($part->stock <= $part->minimum_stock)<span class="status waiting">Perlu restok</span>@endif
                </div>
                <div class="manager-stock-actions">
                    <form method="post" action="{{ route('manager.spare-parts.stock', $part) }}" class="manager-restock-form">
                        @csrf
                        <input type="hidden" name="direction" value="in">
                        <input type="hidden" name="note" value="Restok sparepart">
                        <label for="restock-quantity-{{ $part->id }}">Tambah jumlah
                            <span class="manager-restock-controls">
                                <input id="restock-quantity-{{ $part->id }}" name="quantity" type="number" min="1" inputmode="numeric" value="1" required>
                                <button class="ops-primary" type="submit">Restok</button>
                            </span>
                        </label>
                    </form>
                    <details class="manager-stock-more">
                        <summary>Aksi lain</summary>
                        <div class="manager-stock-more-actions">
                            <form method="post" action="{{ route('manager.spare-parts.price', $part) }}" class="manager-part-price-form">
                                @csrf
                                <label for="part-price-{{ $part->id }}">Ubah harga jual
                                    <input id="part-price-{{ $part->id }}" name="selling_price" type="number" min="0" inputmode="numeric" value="{{ (int) $part->selling_price }}" required>
                                </label>
                                <button class="ops-secondary" type="submit">Simpan harga</button>
                            </form>
                            <form method="post" action="{{ route('manager.spare-parts.stock', $part) }}" class="manager-stock-out-form">
                                @csrf
                                <input type="hidden" name="direction" value="out">
                                <label for="stock-out-quantity-{{ $part->id }}">Jumlah keluar
                                    <input id="stock-out-quantity-{{ $part->id }}" name="quantity" type="number" min="1" max="{{ $part->stock }}" inputmode="numeric" value="1" @disabled($part->stock < 1) required>
                                </label>
                                <label for="stock-out-note-{{ $part->id }}">Alasan (opsional)
                                    <input id="stock-out-note-{{ $part->id }}" name="note" maxlength="255" placeholder="Dipakai untuk servis" @disabled($part->stock < 1)>
                                </label>
                                <button class="ops-secondary" type="submit" @disabled($part->stock < 1)>Catat stok keluar</button>
                            </form>
                            <form method="post" action="{{ route('manager.spare-parts.delete', $part) }}" class="manager-stock-delete-form" onsubmit="return confirm('Hapus sparepart ini? Riwayat yang sudah digunakan tidak bisa dihapus.')">
                                @csrf
                                @method('DELETE')
                                <button class="ops-danger" type="submit">Hapus sparepart</button>
                                <small>Item yang sudah dipakai pada servis atau memiliki mutasi stok tidak dapat dihapus.</small>
                            </form>
                        </div>
                    </details>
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
