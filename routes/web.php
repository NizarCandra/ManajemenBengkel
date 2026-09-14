<?php

use App\Mail\ResetPasswordLink;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ServiceAssignment;
use App\Models\ServiceBooking;
use App\Models\ServiceProgress;
use App\Models\SparePart;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

$sections = [
    'manager' => ['dashboard', 'data', 'pricing', 'assignment', 'notifications'],
    'cashier' => ['dashboard', 'invoice', 'payments', 'transactions', 'reports', 'receipt'],
    'mechanic' => ['dashboard', 'jobs', 'pickup', 'service', 'delivery'],
    'customer' => ['dashboard', 'booking', 'tracking', 'invoice', 'history'],
];

$workspaceContext = function (): array {
    $accountRole = session('account_role');
    $sessionUser = null;

    if ($email = session('user_email')) {
        $sessionUser = User::where('email', $email)->first();
    }
    if (! $sessionUser && ($userId = session('user_id'))) {
        $sessionUser = User::find($userId);
    }
    if (! $sessionUser && ($name = session('user_name'))) {
        // Recovery for sessions created before user_id/account_role were stored.
        $sessionUser = User::where('name', $name)->first();
    }

    if ($sessionUser) {
        $accountRole = $sessionUser->role === 'owner' ? 'manager' : $sessionUser->role;
        session([
            'role' => $accountRole,
            'account_role' => $accountRole,
            'is_manager' => $accountRole === 'manager',
            'user_id' => $sessionUser->id,
            'user_name' => $sessionUser->name,
            'user_email' => $sessionUser->email,
        ]);
    }

    $accountRole ??= session('role');
    $canPreview = $accountRole === 'manager' || session('is_manager', false);
    $previewRole = session('preview_role');
    $workspaceRole = $canPreview && in_array($previewRole, ['manager', 'cashier', 'mechanic', 'customer'], true)
        ? $previewRole
        : $accountRole;

    return compact('accountRole', 'canPreview', 'workspaceRole');
};

$workspace = function (string $section) use ($workspaceContext) {
    ['accountRole' => $accountRole, 'canPreview' => $canPreview, 'workspaceRole' => $workspaceRole] = $workspaceContext();
    $booking = null;
    if ($email = session('user_email')) {
        $booking = ServiceBooking::query()
            ->with(['assignment.mechanic', 'progresses.updater', 'invoice.payments'])
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->latest()
            ->first();
    }
    $customerBookings = $email ?? false
        ? ServiceBooking::query()->with(['vehicle', 'assignment.mechanic', 'invoice'])->whereHas('user', fn ($query) => $query->where('email', $email))->latest()->get()
        : collect();

    $bookings = ServiceBooking::query()
        ->with(['user', 'assignment.mechanic', 'invoice'])
        ->latest()
        ->get();
    $mechanics = User::query()->where('role', 'mechanic')->orderBy('name')->get();
    $invoices = Invoice::query()->with('booking.user')->latest()->get();
    $spareParts = SparePart::query()->orderBy('stock')->get();
    $customers = User::query()->where('role', 'customer')->orderBy('name')->get();

    $currentUser = session('user_email')
        ? User::where('email', session('user_email'))->first()
        : null;
    $assignments = $currentUser?->role === 'mechanic'
        ? ServiceAssignment::query()->with('booking.user')->where('mechanic_id', $currentUser->id)->latest()->get()
        : ServiceAssignment::query()->with('booking.user', 'mechanic')->latest()->get();

    return view('layouts.operations', [
        'section' => $section,
        'latestBooking' => $booking,
        'hasRealBooking' => $booking !== null,
        'pickup' => ($booking?->pickup_type ?? 'pickup') === 'pickup',
        'workspaceRole' => $workspaceRole,
        'accountRole' => $accountRole,
        'canPreview' => $canPreview,
        'bookings' => $bookings,
        'mechanics' => $mechanics,
        'assignments' => $assignments,
        'invoices' => $invoices,
        'spareParts' => $spareParts,
        'customers' => $customers,
        'customerBookings' => $customerBookings,
    ]);
};

