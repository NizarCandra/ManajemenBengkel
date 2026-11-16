@include('roles.partials.cards', [
    'hero' => [
        'kicker' => 'ADMINISTRASI PENGGUNA',
        'title' => 'Akun bengkel dalam satu tempat.',
        'description' => 'Pantau role dan status akun. Akun dengan riwayat transaksi dinonaktifkan, bukan dihapus.',
        'heroCompact' => true,
    ],
    'metrics' => [
        ['Total akun', $accountTotals->total, 'Semua role'],
        ['Aktif', $accountTotals->active ?? 0, 'Dapat masuk ke workspace'],
        ['Diblokir', $accountTotals->blocked ?? 0, 'Tidak dapat login atau memakai sesi aktif'],
    ],
])

<section class="ops-card account-management">
    <div class="account-list-toolbar">
        <div>
            <span class="kicker">DAFTAR AKUN</span>
            <p>{{ $accounts->total() }} akun · halaman {{ $accounts->currentPage() }} dari {{ max(1, $accounts->lastPage()) }}</p>
        </div>
        <form method="get" action="{{ route('workspace.section', 'accounts') }}" class="account-search-form">
            <label class="sr-only" for="account-search">Cari nama, email, atau role akun</label>
            <input id="account-search" type="search" name="q" value="{{ $accountSearch }}" placeholder="Cari nama, email, role...">
            <button type="submit" class="account-action account-search-button">Cari</button>
            @if($accountSearch !== '')<a href="{{ route('workspace.section', 'accounts') }}" class="account-clear-search">Reset</a>@endif
        </form>
    </div>

    <div class="account-list">
        @forelse($accounts as $account)
            <article class="account-item">
                <div class="account-identity">
                    <strong>{{ $account->name }}</strong>
                    <span>{{ $account->email }}</span>
                    <div class="account-badges">
                        <span class="account-role-badge">{{ $account->role === 'owner' ? 'Manager' : ucfirst($account->role) }}</span>
                        <span class="status {{ $account->is_active ? 'done' : 'waiting' }}">{{ $account->is_active ? 'Aktif' : 'Diblokir' }}</span>
                    </div>
                </div>

                <div class="account-controls">
                    <div class="account-control-group">
                        <span class="account-control-label">Status akses</span>
                        @if($account->id === (int) session('user_id') || in_array($account->role, ['manager', 'owner'], true))
                            <small class="account-protected-label">Akun Manager utama</small>
                        @else
                            <form method="post" action="{{ route('manager.accounts.status', $account) }}">
                                @csrf
                                <input type="hidden" name="is_active" value="{{ $account->is_active ? 0 : 1 }}">
                                <button class="account-action {{ $account->is_active ? 'account-block' : 'account-unblock' }}" type="submit">
                                    {{ $account->is_active ? 'Blokir akun' : 'Aktifkan akun' }}
                                </button>
                            </form>
                        @endif
                    </div>

                    <div class="account-control-group account-password-group">
                        <span class="account-control-label">Ganti password</span>
                        <form method="post" action="{{ route('manager.accounts.password', $account) }}" class="account-password-form">
                            @csrf
                            <input type="password" name="password" minlength="8" autocomplete="new-password" placeholder="Password baru" aria-label="Password baru untuk {{ $account->name }}" required>
                            <input type="password" name="password_confirmation" minlength="8" autocomplete="new-password" placeholder="Konfirmasi" aria-label="Konfirmasi password untuk {{ $account->name }}" required>
                            <button class="account-action account-save" type="submit">Perbarui</button>
                        </form>
                    </div>

                    <div class="account-control-group account-delete-group">
                        <span class="account-control-label">Hapus akun</span>
                        @if($account->id === (int) session('user_id') || in_array($account->role, ['manager', 'owner'], true))
                            <small class="account-protected-label">Terproteksi</small>
                        @elseif(in_array($account->id, $accountDeleteProtectedIds, true))
                            <small class="account-history-label">Riwayat tersimpan; gunakan blokir</small>
                        @else
                            <form method="post" action="{{ route('manager.accounts.delete', $account) }}" onsubmit="return confirm('Hapus akun {{ addslashes($account->name) }}? Akun dengan riwayat bengkel tidak dapat dihapus.');">
                                @csrf
                                @method('DELETE')
                                <button class="account-delete" type="submit">Hapus</button>
                            </form>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="empty-state account-empty-state">
                <strong>{{ $accountSearch !== '' ? 'Akun tidak ditemukan' : 'Belum ada akun' }}</strong>
                <small>{{ $accountSearch !== '' ? 'Coba kata kunci nama, email, atau role yang lain.' : 'Akun role akan tampil di sini setelah dibuat.' }}</small>
            </div>
        @endforelse
    </div>

    @if($accounts->hasPages())
        <nav class="account-pagination" aria-label="Navigasi halaman akun">
            @if($accounts->onFirstPage())
                <span class="pagination-disabled">Sebelumnya</span>
            @else
                <a href="{{ $accounts->previousPageUrl() }}">Sebelumnya</a>
            @endif
            <span>Halaman {{ $accounts->currentPage() }} / {{ $accounts->lastPage() }}</span>
            @if($accounts->hasMorePages())
                <a href="{{ $accounts->nextPageUrl() }}">Berikutnya</a>
            @else
                <span class="pagination-disabled">Berikutnya</span>
            @endif
        </nav>
    @endif
</section>
