@php
    $role = $workspaceRole ?? session('role');
    $navigation = [
        'manager' => [
            'label' => 'Manager / Owner',
            'items' => [
                'dashboard' => 'Dashboard',
                'inventory' => 'Manajemen Stok',
                'accounts' => 'Manajemen Akun',
                'services' => 'Layanan Servis',
                'installation-labor' => 'Jasa Sparepart',
                'pricing' => 'Promo & Biaya',
                'payment-settings' => 'Gateway Pembayaran',
            ],
        ],
        'cashier' => [
            'label' => 'Kasir',
            'items' => [
                'dashboard' => 'Dashboard',
                'booking' => 'Booking & Walk-in',
                'invoice' => 'Tagihan Servis',
                'payments' => 'Pembayaran',
                'transactions' => 'Riwayat Transaksi',
                'reports' => 'Tutup Kas & Laporan',
                'receipt' => 'Cetak Nota',
            ],
        ],
        'mechanic' => [
            'label' => 'Mekanik',
            'items' => [
                'dashboard' => 'Dashboard',
                'jobs' => 'Job Saya',
                'history' => 'Riwayat Job',
            ],
        ],
        'customer' => [
            'label' => 'Customer',
            'items' => [
                'dashboard' => 'Dashboard',
                'booking' => 'Booking Servis',
                'tracking' => 'Status Servis',
                'invoice' => 'Tagihan & Pembayaran',
                'history' => 'Riwayat Servis',
            ],
        ],
    ];
    $pageTitles = [
        'dashboard' => 'Ringkasan hari ini',
        'inventory' => 'Manajemen stok',
        'accounts' => 'Manajemen akun',
        'services' => 'Layanan servis',
        'installation-labor' => 'Jasa sparepart',
        'pricing' => 'Promo & biaya',
        'payment-settings' => 'Gateway pembayaran',
        'assignment' => 'Booking & Walk-in',
        'notifications' => 'Pusat notifikasi',
        'invoice' => 'Tagihan & Pembayaran',
        'booking' => 'Persetujuan booking',
        'payments' => 'Pembayaran',
        'transactions' => 'Riwayat transaksi',
        'reports' => 'Laporan kasir',
        'receipt' => 'Cetak nota',
        'notifications' => 'Pusat notifikasi',
        'jobs' => 'Job saya',
        'pickup' => 'Job antar jemput',
        'service' => 'Pekerjaan servis',
        'delivery' => 'Job pengantaran',
        'booking' => 'Booking Servis',
        'tracking' => 'Status Servis',
        'history' => 'Riwayat servis',
    ];
    $currentNavigation = $navigation[$role];
    $currentPageTitle = $role === 'cashier' && in_array($section, ['booking', 'assignment'], true)
        ? 'Booking & Walk-in'
        : ($role === 'cashier' && $section === 'invoice'
            ? 'Tagihan Servis'
            : ($role === 'mechanic' && $section === 'history' ? 'Riwayat Job' : $pageTitles[$section]));
    $primaryRole = $accountRole ?? $role;
    $primaryNavigation = $navigation[$primaryRole] ?? $currentNavigation;
    $headerRole = $role === $primaryRole ? $currentNavigation['label'] : 'Pemantauan '.$currentNavigation['label'];
    $sidebarRole = $role === $primaryRole ? $currentNavigation['label'] : 'Pemantauan '.$currentNavigation['label'];
    $unreadNotificationCount = $notifications->whereNull('read_at')->count();
    $notificationHint = [
        'manager' => 'Stok sparepart yang perlu direstok',
        'cashier' => 'Booking customer baru dan servis yang selesai',
        'mechanic' => 'Penugasan baru dari Kasir',
        'customer' => 'Status dan penyelesaian servis kendaraan',
    ][$role] ?? 'Pembaruan aktivitas bengkel';
@endphp
<!doctype html>
<html lang="id" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="color-scheme" content="light">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $currentPageTitle }} | KarterGo</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="ops-page {{ $role === 'cashier' ? 'ops-cashier-page' : '' }}" data-live-url="{{ route('workspace.live', $section) }}" data-live-version="{{ $liveVersion }}">
    <div class="ops-shell">
        <aside class="ops-sidebar" id="ops-navigation" aria-label="Navigasi workspace">
            <a class="ops-brand" href="{{ route('dashboard') }}">
                <span>KG</span>
                <div>
                    <strong>KarterGo</strong>
                    <small>Booking & Jemput Servis</small>
                </div>
            </a>

            <p class="ops-role">{{ strtoupper($sidebarRole) }}</p>
            <nav aria-label="Menu {{ $sidebarRole }}">
                @php($managerSettings = ['services', 'installation-labor', 'pricing', 'payment-settings'])
                @foreach($currentNavigation['items'] as $key => $label)
                    @if($role === 'manager' && $key === 'services')
                        <details class="ops-nav-group" @open(in_array($section, $managerSettings, true))>
                            <summary>Pengaturan bengkel</summary>
                            @foreach($managerSettings as $settingKey)
                                <a class="{{ $section === $settingKey ? 'active' : '' }}"
                                   href="{{ route('workspace.section', $settingKey) }}">
                                    {{ $currentNavigation['items'][$settingKey] }}
                                </a>
                            @endforeach
                        </details>
                        @continue
                    @endif
                    @if($role === 'manager' && in_array($key, $managerSettings, true))
                        @continue
                    @endif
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
        <button class="ops-nav-backdrop" type="button" data-nav-close aria-label="Tutup navigasi" tabindex="-1"></button>

        <main class="ops-main">
            <header class="ops-header">
                <button class="ops-nav-toggle" type="button" data-nav-toggle aria-controls="ops-navigation" aria-expanded="false">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                    <span class="sr-only">Buka navigasi</span>
                </button>
                <div>
                    <p>{{ $headerRole }} &middot; KarterGo</p>
                    <h1>{{ $currentPageTitle }}</h1>
                </div>
                <div class="ops-header-actions">
                    <button type="button" class="theme-toggle" data-theme-toggle>Tema gelap</button>
                    <a class="ops-notification-button {{ $unreadNotificationCount ? 'has-unread' : '' }}"
                       data-notification-link
                       href="{{ route('workspace.section', 'notifications') }}"
                       aria-label="Notifikasi{{ $unreadNotificationCount ? ': '.$unreadNotificationCount.' belum dibaca' : '' }}"
                       title="{{ $notificationHint }}">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg>
                        @if($unreadNotificationCount)<span aria-live="polite">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>@endif
                    </a>
                    @if($canPreview ?? false)
                        <form method="post" action="{{ route('dashboard.role') }}">
                            @csrf
                            <label class="sr-only" for="role-preview">Pantau role</label>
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

            <div class="ops-content {{ $role === 'manager' && $section === 'dashboard' ? 'manager-dashboard' : '' }}" id="ops-content">
                @if(session('success'))
                    <div class="ops-alert success">✓ {{ session('success') }}</div>
                @endif
                @if($errors->any())
                    <div class="ops-alert error">{{ $errors->first() }}</div>
                @endif
                @include("roles.{$role}.".($viewSection ?? $section))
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
    <script>window.__BENGKEL_APP__ = { csrf: @json(csrf_token()), liveUrl: @json(route('workspace.live', $section)), liveVersion: @json($liveVersion) };</script>
</body>
</html>