Route::get('/', fn () => session('role') ? redirect()->route('dashboard') : view('login'));
Route::get('/login', fn () => session('role') ? redirect()->route('dashboard') : view('login'))->name('login');
Route::post('/login', function (Request $request) {
    $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required']]);
    $user = User::where('email', strtolower($data['email']))->first();
    if (! $user || ! Hash::check($data['password'], $user->password)) return back()->withErrors(['email' => 'Akun atau password belum sesuai.'])->withInput();

    $workspaceRole = $user->role === 'owner' ? 'manager' : $user->role;

    session([
        'role' => $workspaceRole,
        'account_role' => $workspaceRole,
        'preview_role' => null,
        'is_manager' => in_array($workspaceRole, ['manager'], true),
        'user_id' => $user->id,
        'user_name' => $user->name,
        'user_email' => $user->email,
    ]);
    return redirect()->route('dashboard');
})->name('login.store');

Route::get('/register', fn () => session('role') ? redirect()->route('dashboard') : view('register'))->name('register');
Route::post('/register', function (Request $request) {
    $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'], 'password' => ['required', 'min:6', 'confirmed']]);
    $user = User::create(['name' => $data['name'], 'email' => strtolower($data['email']), 'role' => 'customer', 'password' => $data['password']]);
    session(['role' => $user->role, 'account_role' => $user->role, 'preview_role' => null, 'is_manager' => false, 'user_id' => $user->id, 'user_name' => $user->name, 'user_email' => $user->email]);
    return redirect()->route('dashboard');
})->name('register.store');

Route::get('/forgot-password', fn () => view('auth.forgot-password'))->name('password.request');
Route::post('/forgot-password', function (Request $request) {
    $email = strtolower($request->validate(['email' => ['required', 'email']])['email']);
    $user = User::where('email', $email)->first();
    $message = 'Jika email terdaftar, tautan ubah password sudah dikirim.';
    if (! $user) return back()->with('status', $message);

    $token = Password::broker()->createToken($user);
    $url = route('password.reset', ['token' => $token, 'email' => $user->email]);
    try {
        Mail::to($user->email)->send(new ResetPasswordLink($url));
    } catch (\Throwable $exception) {
        report($exception);
        return back()->withErrors(['email' => 'Email reset belum dapat dikirim. Periksa konfigurasi MAIL_* di .env.']);
    }
    return back()->with('status', $message);
})->middleware('throttle:6,1')->name('password.email');

Route::get('/reset-password/{token}', function (Request $request, string $token) {
    $email = strtolower((string) $request->query('email'));
    $user = User::where('email', $email)->first();
    abort_unless($user && Password::broker()->tokenExists($user, $token), 404);
    return view('auth.reset-password', compact('token', 'email'));
})->name('password.reset');
Route::post('/reset-password', function (Request $request) {
    $data = $request->validate(['token' => ['required', 'string'], 'email' => ['required', 'email'], 'password' => ['required', 'min:6', 'confirmed']]);
    $status = Password::reset($data, function (User $user, string $password) {
        $user->forceFill(['password' => Hash::make($password)])->save();
    });
    if ($status !== Password::PASSWORD_RESET) return back()->withErrors(['email' => __($status)]);
    return redirect()->route('login')->with('status', 'Password berhasil diubah. Silakan masuk menggunakan password baru.');
})->name('password.update');

Route::get('/dashboard', function () use ($workspace) {
    if (! session('role')) return redirect()->route('login')->with('status', 'Silakan masuk terlebih dahulu untuk membuka dashboard.');
    return $workspace('dashboard');
})->name('dashboard');
Route::get('/workspace/{section}', function (string $section) use ($sections, $workspace, $workspaceContext) {
    if (! session('role')) return redirect()->route('login')->with('status', 'Silakan masuk terlebih dahulu untuk membuka halaman ini.');
    ['workspaceRole' => $workspaceRole] = $workspaceContext();
    abort_unless(in_array($section, $sections[$workspaceRole] ?? [], true), 404);
    return $workspace($section);
})->name('workspace.section');

