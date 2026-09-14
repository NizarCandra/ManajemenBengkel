@php
    $role = $workspaceRole ?? session('role');
    $navigation = [
        'manager' => [
            'label' => 'Manager / Owner',
            'items' => [
                'dashboard' => 'Dashboard',
                'data' => 'Manajemen Data',
                'pricing' => 'Pengaturan Harga',
                'assignment' => 'Penugasan',
                'notifications' => 'Notifikasi',
            ],
        ],
        'cashier' => [
            'label' => 'Kasir',
            'items' => [
                'dashboard' => 'Dashboard',
                'invoice' => 'Buat Invoice',
                'payments' => 'Pembayaran',
                'transactions' => 'Riwayat Transaksi',
                'reports' => 'Laporan Kasir',
                'receipt' => 'Cetak Nota',
            ],
        ],
        'mechanic' => [
            'label' => 'Mekanik',
            'items' => [
                'dashboard' => 'Dashboard',
                'jobs' => 'Job List',
                'pickup' => 'Antar Jemput',
                'service' => 'Servis',
                'delivery' => 'Pengantaran',
            ],
        ],
        'customer' => [
            'label' => 'Customer',
            'items' => [
                'dashboard' => 'Dashboard',
                'booking' => 'Booking Online',
                'tracking' => 'Tracking Kendaraan',
                'invoice' => 'E-Invoice & Bayar',
                'history' => 'Riwayat Servis',
            ],
        ],
    ];
    $pageTitles = [
        'dashboard' => 'Ringkasan hari ini',
        'data' => 'Manajemen data bengkel',
        'pricing' => 'Harga, diskon & komisi',
        'assignment' => 'Penugasan mekanik',
        'notifications' => 'Pusat notifikasi',
        'invoice' => 'Invoice servis',
        'payments' => 'Pembayaran',
        'transactions' => 'Riwayat transaksi',
        'reports' => 'Laporan kasir',
        'receipt' => 'Cetak nota',
        'jobs' => 'Job list hari ini',
        'pickup' => 'Job antar jemput',
        'service' => 'Pekerjaan servis',
        'delivery' => 'Job pengantaran',
        'booking' => 'Booking servis online',
        'tracking' => 'Tracking kendaraan',
        'history' => 'Riwayat servis',
    ];
    $currentNavigation = $navigation[$role];
    $primaryRole = $accountRole ?? session('account_role', $role);
    $primaryNavigation = $navigation[$primaryRole] ?? $currentNavigation;
    $headerRole = $role === $primaryRole ? $currentNavigation['label'] : 'Pratinjau '.$currentNavigation['label'];
    $sidebarRole = $role === $primaryRole ? $currentNavigation['label'] : 'Pratinjau '.$currentNavigation['label'];
@endphp
<!doctype html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitles[$section] }} | Bengkel Apps</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ops-page">
    <div class="ops-shell">
        <aside class="ops-sidebar">
            <a class="ops-brand" href="{{ route('dashboard') }}">
                <span>BA</span>
                <div>
                    <strong>Bengkel Apps</strong>
                    <small>Operational suite</small>
                </div>
            </a>

            <p class="ops-role">{{ strtoupper($sidebarRole) }}</p>
            <nav>
                @foreach($currentNavigation['items'] as $key => $label)
                    <a class="{{ $section === $key ? 'active' : '' }}"
                       href="{{ $key === 'dashboard' ? route('dashboard') : route('workspace.section', $key) }}">
                        {{ $label }}
                    </a>
                @endforeach
            </nav>

            <div class="ops-user">
                <span>{{ strtoupper(substr(session('user_name', 'A'), 0, 1)) }}</span>
                <div>
                    <strong>{{ session('user_name') }}</strong>
                    <small>{{ $primaryNavigation['label'] }}</small>
                </div>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button title="Keluar" type="submit">&rarr;</button>
                </form>
            </div>
        </aside>

        <main class="ops-main">
            <header class="ops-header">
                <div>
                    <p>{{ $headerRole }} &middot; Bengkel Apps</p>
                    <h1>{{ $pageTitles[$section] }}</h1>
                </div>
                <div class="ops-header-actions">
                    <button type="button" class="theme-toggle" data-theme-toggle>Tema gelap</button>
                    @if($canPreview ?? session('is_manager'))
                        <form method="post" action="{{ route('dashboard.role') }}">
                            @csrf
                            <label class="sr-only" for="role-preview">Pratinjau role</label>
                            <select id="role-preview" name="role" onchange="this.form.submit()">
                                <option value="manager" @selected($role === 'manager')>Manager</option>
                                <option value="cashier" @selected($role === 'cashier')>Kasir</option>
                                <option value="mechanic" @selected($role === 'mechanic')>Mekanik</option>
                                <option value="customer" @selected($role === 'customer')>Customer</option>
                            </select>
                        </form>
                    @endif
                    @if(($canPreview ?? false) && $role !== $primaryRole)
                        <a class="ops-preview-return" href="{{ route('dashboard') }}" onclick="document.getElementById('role-preview').value='manager'; document.getElementById('role-preview').form.submit(); return false;">Kembali ke Manager</a>
                    @endif
                </div>
            </header>

            <div class="ops-content">
                @if(session('success'))
                    <div class="ops-alert success">✓ {{ session('success') }}</div>
                @endif
                @if($errors->any())
                    <div class="ops-alert error">{{ $errors->first() }}</div>
                @endif
                @include("roles.{$role}.{$section}")
            </div>
        </main>
    </div>

    <dialog class="ops-dialog" id="data-form">
        <form method="dialog"><button class="close" type="submit">&times;</button></form>
        <form method="post" action="{{ route('workflow.store') }}">
            @csrf
            <input type="hidden" name="action" value="Data master diperbarui">
            <span class="kicker">DATA MASTER</span>
            <h2>Tambah / ubah data</h2>
            <label>Jenis data
                <select><option>Pelanggan</option><option>Kendaraan</option><option>Mekanik</option><option>Kasir</option><option>Supplier</option><option>Sparepart</option></select>
            </label>
            <label>Nama / kode<input name="note" required></label>
            <button class="ops-primary" type="submit">Simpan data</button>
        </form>
    </dialog>

    <dialog class="ops-dialog" id="price-form">
        <form method="dialog"><button class="close" type="submit">&times;</button></form>
        <form method="post" action="{{ route('workflow.store') }}">
            @csrf
            <input type="hidden" name="action" value="Aturan harga diperbarui">
            <span class="kicker">PENGATURAN HARGA</span>
            <h2>Ubah aturan</h2>
            <label>Komponen
                <select name="note"><option>Harga jasa</option><option>Ongkos antar jemput</option><option>Komisi mekanik</option><option>Komisi trip</option><option>Diskon</option></select>
            </label>
            <label>Nilai<input required placeholder="Contoh: Rp 30.000"></label>
            <button class="ops-primary" type="submit">Simpan aturan</button>
        </form>
    </dialog>

    <form method="post" action="{{ route('workflow.store') }}" id="quick-action">
        @csrf
        <input type="hidden" name="action" id="quick-action-value">
        <input type="hidden" name="note" value="Aksi dari dashboard">
    </form>
    <script>window.__BENGKEL_APP__ = { csrf: @json(csrf_token()) };</script>
</body>
</html>
