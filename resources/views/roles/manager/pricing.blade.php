@include('roles.partials.cards', [
    'cards' => [
        ['kicker' => 'HARGA JASA', 'title' => 'Mulai Rp 100.000', 'description' => 'Ganti oli, tune up, servis AC, dan inspeksi.', 'dialog' => 'price-form', 'action' => 'Ubah harga jasa'],
        ['kicker' => 'ANTAR JEMPUT', 'title' => 'Rp 30.000 PP', 'description' => 'Dalam radius 5 km · komisi trip Rp 10.000.', 'dialog' => 'price-form', 'action' => 'Atur ongkos trip'],
        ['kicker' => 'DISKON & KOMISI', 'title' => 'Komisi jasa 10%', 'description' => 'Diskon member 5% untuk jasa tertentu.', 'dialog' => 'price-form', 'action' => 'Atur komisi'],
    ],
])

<section class="ops-card table-card">
    <h2>Aturan aktif</h2>
    <table>
        <thead><tr><th>Komponen</th><th>Nilai</th><th>Status</th></tr></thead>
        <tbody>
            <tr><td>Biaya antar jemput PP</td><td>Rp 30.000</td><td><b class="tag green">Aktif</b></td></tr>
            <tr><td>Komisi antar jemput / trip</td><td>Rp 10.000</td><td><b class="tag green">Aktif</b></td></tr>
            <tr><td>Komisi mekanik</td><td>10% jasa</td><td><b class="tag green">Aktif</b></td></tr>
        </tbody>
    </table>
</section>
