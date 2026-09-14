@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'CRUD DATA MASTER',
        'title' => 'Pelanggan, kendaraan, tim, supplier, dan sparepart.',
        'description' => 'Kelola seluruh data operasional dalam satu tempat.',
        'dialog' => 'data-form',
        'action' => '+ Tambah data',
    ],
    'heroCompact' => true,
    'cards' => [
        ['kicker' => 'PELANGGAN', 'title' => '128 pelanggan aktif', 'description' => 'Nama, nomor HP, alamat, dan kendaraan.', 'dialog' => 'data-form', 'action' => 'Kelola pelanggan'],
        ['kicker' => 'MEKANIK', 'title' => '10 mekanik', 'description' => 'Status tersedia, jemput, servis, atau antar.', 'dialog' => 'data-form', 'action' => 'Kelola mekanik'],
        ['kicker' => 'SPAREPART', 'title' => '128 SKU', 'description' => 'Stok minimum dan harga modal.', 'dialog' => 'data-form', 'action' => 'Kelola sparepart'],
    ],
])

<section class="ops-card table-card">
    <h2>Status mekanik</h2>
    <table>
        <thead><tr><th>Nama</th><th>Keahlian</th><th>Status</th><th>Tugas aktif</th></tr></thead>
        <tbody>
            <tr><td>Doni Saputra</td><td>Mesin</td><td><b class="tag amber">Sedang Jemput</b></td><td>B 8812 JKM</td></tr>
            <tr><td>Fajar Nugraha</td><td>AC</td><td><b class="tag green">Tersedia</b></td><td>—</td></tr>
        </tbody>
    </table>
</section>