Route::post('/booking', function (Request $request) {
    abort_unless(session('role') === 'customer', 403);
    $user = User::where('email', session('user_email'))->firstOrFail();
    $data = $request->validate(['date' => ['required', 'date'], 'time' => ['required'], 'service' => ['required'], 'complaint' => ['required', 'string', 'min:5', 'max:1000'], 'pickup' => ['required', 'in:self,pickup'], 'address' => ['nullable', 'required_if:pickup,pickup'], 'pickup_time' => ['nullable', 'required_if:pickup,pickup'], 'note' => ['nullable', 'max:500'], 'complaint_photo' => ['nullable', 'image', 'max:4096']]);
    $booking = ServiceBooking::create(['booking_code' => 'BK-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)), 'user_id' => $user->id, 'service_date' => $data['date'], 'service_time' => $data['time'], 'service' => $data['service'], 'complaint' => $data['complaint'], 'pickup_type' => $data['pickup'], 'pickup_address' => $data['address'] ?? null, 'pickup_time' => $data['pickup_time'] ?? null, 'note' => $data['note'] ?? null, 'complaint_photo_path' => $request->hasFile('complaint_photo') ? $request->file('complaint_photo')->store('complaints', 'public') : null]);
    return redirect()->route('workspace.section', 'tracking')->with('success', "Booking {$booking->booking_code} berhasil dibuat. Kami akan mengabari saat mekanik ditugaskan.");
})->name('booking.store');

Route::post('/assignments', function (Request $request) {
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate([
        'service_booking_id' => ['required', 'exists:service_bookings,id'],
        'mechanic_id' => ['required', 'exists:users,id'],
        'pickup_scheduled_at' => ['nullable', 'date'],
        'service_scheduled_at' => ['nullable', 'date'],
        'delivery_scheduled_at' => ['nullable', 'date'],
    ]);

    $booking = ServiceBooking::findOrFail($data['service_booking_id']);
    $mechanic = User::whereKey($data['mechanic_id'])->where('role', 'mechanic')->firstOrFail();
    $assignment = ServiceAssignment::updateOrCreate(['service_booking_id' => $booking->id], $data);
    $status = $booking->pickup_type === 'pickup' ? 'Menunggu mekanik jemput' : 'Menunggu servis';
    $booking->update(['status' => $status]);
    ServiceProgress::create(['service_booking_id' => $booking->id, 'updated_by' => session('user_id'), 'status' => $status, 'note' => 'Ditugaskan ke '.$mechanic->name, 'progress_percent' => 0]);

    return back()->with('success', "{$booking->booking_code} ditugaskan ke {$mechanic->name}.");
})->name('assignments.store');

Route::post('/assignments/{assignment}/status', function (Request $request, ServiceAssignment $assignment) {
    abort_unless(session('account_role', session('role')) === 'mechanic', 403);
    abort_unless($assignment->mechanic?->email === session('user_email'), 403);
    $data = $request->validate([
        'status' => ['required', 'string', 'max:60'],
        'note' => ['nullable', 'string', 'max:1000'],
        'progress_percent' => ['nullable', 'numeric', 'between:0,100'],
    ]);

    $assignment->update(['status' => $data['status']]);
    $assignment->booking->update(['status' => $data['status']]);
    ServiceProgress::create([
        'service_booking_id' => $assignment->service_booking_id,
        'updated_by' => $assignment->mechanic_id,
        'status' => $data['status'],
        'note' => $data['note'] ?? null,
        'progress_percent' => $data['progress_percent'] ?? null,
    ]);

    return back()->with('success', 'Status kendaraan berhasil diperbarui.');
})->name('assignments.status');

Route::post('/invoices', function (Request $request) {
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    $data = $request->validate([
        'service_booking_id' => ['required', 'exists:service_bookings,id'],
        'labor_total' => ['required', 'numeric', 'min:0'],
        'parts_total' => ['required', 'numeric', 'min:0'],
        'discount_total' => ['nullable', 'numeric', 'min:0'],
    ]);

    $booking = ServiceBooking::findOrFail($data['service_booking_id']);
    abort_if($booking->invoice, 422, 'Invoice booking ini sudah dibuat.');
    $pickupFee = $booking->pickup_type === 'pickup' ? 30000 : 0;
    $discount = $data['discount_total'] ?? 0;
    $total = $data['labor_total'] + $data['parts_total'] + $pickupFee - $discount;
    $cashier = User::where('email', session('user_email'))->first();
    Invoice::create([
        'invoice_number' => 'INV-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)),
        'service_booking_id' => $booking->id,
        'cashier_id' => $cashier?->id,
        'labor_total' => $data['labor_total'],
        'parts_total' => $data['parts_total'],
        'pickup_delivery_fee' => $pickupFee,
        'discount_total' => $discount,
        'grand_total' => $total,
        'status' => 'unpaid',
        'issued_at' => now(),
    ]);

    return back()->with('success', 'Invoice berhasil dibuat.');
})->name('invoices.store');

Route::post('/invoices/{invoice}/payments', function (Request $request, Invoice $invoice) {
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    $data = $request->validate(['method' => ['required', 'in:cash,transfer,qris,dp,installment,cod'], 'amount' => ['required', 'numeric', 'min:1'], 'reference_number' => ['nullable', 'string', 'max:100']]);
    abort_if($invoice->paid_total + $data['amount'] > $invoice->grand_total, 422, 'Nominal melebihi total invoice.');
    $cashier = User::where('email', session('user_email'))->first();
    Payment::create(['invoice_id' => $invoice->id, 'received_by' => $cashier?->id, 'method' => $data['method'], 'amount' => $data['amount'], 'reference_number' => $data['reference_number'] ?? null, 'paid_at' => now()]);
    $paidTotal = $invoice->payments()->sum('amount');
    $invoice->update(['paid_total' => $paidTotal, 'status' => $paidTotal >= $invoice->grand_total ? 'paid' : 'partial']);

    return back()->with('success', 'Pembayaran berhasil dicatat.');
})->name('payments.store');

Route::post('/customer/invoices/{invoice}/payments', function (Request $request, Invoice $invoice) {
    abort_unless(session('account_role', session('role')) === 'customer', 403);
    abort_unless($invoice->booking->user?->email === session('user_email'), 403);
    $data = $request->validate(['method' => ['required', 'in:transfer,qris'], 'amount' => ['required', 'numeric', 'min:1'], 'reference_number' => ['nullable', 'string', 'max:100']]);
    abort_if($invoice->paid_total + $data['amount'] > $invoice->grand_total, 422, 'Nominal melebihi total invoice.');
    Payment::create(['invoice_id' => $invoice->id, 'method' => $data['method'], 'amount' => $data['amount'], 'reference_number' => $data['reference_number'] ?? null, 'paid_at' => now()]);
    $paidTotal = $invoice->payments()->sum('amount');
    $invoice->update(['paid_total' => $paidTotal, 'status' => $paidTotal >= $invoice->grand_total ? 'paid' : 'partial']);

    return back()->with('success', 'Pembayaran aplikasi berhasil dicatat.');
})->name('customer.payments.store');

Route::post('/workflow', function (Request $request) { abort_unless(session('role'), 403); $data = $request->validate(['action' => ['required', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:500']]); session()->push('activities', ['action' => $data['action'], 'note' => $data['note'], 'at' => now()->format('H:i')]); return back()->with('success', $data['action'].' berhasil disimpan.'); })->name('workflow.store');
Route::post('/dashboard/role', function (Request $request) {
    abort_unless(session('is_manager', false) || session('account_role') === 'manager', 403);
    $role = $request->validate(['role' => ['required', 'in:manager,cashier,mechanic,customer']])['role'];
    session(['preview_role' => $role]);

    return redirect()->route('dashboard')->with('success', "Pratinjau role {$role} aktif. Akun utama tetap Manager.");
})->name('dashboard.role');
Route::post('/logout', function (Request $request) { $request->session()->invalidate(); $request->session()->regenerateToken(); return redirect()->route('login'); })->name('logout');
