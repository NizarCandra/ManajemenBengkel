<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

$accounts = [
    'manager@bengkel.test' => ['password' => 'manager123', 'role' => 'manager', 'name' => 'Andi Saputra'],
    'kasir@bengkel.test' => ['password' => 'kasir123', 'role' => 'cashier', 'name' => 'Sinta Maharani'],
    'mekanik@bengkel.test' => ['password' => 'mekanik123', 'role' => 'mechanic', 'name' => 'Doni Saputra'],
    'pelanggan@bengkel.test' => ['password' => 'pelanggan123', 'role' => 'customer', 'name' => 'Raka Pratama'],
];

$findAccount = function (string $email) use ($accounts): ?array {
    $email = strtolower($email);
    return Cache::get('bengkel-account:'.$email) ?? $accounts[$email] ?? null;
};

$sections = [
    'manager' => ['dashboard', 'data', 'pricing', 'assignment', 'notifications'],
    'cashier' => ['dashboard', 'invoice', 'payments', 'transactions', 'reports', 'receipt'],
    'mechanic' => ['jobs', 'pickup', 'service', 'delivery'],
    'customer' => ['booking', 'tracking', 'invoice', 'history'],
];

Route::get('/', fn () => session('role') ? redirect()->route('dashboard') : view('login'));
Route::get('/login', fn () => session('role') ? redirect()->route('dashboard') : view('login'))->name('login');
Route::post('/login', function (Request $request) use ($findAccount) {
    $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required']]);
    $email = strtolower($data['email']);
    $account = $findAccount($email);
    $validPassword = $account && (isset($account['password_hash']) ? Hash::check($data['password'], $account['password_hash']) : hash_equals($account['password'], $data['password']));
    if (! $validPassword) return back()->withErrors(['email' => 'Akun atau password belum sesuai.'])->withInput();
    session(['role' => $account['role'], 'is_manager' => $account['role'] === 'manager', 'user_name' => $account['name'], 'user_email' => $email]);
    return redirect()->route('dashboard');
})->name('login.store');

Route::get('/register', fn () => session('role') ? redirect()->route('dashboard') : view('register'))->name('register');
Route::post('/register', function (Request $request) {
    $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email'], 'password' => ['required', 'min:6', 'confirmed']]);
    $email = strtolower($data['email']);
    Cache::forever('bengkel-account:'.$email, ['name' => $data['name'], 'role' => 'customer', 'password_hash' => Hash::make($data['password'])]);
    session(['role' => 'customer', 'is_manager' => false, 'user_name' => $data['name'], 'user_email' => $email]);
    return redirect()->route('dashboard');
})->name('register.store');

Route::get('/forgot-password', fn () => view('auth.forgot-password'))->name('password.request');
Route::post('/forgot-password', function (Request $request) use ($findAccount) {
    $email = strtolower($request->validate(['email' => ['required', 'email']])['email']);
    $account = $findAccount($email);

    // Tampilkan pesan yang sama agar alamat email yang terdaftar tidak dapat ditebak.
    if (! $account) return back()->with('status', 'Jika email terdaftar, tautan ubah password sudah dikirim.');

    $token = Str::random(64);
    Cache::put('bengkel-password-reset:'.$token, $email, now()->addMinutes(60));
    $url = route('password.reset', ['token' => $token]);

    try {
        Mail::raw("Kami menerima permintaan ubah password Bengkel Apps.\n\nBuka tautan ini untuk membuat password baru (berlaku 60 menit):\n{$url}\n\nJika Anda tidak meminta perubahan ini, abaikan email ini.", function ($message) use ($email) {
            $message->to($email)->subject('Ubah password Bengkel Apps');
        });
    } catch (\Throwable $exception) {
        report($exception);
        return back()->withErrors(['email' => 'Email reset belum dapat dikirim. Periksa konfigurasi MAIL_* di .env.']);
    }

    return back()->with('status', 'Jika email terdaftar, tautan ubah password sudah dikirim.');
})->name('password.email');

Route::get('/reset-password/{token}', function (string $token) {
    abort_unless(Cache::has('bengkel-password-reset:'.$token), 404);
    return view('auth.reset-password', compact('token'));
})->name('password.reset');
Route::post('/reset-password', function (Request $request) use ($findAccount) {
    $data = $request->validate(['token' => ['required', 'string'], 'password' => ['required', 'min:6', 'confirmed']]);
    $email = Cache::pull('bengkel-password-reset:'.$data['token']);
    if (! $email || ! $findAccount($email)) return redirect()->route('password.request')->withErrors(['email' => 'Tautan reset tidak valid atau sudah kedaluwarsa.']);

    $old = $findAccount($email);
    Cache::forever('bengkel-account:'.$email, ['name' => $old['name'], 'role' => $old['role'], 'password_hash' => Hash::make($data['password'])]);
    return redirect()->route('login')->with('status', 'Password berhasil diubah. Silakan masuk menggunakan password baru.');
})->name('password.update');

Route::get('/dashboard', function () { abort_unless(session('role'), 403); return view('roles.app', ['section' => 'dashboard']); })->name('dashboard');
Route::get('/workspace/{section}', function (string $section) use ($sections) { abort_unless(session('role'), 403); abort_unless(in_array($section, $sections[session('role')] ?? [], true), 404); return view('roles.app', compact('section')); })->name('workspace.section');

Route::post('/booking', function (Request $request) {
    abort_unless(session('role') === 'customer', 403);
    $data = $request->validate(['date' => ['required', 'date'], 'time' => ['required'], 'service' => ['required'], 'complaint' => ['required', 'string', 'min:5', 'max:1000'], 'pickup' => ['required', 'in:self,pickup'], 'address' => ['nullable', 'required_if:pickup,pickup'], 'pickup_time' => ['nullable', 'required_if:pickup,pickup'], 'note' => ['nullable', 'max:500'], 'complaint_photo' => ['nullable', 'image', 'max:4096']]);
    $data['photo'] = $request->hasFile('complaint_photo') ? $request->file('complaint_photo')->store('complaints', 'public') : null;
    $data['id'] = 'BK-'.now()->format('ymd-His');
    session()->push('bookings', $data);
    return redirect()->route('workspace.section', 'tracking')->with('success', "Booking {$data['id']} berhasil dibuat. Kami akan mengabari saat mekanik ditugaskan.");
})->name('booking.store');

Route::post('/workflow', function (Request $request) {
    abort_unless(session('role'), 403);
    $data = $request->validate(['action' => ['required', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:500']]);
    session()->push('activities', ['action' => $data['action'], 'note' => $data['note'], 'at' => now()->format('H:i')]);
    return back()->with('success', $data['action'].' berhasil disimpan.');
})->name('workflow.store');

Route::post('/dashboard/role', function (Request $request) { abort_unless(session('is_manager', false), 403); $role = $request->validate(['role' => ['required', 'in:manager,cashier,mechanic,customer']])['role']; session(['role' => $role]); return redirect()->route('dashboard')->with('success', 'Tampilan role berhasil diubah.'); })->name('dashboard.role');
Route::post('/logout', function (Request $request) { $request->session()->invalidate(); $request->session()->regenerateToken(); return redirect()->route('login'); })->name('logout');
