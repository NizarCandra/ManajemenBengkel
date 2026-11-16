<?php

use App\Mail\ResetPasswordLink;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InventoryMovement;
use App\Models\Payment;
use App\Models\ServiceCatalog;
use App\Models\ServiceAssignment;
use App\Models\ServiceBooking;
use App\Models\ServiceProgress;
use App\Models\SparePart;
use App\Models\User;
use App\Models\WorkshopNotification;
use App\Models\WorkshopPricingRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

$sections = [
    'manager' => ['dashboard', 'inventory', 'accounts', 'pricing', 'notifications'],
    'cashier' => ['dashboard', 'booking', 'assignment', 'invoice', 'payments', 'transactions', 'reports', 'receipt', 'notifications'],
    'mechanic' => ['dashboard', 'jobs', 'pickup', 'service', 'delivery', 'notifications'],
    'customer' => ['dashboard', 'booking', 'tracking', 'invoice', 'history', 'notifications'],
];

$bookingAvailableFrom = function (): \Carbon\Carbon {
    return now()->addHours(2);
};

$availableServiceSlots = function (string $date) use ($bookingAvailableFrom): array {
    $capacity = max(1, (int) config('workshop.service_slot_capacity', 1));
    $bookingAvailableFrom = $bookingAvailableFrom();
    $bookedByTime = ServiceBooking::query()
        ->whereDate('service_date', $date)
        ->selectRaw('service_time, COUNT(*) as total')
        ->groupBy('service_time')
        ->pluck('total', 'service_time');

    return collect(config('workshop.service_slots', []))
        ->map(function (string $time) use ($bookedByTime, $capacity, $date, $bookingAvailableFrom) {
            $booked = (int) ($bookedByTime[$time] ?? $bookedByTime[$time.':00'] ?? 0);
            $noticeMet = \Carbon\Carbon::parse($date.' '.$time)->gte($bookingAvailableFrom);

            return [
                'value' => $time,
                'label' => $time.' WIB',
                'remaining' => max(0, $capacity - $booked),
                'available' => $noticeMet && $booked < $capacity,
                'notice_met' => $noticeMet,
            ];
        })
        ->values()
        ->all();
};

$assertServiceSlotAvailable = function (string $date, string $time) use ($availableServiceSlots): void {
    $slot = collect($availableServiceSlots($date))->firstWhere('value', $time);
    if (! $slot) {
        throw ValidationException::withMessages(['time' => 'Pilih jam servis dari slot yang tersedia.']);
    }
    if (! $slot['notice_met']) {
        throw ValidationException::withMessages(['time' => 'Booking harus dibuat minimal 2 jam sebelum jadwal servis.']);
    }
    if (! $slot['available']) {
        throw ValidationException::withMessages(['time' => 'Slot jam servis ini sudah penuh. Silakan pilih jam lain.']);
    }
};

$assertPickupBeforeService = function (array $data): void {
    if (($data['pickup'] ?? $data['pickup_type'] ?? 'self') !== 'pickup' || empty($data['pickup_time'])) {
        return;
    }

    $serviceDate = $data['date'] ?? $data['service_date'];
    $serviceTime = $data['time'] ?? $data['service_time'];
    if (\Carbon\Carbon::parse($serviceDate.' '.$data['pickup_time'])->gte(\Carbon\Carbon::parse($serviceDate.' '.$serviceTime))) {
        throw ValidationException::withMessages(['pickup_time' => 'Jam jemput harus lebih awal dari jadwal servis yang dipilih.']);
    }
};

$assignmentScheduleFromBooking = function (ServiceBooking $booking): array {
    $serviceAt = \Carbon\Carbon::parse($booking->service_date.' '.$booking->service_time);
    $pickupAt = $booking->pickup_type === 'pickup' && $booking->pickup_time
        ? \Carbon\Carbon::parse($booking->service_date.' '.$booking->pickup_time)
        : null;

    return [
        'pickup_scheduled_at' => $pickupAt,
        'service_scheduled_at' => $serviceAt,
        'delivery_scheduled_at' => null,
    ];
};

// Vehicle release is driven by a paid invoice. Mekanik only sees the next
// operational task and never has to decide whether payment is sufficient.
$releaseVehicleAfterPayment = function (Invoice $invoice): void {
    if ($invoice->status !== 'paid') {
        return;
    }

    $invoice->loadMissing('booking.assignment.mechanic');
    $booking = $invoice->booking;
    if (! $booking || $booking->status !== 'Sudah selesai') {
        return;
    }

    if ($booking->pickup_type !== 'pickup') {
        $booking->update(['status' => 'Siap diambil customer']);
        ServiceProgress::create([
            'service_booking_id' => $booking->id,
            'status' => 'Siap diambil customer',
            'note' => 'Invoice lunas. Kendaraan siap diambil Customer.',
            'progress_percent' => 100,
        ]);
        return;
    }

    $assignment = $booking->assignment;
    if (! $assignment) {
        return;
    }

    $deliveryAt = $assignment->delivery_scheduled_at ?? now();
    $assignment->update([
        'status' => 'Menunggu mekanik antar',
        'delivery_scheduled_at' => $deliveryAt,
    ]);
    $booking->update(['status' => 'Menunggu mekanik antar']);
    ServiceProgress::create([
        'service_booking_id' => $booking->id,
        'status' => 'Menunggu mekanik antar',
        'note' => 'Invoice lunas. Kendaraan siap diantar ke Customer.',
        'progress_percent' => 100,
    ]);
    WorkshopNotification::create([
        'user_id' => $assignment->mechanic_id,
        'type' => 'delivery_ready',
        'title' => 'Pembayaran lunas, kendaraan siap diantar',
        'body' => $booking->booking_code.' · Jadwal antar '.\Carbon\Carbon::parse($deliveryAt)->translatedFormat('d M, H:i'),
    ]);
};

$notifyManagersAboutLowStock = function (SparePart $part): void {
    if ($part->stock > $part->minimum_stock) return;

    User::whereIn('role', ['manager', 'owner'])->get()->each(fn (User $manager) => WorkshopNotification::create([
        'user_id' => $manager->id,
        'type' => 'low_stock',
        'title' => 'Stok sparepart menipis',
        'body' => $part->name.' tersisa '.$part->stock.' '.$part->unit.' (minimum '.$part->minimum_stock.'). Segera restok.',
    ]));
};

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
        abort_unless($sessionUser->is_active, 403, 'Akun ini sedang diblokir. Hubungi Manager bengkel.');
        $accountRole = $sessionUser->role === 'owner' ? 'manager' : $sessionUser->role;
        session([
            'role' => $accountRole,
            'account_role' => $accountRole,
            'user_id' => $sessionUser->id,
            'user_name' => $sessionUser->name,
            'user_email' => $sessionUser->email,
        ]);
    }

    $accountRole ??= session('role');
    $canPreview = $accountRole === 'manager';
    $previewRole = session('preview_role');
    $workspaceRole = $canPreview && in_array($previewRole, ['manager', 'cashier', 'mechanic', 'customer'], true)
        ? $previewRole
        : $accountRole;

    return compact('accountRole', 'canPreview', 'workspaceRole');
};

$assertActiveWorkspaceUser = function (): User {
    $user = session('user_id')
        ? User::find(session('user_id'))
        : (session('user_email') ? User::where('email', session('user_email'))->first() : null);
    abort_unless($user && $user->is_active, 403, 'Akun ini tidak aktif.');

    return $user;
};

$accountHasOperationalHistory = function (User $user): bool {
    return ServiceBooking::where('user_id', $user->id)->exists()
        || ServiceAssignment::where('mechanic_id', $user->id)->exists()
        || ServiceProgress::where('updated_by', $user->id)->exists()
        || Invoice::where('cashier_id', $user->id)->exists()
        || Payment::where('received_by', $user->id)->exists()
        || InventoryMovement::where('created_by', $user->id)->exists()
        || \Illuminate\Support\Facades\DB::table('handover_records')->where('mechanic_id', $user->id)->exists();
};

$liveDataVersion = function (): string {
    $versions = [
        'bookings' => ServiceBooking::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'assignments' => ServiceAssignment::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'progresses' => ServiceProgress::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'invoices' => Invoice::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'payments' => Payment::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'spare_parts' => SparePart::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'inventory_movements' => InventoryMovement::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'notifications' => WorkshopNotification::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'users' => User::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
    ];

    return hash('sha256', json_encode($versions));
};

$workspace = function (string $section) use ($workspaceContext, $liveDataVersion, $accountHasOperationalHistory) {
    ['accountRole' => $accountRole, 'canPreview' => $canPreview, 'workspaceRole' => $workspaceRole] = $workspaceContext();
    $currentUser = session('user_email')
        ? User::where('email', session('user_email'))->first()
        : (session('user_id') ? User::find(session('user_id')) : null);
    $isRolePreview = $canPreview && $workspaceRole !== $accountRole;
    $customerIds = $currentUser?->role === 'customer'
        ? [$currentUser->id]
        : ($isRolePreview && $workspaceRole === 'customer' ? User::where('role', 'customer')->pluck('id')->all() : []);
    $customerBookings = $customerIds
        ? ServiceBooking::query()->with(['vehicle', 'assignment.mechanic', 'invoice'])->whereIn('user_id', $customerIds)->latest()->get()
        : collect();
    $booking = $customerIds
        ? ServiceBooking::query()->with(['assignment.mechanic', 'progresses.updater', 'invoice.payments'])->whereIn('user_id', $customerIds)->latest()->first()
        : null;

    $bookings = ServiceBooking::query()
        ->with(['user', 'serviceCatalog.sparePart', 'assignment.mechanic', 'invoice'])
        ->latest()
        ->get();
    $mechanics = User::query()->where('role', 'mechanic')->orderBy('name')->get();
    $invoices = Invoice::query()->with(['booking.user', 'payments'])->latest()->get();
    $spareParts = SparePart::query()->orderBy('stock')->get();
    $serviceCatalogs = ServiceCatalog::query()->with('sparePart')->orderBy('name')->get();
    $pricingRule = WorkshopPricingRule::query()->where('is_active', true)->latest()->first()
        ?? new WorkshopPricingRule(['pickup_delivery_fee' => 30000, 'discount_type' => 'none', 'discount_value' => 0]);
    $inventoryMovements = InventoryMovement::query()->with(['sparePart', 'creator'])->latest()->take(20)->get();
    $customers = User::query()->where('role', 'customer')->orderBy('name')->get();
    $accountSearch = trim((string) request()->query('q', ''));
    $accountTotals = User::query()
        ->selectRaw('COUNT(*) as total, SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active, SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as blocked')
        ->first();
    $accountsQuery = User::query()->orderBy('role')->orderBy('name');
    if ($accountSearch !== '') {
        $accountsQuery->where(function ($query) use ($accountSearch) {
            $query->where('name', 'like', '%'.$accountSearch.'%')
                ->orWhere('email', 'like', '%'.$accountSearch.'%')
                ->orWhere('role', 'like', '%'.$accountSearch.'%');
        });
    }
    $accounts = $workspaceRole === 'manager' && $section === 'accounts'
        ? $accountsQuery->paginate(10)->withQueryString()
        : collect();
    $accountDeleteProtectedIds = $accounts instanceof \Illuminate\Pagination\LengthAwarePaginator
        ? $accounts->getCollection()->filter(fn (User $account) => $accountHasOperationalHistory($account))->modelKeys()
        : [];

    $assignments = $currentUser?->role === 'mechanic'
        ? ServiceAssignment::query()->with('booking.user')->where('mechanic_id', $currentUser->id)->latest()->get()
        : ServiceAssignment::query()->with('booking.user', 'mechanic')->latest()->get();
    $notificationUserIds = $isRolePreview
        ? User::query()->where('role', $workspaceRole === 'manager' ? 'owner' : $workspaceRole)->pluck('id')->all()
        : ($currentUser ? [$currentUser->id] : []);
    if ($isRolePreview && $workspaceRole === 'manager') {
        $notificationUserIds = array_merge($notificationUserIds, User::where('role', 'manager')->pluck('id')->all());
    }
    if ($section === 'notifications' && ! $isRolePreview && $currentUser) {
        WorkshopNotification::where('user_id', $currentUser->id)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_at' => now()]);
    }
    $notifications = $notificationUserIds
        ? WorkshopNotification::whereIn('user_id', $notificationUserIds)->latest()->take(50)->get()
        : collect();

    $viewSection = $section === 'inventory' ? 'data' : $section;

    return view('layouts.operations', [
        'section' => $section,
        'viewSection' => $viewSection,
        'liveVersion' => $liveDataVersion(),
        'latestBooking' => $booking,
        'hasRealBooking' => $booking !== null,
        'pickup' => ($booking?->pickup_type ?? 'pickup') === 'pickup',
        'workspaceRole' => $workspaceRole,
        'accountRole' => $accountRole,
        'canPreview' => $canPreview,
        'isRolePreview' => $isRolePreview,
        'bookings' => $bookings,
        'mechanics' => $mechanics,
        'assignments' => $assignments,
        'notifications' => $notifications,
        'invoices' => $invoices,
        'spareParts' => $spareParts,
        'serviceCatalogs' => $serviceCatalogs,
        'pricingRule' => $pricingRule,
        'inventoryMovements' => $inventoryMovements,
        'customers' => $customers,
        'accounts' => $accounts,
        'accountSearch' => $accountSearch,
        'accountTotals' => $accountTotals,
        'accountDeleteProtectedIds' => $accountDeleteProtectedIds,
        'customerBookings' => $customerBookings,
    ]);
};

Route::get('/', fn () => view('landing'))->name('landing');
Route::get('/login', function (Request $request) {
    if (session('role')) return redirect()->route('dashboard');

    $loginAccess = $request->query('akses');
    $loginAccess = in_array($loginAccess, ['customer', 'staff'], true) ? $loginAccess : null;
    if ($loginAccess) {
        session(['login_access' => $loginAccess]);
    } else {
        session()->forget('login_access');
    }

    return view('login', compact('loginAccess'));
})->name('login');
Route::post('/login', function (Request $request) {
    $data = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required'],
        'access' => ['nullable', Rule::in(['customer', 'staff'])],
    ]);
    $user = User::where('email', strtolower($data['email']))->first();
    if (! $user || ! Hash::check($data['password'], $user->password)) return back()->withErrors(['email' => 'Akun atau password belum sesuai.'])->withInput();
    if (! $user->is_active) return back()->withErrors(['email' => 'Akun ini diblokir. Hubungi Manager bengkel.'])->withInput();

    $workspaceRole = $user->role === 'owner' ? 'manager' : $user->role;
    $loginAccess = $data['access'] ?? session('login_access');
    if ($loginAccess === 'customer' && $workspaceRole !== 'customer') {
        return back()->withErrors(['email' => 'Akun petugas harus masuk melalui tombol Petugas.'])->withInput();
    }
    if ($loginAccess === 'staff' && ! in_array($workspaceRole, ['manager', 'cashier', 'mechanic'], true)) {
        return back()->withErrors(['email' => 'Akun customer harus masuk melalui tombol Customer.'])->withInput();
    }

    session([
        'role' => $workspaceRole,
        'account_role' => $workspaceRole,
        'user_id' => $user->id,
        'user_name' => $user->name,
        'user_email' => $user->email,
    ]);
    session()->forget('login_access');
    return redirect()->route('dashboard');
})->name('login.store');

Route::get('/register', fn () => session('role') ? redirect()->route('dashboard') : view('register'))->name('register');
Route::post('/register', function (Request $request) {
    $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'], 'password' => ['required', 'min:6', 'confirmed']]);
    $user = User::create(['name' => $data['name'], 'email' => strtolower($data['email']), 'role' => 'customer', 'is_active' => true, 'password' => $data['password']]);
    session(['role' => $user->role, 'account_role' => $user->role, 'user_id' => $user->id, 'user_name' => $user->name, 'user_email' => $user->email]);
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

Route::get('/workspace/live/{section}', function (string $section) use ($sections, $workspaceContext, $liveDataVersion) {
    if (! session('role')) {
        return response()->json(['message' => 'Silakan masuk kembali.'], 401);
    }
    ['workspaceRole' => $workspaceRole] = $workspaceContext();
    abort_unless(in_array($section, $sections[$workspaceRole] ?? [], true), 404);

    return response()->json(['version' => $liveDataVersion(), 'checked_at' => now()->toIso8601String()]);
})->name('workspace.live');

Route::get('/booking-slots', function (Request $request) use ($availableServiceSlots) {
    $data = $request->validate(['date' => ['required', 'date', 'after_or_equal:today']]);

    return response()->json([
        'date' => $data['date'],
        'capacity' => max(1, (int) config('workshop.service_slot_capacity', 1)),
        'slots' => $availableServiceSlots($data['date']),
    ]);
})->name('booking.slots');

Route::get('/booking-online', function () {
    $serviceCatalogs = ServiceCatalog::query()->with('sparePart')->where('is_active', true)->orderBy('name')->get();

    return view('booking-online', compact('serviceCatalogs'));
})->name('booking.online');
Route::get('/booking', function () {
    $serviceCatalogs = ServiceCatalog::query()->with('sparePart')->where('is_active', true)->orderBy('name')->get();

    return view('booking-online', compact('serviceCatalogs'));
})->name('booking.public');
Route::get('/cek-booking', fn () => view('booking-check', ['booking' => null, 'checked' => false]))->name('booking.check');
Route::post('/cek-booking', function (Request $request) {
    $data = $request->validate([
        'booking_code' => ['required', 'string', 'max:30'],
        'contact' => ['required', 'string', 'max:255'],
    ]);
    $contact = trim($data['contact']);
    $booking = ServiceBooking::query()
        ->with(['assignment.mechanic', 'invoice'])
        ->where('booking_code', Str::upper(trim($data['booking_code'])))
        ->where(function ($query) use ($contact) {
            $query->where('customer_phone', $contact)
                ->orWhere('customer_email', $contact)
                ->orWhereHas('user', fn ($user) => $user->where('email', $contact));
        })
        ->first();

    if (! $booking) {
        return back()->withInput()->withErrors(['booking_code' => 'Kode booking atau kontak tidak ditemukan. Periksa kembali data Anda.']);
    }

    return view('booking-check', compact('booking') + ['checked' => true]);
})->name('booking.check.submit');
Route::get('/booking-online/{booking:booking_code}', function (ServiceBooking $booking) {
    return view('booking-guest-status', compact('booking'));
})->middleware('signed')->name('booking.guest-status');

Route::post('/booking', function (Request $request) use ($assertServiceSlotAvailable, $assertPickupBeforeService) {
    $user = User::where('email', session('user_email'))->first();
    if ($user && $user->role !== 'customer') {
        return redirect()->route('dashboard')->with('status', 'Akses booking hanya untuk akun customer.');
    }

    $data = $request->validate([
        'customer_name' => [$user ? 'nullable' : 'required', 'string', 'max:100'],
        'customer_phone' => [$user ? 'nullable' : 'required', 'string', 'max:30'],
        'customer_email' => ['nullable', 'email', 'max:255'],
        'date' => ['required', 'date', 'after_or_equal:today'],
        'time' => ['required', 'date_format:H:i'],
        'service_catalog_id' => ['nullable', 'exists:service_catalogs,id'],
        'complaint' => ['required', 'string', 'min:5', 'max:1000'],
        'pickup' => ['required', 'in:self,pickup'],
        'address' => ['nullable', 'required_if:pickup,pickup', 'string', 'max:1000'],
        'pickup_time' => ['nullable', 'required_if:pickup,pickup', 'date_format:H:i'],
        'note' => ['nullable', 'max:500'],
        'complaint_photo' => ['nullable', 'image', 'max:4096'],
    ]);
    $serviceCatalog = ! empty($data['service_catalog_id'])
        ? ServiceCatalog::with('sparePart')->whereKey($data['service_catalog_id'])->where('is_active', true)->firstOrFail()
        : null;
    if ($serviceCatalog?->spare_part_id && (! $serviceCatalog->sparePart || $serviceCatalog->sparePart->stock < $serviceCatalog->spare_part_quantity)) {
        throw ValidationException::withMessages(['service_catalog_id' => 'Sparepart untuk layanan ini sedang tidak tersedia. Pilih layanan lain.']);
    }
    $assertServiceSlotAvailable($data['date'], $data['time']);
    $assertPickupBeforeService($data);
    $booking = ServiceBooking::create([
        'booking_code' => 'BK-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)),
        'booking_source' => 'online',
        'user_id' => $user?->id,
        'customer_name' => $data['customer_name'] ?? $user?->name,
        'customer_phone' => $data['customer_phone'] ?? null,
        'customer_email' => $data['customer_email'] ?? $user?->email,
        'service_catalog_id' => $serviceCatalog?->id,
        'service_date' => $data['date'],
        'service_time' => $data['time'],
        'service' => $serviceCatalog?->name ?? ($data['service'] ?? 'Servis sesuai keluhan'),
        'complaint' => $data['complaint'],
        'pickup_type' => $data['pickup'],
        'pickup_address' => $data['address'] ?? null,
        'pickup_time' => $data['pickup_time'] ?? null,
        'note' => $data['note'] ?? null,
        'status' => 'Menunggu persetujuan kasir',
        'complaint_photo_path' => $request->hasFile('complaint_photo') ? $request->file('complaint_photo')->store('complaints', 'public') : null,
    ]);
    User::where('role', 'cashier')->get()->each(fn (User $cashier) => WorkshopNotification::create([
        'user_id' => $cashier->id,
        'type' => 'new_booking',
        'title' => 'Booking customer baru',
        'body' => $booking->booking_code.' dari '.$booking->customer_display_name,
    ]));
    if (! $user) {
        return redirect()->to(URL::temporarySignedRoute('booking.guest-status', now()->addDays(30), ['booking' => $booking->booking_code]))
            ->with('success', "Booking {$booking->booking_code} terkirim ke Kasir. Simpan kode booking untuk mengecek status.");
    }

    return redirect()->route('workspace.section', 'tracking')->with('success', "Booking {$booking->booking_code} menunggu persetujuan Kasir.");
})->name('booking.store');

Route::post('/cashier/bookings/offline', function (Request $request) use ($assertActiveWorkspaceUser, $assertServiceSlotAvailable, $assertPickupBeforeService) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    $data = $request->validate([
        'customer_name' => ['required', 'string', 'max:100'],
        'customer_phone' => ['required', 'string', 'max:30'],
        'customer_email' => ['nullable', 'email', 'max:255'],
        'service_date' => ['required', 'date'],
        'service_time' => ['required', 'date_format:H:i'],
        'service_catalog_id' => ['nullable', 'exists:service_catalogs,id'],
        'complaint' => ['required', 'string', 'min:5', 'max:1000'],
        'pickup_type' => ['required', Rule::in(['self', 'pickup'])],
        'pickup_address' => ['nullable', 'required_if:pickup_type,pickup', 'string', 'max:1000'],
        'pickup_time' => ['nullable', 'required_if:pickup_type,pickup', 'date_format:H:i'],
    ]);
    $serviceCatalog = ! empty($data['service_catalog_id'])
        ? ServiceCatalog::with('sparePart')->whereKey($data['service_catalog_id'])->where('is_active', true)->firstOrFail()
        : null;
    if ($serviceCatalog?->spare_part_id && (! $serviceCatalog->sparePart || $serviceCatalog->sparePart->stock < $serviceCatalog->spare_part_quantity)) {
        throw ValidationException::withMessages(['service_catalog_id' => 'Sparepart untuk layanan ini sedang tidak tersedia.']);
    }
    $assertServiceSlotAvailable($data['service_date'], $data['service_time']);
    $assertPickupBeforeService($data);
    $cashier = User::where('email', session('user_email'))->first();
    $booking = ServiceBooking::create([
        'booking_code' => 'BK-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)),
        'booking_source' => 'offline',
        'user_id' => null,
        'customer_name' => $data['customer_name'],
        'customer_phone' => $data['customer_phone'],
        'customer_email' => $data['customer_email'] ?? null,
        'service_catalog_id' => $serviceCatalog?->id,
        'service_date' => $data['service_date'],
        'service_time' => $data['service_time'],
        'service' => $serviceCatalog?->name ?? 'Servis sesuai keluhan',
        'complaint' => $data['complaint'],
        'pickup_type' => $data['pickup_type'],
        'pickup_address' => $data['pickup_address'] ?? null,
        'pickup_time' => $data['pickup_time'] ?? null,
        'status' => 'Menunggu penugasan mekanik',
    ]);
    ServiceProgress::create(['service_booking_id' => $booking->id, 'updated_by' => $cashier?->id, 'status' => $booking->status, 'note' => 'Booking offline dicatat dan disetujui Kasir.', 'progress_percent' => 0]);
    return back()->with('success', "Booking offline {$booking->booking_code} dibuat dan disetujui.");
})->name('cashier.bookings.offline');

Route::post('/cashier/bookings/{booking}/approve', function (ServiceBooking $booking) use ($assertActiveWorkspaceUser, $assignmentScheduleFromBooking) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    abort_unless($booking->booking_source === 'online' && in_array($booking->status, ['Menunggu persetujuan kasir', 'Menunggu konfirmasi bengkel'], true), 404);
    $data = request()->validate(['mechanic_id' => ['nullable', 'exists:users,id']]);
    $booking->update(['status' => 'Menunggu penugasan mekanik']);
    $cashierId = User::where('email', session('user_email'))->value('id');
    ServiceProgress::create(['service_booking_id' => $booking->id, 'updated_by' => $cashierId, 'status' => $booking->status, 'note' => 'Booking disetujui Kasir; data dan pilihan layanan Customer dipertahankan.', 'progress_percent' => 0]);
    if ($booking->user_id) {
        WorkshopNotification::create(['user_id' => $booking->user_id, 'type' => 'booking_approved', 'title' => 'Booking disetujui Kasir', 'body' => $booking->booking_code.' · '.($booking->pickup_type === 'pickup' ? 'Antar jemput' : 'Datang sendiri')]);
    }
    if (! empty($data['mechanic_id'])) {
        $mechanic = User::whereKey($data['mechanic_id'])->where('role', 'mechanic')->firstOrFail();
        ServiceAssignment::create(array_merge([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
        ], $assignmentScheduleFromBooking($booking)));
        $status = $booking->pickup_type === 'pickup' ? 'Menunggu mekanik jemput' : 'Menunggu servis';
        $booking->update(['status' => $status]);
        ServiceProgress::create(['service_booking_id' => $booking->id, 'updated_by' => $cashierId, 'status' => $status, 'note' => 'Ditugaskan Kasir ke '.$mechanic->name, 'progress_percent' => 0]);
        WorkshopNotification::create(['user_id' => $mechanic->id, 'type' => 'job_assigned', 'title' => 'Penugasan baru dari Kasir', 'body' => $booking->booking_code.' · '.$booking->customer_display_name]);

        return redirect()->route('workspace.section', 'assignment')->with('success', "Booking {$booking->booking_code} disetujui dan ditugaskan ke {$mechanic->name}.");
    }

    return back()->with('success', "Booking {$booking->booking_code} disetujui; Kasir dapat memilih mekanik di menu Penugasan.");
})->name('cashier.bookings.approve');

Route::post('/assignments', function (Request $request) use ($assertActiveWorkspaceUser, $assignmentScheduleFromBooking) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    $data = $request->validate([
        'service_booking_id' => ['required', 'exists:service_bookings,id'],
        'mechanic_id' => ['required', 'exists:users,id'],
    ]);

    $booking = ServiceBooking::findOrFail($data['service_booking_id']);
    abort_unless($booking->status === 'Menunggu penugasan mekanik', 422, 'Booking harus disetujui Kasir sebelum ditugaskan.');
    $mechanic = User::whereKey($data['mechanic_id'])->where('role', 'mechanic')->firstOrFail();
    $assignment = ServiceAssignment::updateOrCreate(['service_booking_id' => $booking->id], array_merge([
        'mechanic_id' => $mechanic->id,
    ], $assignmentScheduleFromBooking($booking)));
    $status = $booking->pickup_type === 'pickup' ? 'Menunggu mekanik jemput' : 'Menunggu servis';
    $booking->update(['status' => $status]);
    ServiceProgress::create(['service_booking_id' => $booking->id, 'updated_by' => session('user_id'), 'status' => $status, 'note' => 'Ditugaskan Kasir ke '.$mechanic->name, 'progress_percent' => 0]);
    WorkshopNotification::create(['user_id' => $mechanic->id, 'type' => 'job_assigned', 'title' => 'Penugasan baru dari Kasir', 'body' => $booking->booking_code.' · '.$booking->customer_display_name]);

    return back()->with('success', "{$booking->booking_code} ditugaskan ke {$mechanic->name}; job masuk ke akun Mekanik.");
})->name('assignments.store');

Route::post('/manager/spare-parts', function (Request $request) use ($assertActiveWorkspaceUser, $notifyManagersAboutLowStock) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate([
        'sku' => ['nullable', 'string', 'max:80', 'unique:spare_parts,sku'],
        'name' => ['required', 'string', 'max:255'],
        'unit' => ['nullable', 'string', 'max:20'],
        'purchase_price' => ['nullable', 'numeric', 'min:0'],
        'selling_price' => ['required', 'numeric', 'min:0'],
        'stock' => ['required', 'integer', 'min:0'],
        'minimum_stock' => ['nullable', 'integer', 'min:0'],
    ]);
    if (empty($data['sku'])) {
        do {
            $data['sku'] = 'SP-'.now()->format('ymdHis').'-'.Str::upper(Str::random(3));
        } while (SparePart::where('sku', $data['sku'])->exists());
    }
    $data['unit'] = $data['unit'] ?? 'pcs';
    $data['purchase_price'] = $data['purchase_price'] ?? 0;
    $data['minimum_stock'] = $data['minimum_stock'] ?? 1;
    $part = SparePart::create($data);
    if ($part->stock > 0) {
        InventoryMovement::create(['spare_part_id' => $part->id, 'created_by' => session('user_id'), 'type' => 'stock_in', 'quantity' => $part->stock, 'note' => 'Stok awal sparepart.']);
    }
    $notifyManagersAboutLowStock($part);

    return back()->with('success', 'Sparepart berhasil ditambahkan ke inventaris.');
})->name('manager.spare-parts.store');

Route::post('/manager/service-catalogs', function (Request $request) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate([
        'code' => ['nullable', 'string', 'max:40', 'unique:service_catalogs,code'],
        'name' => ['required', 'string', 'max:255'],
        'labor_price' => ['required', 'numeric', 'min:0'],
        'spare_part_id' => ['nullable', 'exists:spare_parts,id'],
        'spare_part_quantity' => ['nullable', 'integer', 'min:0'],
    ]);
    if (empty($data['code'])) {
        $baseCode = Str::upper(Str::slug($data['name'], '-')) ?: 'JASA';
        $baseCode = Str::limit($baseCode, 34, '');
        $data['code'] = $baseCode;
        $sequence = 2;
        while (ServiceCatalog::where('code', $data['code'])->exists()) {
            $data['code'] = Str::limit($baseCode, 34 - strlen((string) $sequence), '').'-'.$sequence++;
        }
    }
    if (! empty($data['spare_part_id'])) {
        $part = SparePart::findOrFail($data['spare_part_id']);
        if ($part->stock < ($data['spare_part_quantity'] ?? 0)) {
            throw ValidationException::withMessages(['spare_part_quantity' => 'Stok sparepart belum mencukupi untuk paket layanan ini.']);
        }
    }
    ServiceCatalog::create(array_merge($data, ['spare_part_quantity' => $data['spare_part_quantity'] ?? 0, 'is_active' => true]));

    return back()->with('success', 'Layanan dan harga berhasil ditetapkan.');
})->name('manager.service-catalogs.store');

Route::post('/manager/service-catalogs/{serviceCatalog}/price', function (Request $request, ServiceCatalog $serviceCatalog) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate(['labor_price' => ['required', 'numeric', 'min:0']]);
    $serviceCatalog->update(['labor_price' => $data['labor_price']]);

    return back()->with('success', 'Harga jasa '.$serviceCatalog->name.' berhasil diperbarui.');
})->name('manager.service-catalogs.price');

Route::post('/manager/spare-parts/{sparePart}/price', function (Request $request, SparePart $sparePart) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate(['selling_price' => ['required', 'numeric', 'min:0']]);
    $sparePart->update(['selling_price' => $data['selling_price']]);

    return back()->with('success', 'Harga jual '.$sparePart->name.' berhasil diperbarui.');
})->name('manager.spare-parts.price');

Route::post('/manager/pricing-rule', function (Request $request) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate([
        'pickup_delivery_fee' => ['required', 'numeric', 'min:0'],
        'discount_type' => ['required', Rule::in(['none', 'percent', 'fixed'])],
        'discount_value' => ['nullable', 'numeric', 'min:0'],
    ]);
    if ($data['discount_type'] === 'percent' && ($data['discount_value'] ?? 0) > 100) {
        throw ValidationException::withMessages(['discount_value' => 'Diskon persen maksimal 100%.']);
    }
    WorkshopPricingRule::query()->where('is_active', true)->update(['is_active' => false]);
    WorkshopPricingRule::create(array_merge($data, ['discount_value' => $data['discount_value'] ?? 0, 'is_active' => true]));

    return back()->with('success', 'Aturan biaya antar jemput dan diskon berhasil diterapkan.');
})->name('manager.pricing-rule.store');

Route::post('/manager/spare-parts/{sparePart}/stock', function (Request $request, SparePart $sparePart) use ($assertActiveWorkspaceUser, $notifyManagersAboutLowStock) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate([
        'direction' => ['required', Rule::in(['in', 'out'])],
        'quantity' => ['required', 'integer', 'min:1'],
        'note' => ['nullable', 'string', 'max:255'],
    ]);
    $stockBecameLow = \Illuminate\Support\Facades\DB::transaction(function () use ($sparePart, $data) {
        $quantityChange = $data['direction'] === 'in' ? $data['quantity'] : -$data['quantity'];
        $lockedPart = SparePart::whereKey($sparePart->id)->lockForUpdate()->firstOrFail();
        $wasLow = $lockedPart->stock <= $lockedPart->minimum_stock;
        if ($lockedPart->stock + $quantityChange < 0) {
            throw ValidationException::withMessages(['quantity' => 'Stok tidak mencukupi untuk pengeluaran ini.']);
        }
        $lockedPart->increment('stock', $quantityChange);
        InventoryMovement::create([
            'spare_part_id' => $lockedPart->id,
            'created_by' => session('user_id'),
            'type' => $data['direction'] === 'in' ? 'stock_in' : 'stock_out',
            'quantity' => $data['quantity'],
            'note' => $data['note'] ?? null,
        ]);
        return ! $wasLow && $lockedPart->fresh()->stock <= $lockedPart->minimum_stock;
    });
    if ($stockBecameLow) $notifyManagersAboutLowStock($sparePart->fresh());

    return back()->with('success', 'Mutasi stok berhasil dicatat.');
})->name('manager.spare-parts.stock');

Route::post('/manager/accounts/{user}/status', function (Request $request, User $user) use ($assertActiveWorkspaceUser) {
    $manager = $assertActiveWorkspaceUser();
    abort_unless($manager->role === 'manager', 403);
    $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
    $active = (bool) $active;
    if ($user->id === $manager->id && ! $active) {
        return back()->withErrors(['account' => 'Akun Manager yang sedang digunakan tidak dapat diblokir.']);
    }
    if (in_array($user->role, ['manager', 'owner'], true) && ! $active) {
        return back()->withErrors(['account' => 'Akun Manager utama tidak dapat diblokir.']);
    }
    $user->update(['is_active' => $active]);

    return back()->with('success', $active ? 'Akun berhasil diaktifkan.' : 'Akun berhasil diblokir.');
})->name('manager.accounts.status');

Route::post('/manager/accounts/{user}/password', function (Request $request, User $user) use ($assertActiveWorkspaceUser) {
    $manager = $assertActiveWorkspaceUser();
    abort_unless($manager->role === 'manager', 403);
    $data = $request->validate(['password' => ['required', 'string', 'min:8', 'confirmed']]);
    $user->forceFill(['password' => Hash::make($data['password'])])->save();

    return back()->with('success', 'Password akun berhasil diperbarui.');
})->name('manager.accounts.password');

Route::delete('/manager/accounts/{user}', function (User $user) use ($assertActiveWorkspaceUser, $accountHasOperationalHistory) {
    $manager = $assertActiveWorkspaceUser();
    abort_unless($manager->role === 'manager', 403);
    if ($user->id === $manager->id || in_array($user->role, ['manager', 'owner'], true)) {
        return back()->withErrors(['account' => 'Akun Manager utama tidak dapat dihapus.']);
    }
    if ($accountHasOperationalHistory($user)) {
        return back()->withErrors(['account' => 'Akun memiliki riwayat operasional. Gunakan Blokir agar riwayat tetap utuh.']);
    }
    $user->delete();

    return back()->with('success', 'Akun berhasil dihapus.');
})->name('manager.accounts.delete');

Route::post('/assignments/{assignment}/status', function (Request $request, ServiceAssignment $assignment) use ($assertActiveWorkspaceUser) {
    $currentUser = $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'mechanic', 403);
    abort_unless($assignment->mechanic_id === $currentUser->id, 403);
    $data = $request->validate([
        'status' => ['required', Rule::in($assignment->booking->nextStatuses())],
        'note' => ['nullable', 'string', 'max:1000'],
        'progress_percent' => ['nullable', 'numeric', 'between:0,100'],
        'delivery_scheduled_at' => ['nullable', 'date'],
    ]);

    if ($data['status'] === 'Menunggu mekanik antar') {
        abort_unless($assignment->booking->invoice?->status === 'paid', 422, 'Pengantaran hanya dapat dimulai setelah invoice lunas.');
    }

    $assignmentUpdates = ['status' => $data['status']];
    if ($data['status'] === 'Menunggu mekanik antar') {
        $assignmentUpdates['delivery_scheduled_at'] = $data['delivery_scheduled_at'] ?? now();
    }
    $assignment->update($assignmentUpdates);
    $assignment->booking->update(['status' => $data['status']]);
    $booking = $assignment->booking;
    ServiceProgress::create([
        'service_booking_id' => $assignment->service_booking_id,
        'updated_by' => $assignment->mechanic_id,
        'status' => $data['status'],
        'note' => $data['note'] ?? null,
        'progress_percent' => $data['progress_percent'] ?? null,
    ]);
    if ($booking->user_id) {
        $serviceFinished = $data['status'] === 'Sudah selesai';
        WorkshopNotification::create([
            'user_id' => $booking->user_id,
            'type' => 'booking_progress',
            'title' => $serviceFinished ? 'Servis mobil selesai' : 'Progres servis diperbarui',
            'body' => $serviceFinished ? $booking->booking_code.' · Mobil Anda sudah selesai dikerjakan.' : $booking->booking_code.' · '.$data['status'],
        ]);
    }
    if ($data['status'] === 'Sudah selesai') {
        User::where('role', 'cashier')->get()->each(fn (User $cashier) => WorkshopNotification::create([
            'user_id' => $cashier->id,
            'type' => 'service_completed',
            'title' => 'Servis selesai, invoice dapat dibuat',
            'body' => $booking->booking_code.' · '.$booking->customer_display_name,
        ]));
    }

    return back()->with('success', 'Status kendaraan berhasil diperbarui.');
})->name('assignments.status');

Route::get('/cashier/reports/export/{format}', function (Request $request, string $format) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    abort_unless(in_array($format, ['excel', 'pdf'], true), 404);

    $data = $request->validate([
        'start' => ['nullable', 'date'],
        'end' => ['nullable', 'date', 'after_or_equal:start'],
    ]);
    $invoices = Invoice::query()
        ->with('booking')
        ->when($data['start'] ?? null, fn ($query, $start) => $query->whereDate('issued_at', '>=', $start))
        ->when($data['end'] ?? null, fn ($query, $end) => $query->whereDate('issued_at', '<=', $end))
        ->orderBy('issued_at')
        ->get();
    $period = ($data['start'] ?? 'Semua tanggal').' s.d. '.($data['end'] ?? 'hari ini');
    $rows = $invoices->map(fn (Invoice $invoice) => [
        $invoice->invoice_number,
        optional($invoice->issued_at)->format('d-m-Y H:i') ?? '-',
        $invoice->booking?->customer_display_name ?? 'Customer',
        'Rp '.number_format((float) $invoice->grand_total, 0, ',', '.'),
        'Rp '.number_format((float) $invoice->paid_total, 0, ',', '.'),
        $invoice->status === 'paid' ? 'Lunas' : 'Belum lunas',
    ]);
    $filename = 'laporan-kasir-'.now()->format('Ymd-His');

    if ($format === 'excel') {
        $escape = fn (mixed $value) => htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $xmlRows = '<Row><Cell ss:StyleID="header"><Data ss:Type="String">No. Invoice</Data></Cell><Cell ss:StyleID="header"><Data ss:Type="String">Tanggal</Data></Cell><Cell ss:StyleID="header"><Data ss:Type="String">Customer</Data></Cell><Cell ss:StyleID="header"><Data ss:Type="String">Total</Data></Cell><Cell ss:StyleID="header"><Data ss:Type="String">Dibayar</Data></Cell><Cell ss:StyleID="header"><Data ss:Type="String">Status</Data></Cell></Row>';
        foreach ($rows as $row) {
            $xmlRows .= '<Row>'.collect($row)->map(fn ($cell) => '<Cell><Data ss:Type="String">'.$escape($cell).'</Data></Cell>')->implode('').'</Row>';
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?><?mso-application progid="Excel.Sheet"?><Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet" xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"><Styles><Style ss:ID="header"><Font ss:Bold="1"/></Style></Styles><Worksheet ss:Name="Laporan Kasir"><Table><Row><Cell ss:MergeAcross="5"><Data ss:Type="String">Laporan Kasir - '.$escape($period).'</Data></Cell></Row>'.$xmlRows.'</Table></Worksheet></Workbook>';

        return response($xml, 200, [
            'Content-Type' => 'application/vnd.ms-excel; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'.xls"',
        ]);
    }

    $pdfLines = array_merge(
        ['LAPORAN KASIR', 'Periode: '.$period, ''],
        $rows->map(fn ($row) => implode(' | ', $row))->all(),
        ['', 'Total tagihan: Rp '.number_format((float) $invoices->sum('grand_total'), 0, ',', '.'), 'Total diterima: Rp '.number_format((float) $invoices->sum('paid_total'), 0, ',', '.')]
    );
    $pdfEscape = fn (string $text) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], preg_replace('/[^\x20-\x7E]/', '?', $text));
    $stream = "BT\n/F1 15 Tf\n";
    $y = 800;
    foreach ($pdfLines as $line) {
        if ($y < 45) break;
        $stream .= '1 0 0 1 40 '.$y.' Tm ('.$pdfEscape($line).") Tj\n";
        $y -= 17;
    }
    $stream .= 'ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
        '<< /Length '.strlen($stream).' >>' . "\nstream\n".$stream."\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
    $pdf .= 'trailer << /Size '.(count($objects) + 1).' /Root 1 0 R >>' . "\nstartxref\n".$xref."\n%%EOF";

    return response($pdf, 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'attachment; filename="'.$filename.'.pdf"',
    ]);
})->name('cashier.reports.export');

Route::post('/invoices', function (Request $request) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    $data = $request->validate([
        'service_booking_id' => ['required', 'exists:service_bookings,id'],
        'service_catalog_id' => ['nullable', 'exists:service_catalogs,id'],
        'labor_total' => ['nullable', 'numeric', 'min:0'],
        'parts_total' => ['nullable', 'numeric', 'min:0'],
        'discount_total' => ['nullable', 'numeric', 'min:0'],
    ]);

    $booking = ServiceBooking::with('serviceCatalog.sparePart')->findOrFail($data['service_booking_id']);
    $selectedCatalog = ! empty($data['service_catalog_id'])
        ? ServiceCatalog::with('sparePart')->whereKey($data['service_catalog_id'])->where('is_active', true)->firstOrFail()
        : null;
    abort_if($booking->invoice, 422, 'Invoice booking ini sudah dibuat.');
    abort_unless($booking->booking_source === 'offline' || in_array($booking->status, ['Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'], true), 422, 'Invoice hanya dapat dibuat setelah pekerjaan servis selesai.');
    $cashier = User::where('email', session('user_email'))->first();
    $pricingRule = WorkshopPricingRule::where('is_active', true)->latest()->first()
        ?? new WorkshopPricingRule(['pickup_delivery_fee' => 30000, 'discount_type' => 'none', 'discount_value' => 0]);
    $invoice = \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $data, $cashier, $pricingRule, $selectedCatalog) {
        $catalog = $selectedCatalog ?? $booking->serviceCatalog;
        if ($catalog && $booking->service_catalog_id !== $catalog->id) {
            $booking->update(['service_catalog_id' => $catalog->id, 'service' => $catalog->name]);
        }
        $laborTotal = $catalog ? (float) $catalog->labor_price : (float) ($data['labor_total'] ?? 0);
        $partsTotal = $catalog ? 0 : (float) ($data['parts_total'] ?? 0);
        $part = null;
        if ($catalog?->spare_part_id && $catalog->spare_part_quantity > 0) {
            $part = SparePart::whereKey($catalog->spare_part_id)->lockForUpdate()->firstOrFail();
            if ($part->stock < $catalog->spare_part_quantity) throw ValidationException::withMessages(['service_booking_id' => 'Stok sparepart tidak mencukupi untuk menerbitkan invoice.']);
            $partsTotal = $part->selling_price * $catalog->spare_part_quantity;
            $part->decrement('stock', $catalog->spare_part_quantity);
            InventoryMovement::create(['spare_part_id' => $part->id, 'created_by' => $cashier?->id, 'type' => 'stock_out', 'quantity' => $catalog->spare_part_quantity, 'note' => 'Dipakai untuk '.$booking->booking_code]);
        }
        $pickupFee = $booking->pickup_type === 'pickup' ? (float) $pricingRule->pickup_delivery_fee : 0;
        $subtotal = $laborTotal + $partsTotal + $pickupFee;
        $discount = $catalog ? $pricingRule->discountFor($subtotal) : (float) ($data['discount_total'] ?? 0);
        $invoice = Invoice::create([
        'invoice_number' => 'INV-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)),
        'service_booking_id' => $booking->id,
        'cashier_id' => $cashier?->id,
        'labor_total' => $laborTotal,
        'parts_total' => $partsTotal,
        'pickup_delivery_fee' => $pickupFee,
        'discount_total' => $discount,
        'grand_total' => max(0, $subtotal - $discount),
        'status' => 'unpaid',
        'issued_at' => now(),
        ]);
        InvoiceItem::create(['invoice_id' => $invoice->id, 'type' => 'labor', 'description' => $booking->service, 'quantity' => 1, 'unit_price' => $laborTotal, 'line_total' => $laborTotal]);
        if ($part) InvoiceItem::create(['invoice_id' => $invoice->id, 'spare_part_id' => $part->id, 'type' => 'part', 'description' => $part->name, 'quantity' => $catalog->spare_part_quantity, 'unit_price' => $part->selling_price, 'line_total' => $partsTotal]);
        if ($pickupFee > 0) InvoiceItem::create(['invoice_id' => $invoice->id, 'type' => 'delivery', 'description' => 'Antar jemput kendaraan', 'quantity' => 1, 'unit_price' => $pickupFee, 'line_total' => $pickupFee]);
        return $invoice;
    });
    if ($booking->user_id) {
        WorkshopNotification::create(['user_id' => $booking->user_id, 'type' => 'invoice_issued', 'title' => 'Invoice servis tersedia', 'body' => $booking->booking_code.' · Rp '.number_format($invoice->grand_total, 0, ',', '.')]);
    }

    return back()->with('success', 'Invoice berhasil dibuat.');
})->name('invoices.store');

Route::post('/cashier/invoices/offline', function (Request $request) use ($assertActiveWorkspaceUser) {
    $cashier = $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    $data = $request->validate([
        'customer_name' => ['required', 'string', 'max:100'],
        'customer_phone' => ['nullable', 'string', 'max:30'],
        'service_catalog_id' => ['required', 'exists:service_catalogs,id'],
        'note' => ['nullable', 'string', 'max:500'],
    ]);
    $catalog = ServiceCatalog::with('sparePart')->whereKey($data['service_catalog_id'])->where('is_active', true)->firstOrFail();
    $pricingRule = WorkshopPricingRule::where('is_active', true)->latest()->first()
        ?? new WorkshopPricingRule(['pickup_delivery_fee' => 0, 'discount_type' => 'none', 'discount_value' => 0]);

    $invoice = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $catalog, $cashier, $pricingRule) {
        $booking = ServiceBooking::create([
            'booking_code' => 'WK-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)),
            'booking_source' => 'offline',
            'customer_name' => $data['customer_name'],
            'customer_phone' => $data['customer_phone'] ?? null,
            'service_catalog_id' => $catalog->id,
            'service_date' => now()->toDateString(),
            'service_time' => now()->format('H:i'),
            'service' => $catalog->name,
            'complaint' => $data['note'] ?? 'Servis walk-in / customer datang langsung.',
            'pickup_type' => 'self',
            'status' => 'Sudah selesai',
        ]);
        $laborTotal = (float) $catalog->labor_price;
        $partsTotal = 0;
        $part = null;
        if ($catalog->spare_part_id && $catalog->spare_part_quantity > 0) {
            $part = SparePart::whereKey($catalog->spare_part_id)->lockForUpdate()->firstOrFail();
            if ($part->stock < $catalog->spare_part_quantity) {
                throw ValidationException::withMessages(['service_catalog_id' => 'Stok suku cadang tidak mencukupi untuk layanan ini.']);
            }
            $partsTotal = $part->selling_price * $catalog->spare_part_quantity;
            $part->decrement('stock', $catalog->spare_part_quantity);
            InventoryMovement::create(['spare_part_id' => $part->id, 'created_by' => $cashier->id, 'type' => 'stock_out', 'quantity' => $catalog->spare_part_quantity, 'note' => 'Dipakai untuk '.$booking->booking_code]);
        }
        $subtotal = $laborTotal + $partsTotal;
        $discount = $pricingRule->discountFor($subtotal);
        $invoice = Invoice::create([
            'invoice_number' => 'INV-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)),
            'service_booking_id' => $booking->id,
            'cashier_id' => $cashier->id,
            'labor_total' => $laborTotal,
            'parts_total' => $partsTotal,
            'pickup_delivery_fee' => 0,
            'discount_total' => $discount,
            'grand_total' => max(0, $subtotal - $discount),
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
        InvoiceItem::create(['invoice_id' => $invoice->id, 'type' => 'labor', 'description' => $catalog->name, 'quantity' => 1, 'unit_price' => $laborTotal, 'line_total' => $laborTotal]);
        if ($part) {
            InvoiceItem::create(['invoice_id' => $invoice->id, 'spare_part_id' => $part->id, 'type' => 'part', 'description' => $part->name, 'quantity' => $catalog->spare_part_quantity, 'unit_price' => $part->selling_price, 'line_total' => $partsTotal]);
        }

        return $invoice;
    });

    return redirect()->route('workspace.section', 'payments')->with('success', 'Invoice walk-in '.$invoice->invoice_number.' berhasil dibuat. Lanjutkan ke pembayaran.');
})->name('cashier.invoices.offline');

Route::post('/invoices/{invoice}/payments', function (Request $request, Invoice $invoice) use ($assertActiveWorkspaceUser, $releaseVehicleAfterPayment) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    $data = $request->validate(['method' => ['required', 'in:cash,transfer,qris,debit,credit,dp,installment'], 'amount' => ['required', 'numeric', 'min:1'], 'reference_number' => ['nullable', 'string', 'max:100']]);
    $invoice->refresh();
    $remaining = max(0, (float) $invoice->grand_total - (float) $invoice->paid_total);
    if ($invoice->status === 'paid' || $remaining <= 0) {
        return back()->with('status', 'Invoice ini sudah lunas; pembayaran tidak perlu dicatat lagi.');
    }
    if ((float) $data['amount'] > $remaining) {
        return back()->withInput()->withErrors(['amount' => 'Nominal melebihi sisa tagihan Rp '.number_format($remaining, 0, ',', '.').'.']);
    }
    $cashier = User::where('email', session('user_email'))->first();
    Payment::create(['invoice_id' => $invoice->id, 'received_by' => $cashier?->id, 'method' => $data['method'], 'amount' => $data['amount'], 'status' => 'paid', 'reference_number' => $data['reference_number'] ?? null, 'paid_at' => now()]);
    $paidTotal = $invoice->payments()->where('status', 'paid')->sum('amount');
    $invoice->update(['paid_total' => $paidTotal, 'status' => $paidTotal >= $invoice->grand_total ? 'paid' : 'partial']);
    $releaseVehicleAfterPayment($invoice->fresh());
    if ($invoice->booking->user_id) {
        WorkshopNotification::create(['user_id' => $invoice->booking->user_id, 'type' => 'payment_recorded', 'title' => 'Pembayaran berhasil dicatat', 'body' => $invoice->invoice_number.' · '.($paidTotal >= $invoice->grand_total ? 'Lunas' : 'Pembayaran sebagian')]);
    }

    return back()->with('success', 'Pembayaran berhasil dicatat.');
})->name('payments.store');

Route::post('/payments/{payment}/confirm', function (Payment $payment) use ($assertActiveWorkspaceUser, $releaseVehicleAfterPayment) {
    $cashier = $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    abort_unless($payment->status === 'pending', 422, 'Pengajuan pembayaran ini sudah diproses.');

    $invoice = $payment->invoice()->lockForUpdate()->firstOrFail();
    $remaining = max(0, (float) $invoice->grand_total - (float) $invoice->paid_total);
    if ((float) $payment->amount > $remaining) {
        return back()->withErrors(['payment' => 'Nominal pengajuan melebihi sisa tagihan. Periksa transaksi sebelum mengonfirmasi.']);
    }

    $payment->update(['status' => 'paid', 'received_by' => $cashier->id, 'paid_at' => now()]);
    $paidTotal = $invoice->payments()->where('status', 'paid')->sum('amount');
    $invoice->update(['paid_total' => $paidTotal, 'status' => $paidTotal >= $invoice->grand_total ? 'paid' : 'partial']);
    $releaseVehicleAfterPayment($invoice->fresh());
    if ($invoice->booking->user_id) {
        WorkshopNotification::create(['user_id' => $invoice->booking->user_id, 'type' => 'payment_recorded', 'title' => 'Pembayaran terverifikasi', 'body' => $invoice->invoice_number.' · '.($paidTotal >= $invoice->grand_total ? 'Lunas' : 'Pembayaran sebagian')]);
    }

    return back()->with('success', 'Pembayaran sudah diverifikasi dan dicatat.');
})->name('payments.confirm');

Route::post('/customer/invoices/{invoice}/payments', function (Request $request, Invoice $invoice) {
    $user = User::where('email', session('user_email'))->first();
    if (! $user || ! $user->is_active) {
        return redirect()->route('login')->with('status', 'Silakan masuk untuk membayar invoice.');
    }
    if ($user->role !== 'customer') {
        return redirect()->route('dashboard')->with('status', 'Akses pembayaran hanya untuk akun customer.');
    }
    if ($invoice->booking->user?->email !== session('user_email')) {
        return redirect()->route('workspace.section', 'invoice')->with('status', 'Invoice ini bukan milik akun Anda.');
    }
    $data = $request->validate(['method' => ['required', 'in:transfer,qris'], 'amount' => ['required', 'numeric', 'min:1'], 'reference_number' => ['nullable', 'string', 'max:100']]);
    $invoice->refresh();
    $remaining = max(0, (float) $invoice->grand_total - (float) $invoice->paid_total);
    if ($invoice->status === 'paid' || $remaining <= 0) {
        return back()->with('status', 'Invoice ini sudah lunas; pembayaran tidak perlu dilakukan lagi.');
    }
    if ((float) $data['amount'] > $remaining) {
        return back()->withInput()->withErrors(['amount' => 'Nominal melebihi sisa tagihan Rp '.number_format($remaining, 0, ',', '.').'.']);
    }
    if ($invoice->payments()->where('status', 'pending')->exists()) {
        return back()->with('status', 'Pengajuan pembayaran sedang menunggu verifikasi Kasir.');
    }
    Payment::create(['invoice_id' => $invoice->id, 'method' => $data['method'], 'amount' => $data['amount'], 'status' => 'pending', 'reference_number' => $data['reference_number'] ?? null]);
    User::where('role', 'cashier')->get()->each(fn (User $cashier) => WorkshopNotification::create([
        'user_id' => $cashier->id,
        'type' => 'payment_verification',
        'title' => 'Pembayaran perlu diverifikasi',
        'body' => $invoice->invoice_number.' · '.strtoupper($data['method']).' Rp '.number_format($data['amount'], 0, ',', '.'),
    ]));

    return back()->with('success', 'Pengajuan pembayaran dikirim. Invoice tetap menunggu sampai Kasir memverifikasi dana masuk.');
})->name('customer.payments.store');

Route::post('/notifications/{notification}/read', function (WorkshopNotification $notification) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    $userId = session('user_id') ?? User::where('email', session('user_email'))->value('id');
    abort_unless($userId && (int) $notification->user_id === (int) $userId, 404);
    $notification->update(['read_at' => now()]);

    return back()->with('success', 'Notifikasi ditandai sudah dibaca.');
})->name('notifications.read');

Route::post('/workflow', function (Request $request) use ($assertActiveWorkspaceUser) { $assertActiveWorkspaceUser(); $data = $request->validate(['action' => ['required', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:500']]); session()->push('activities', ['action' => $data['action'], 'note' => $data['note'], 'at' => now()->format('H:i')]); return back()->with('success', $data['action'].' berhasil disimpan.'); })->name('workflow.store');
Route::post('/dashboard/role', function (Request $request) use ($assertActiveWorkspaceUser) {
    $user = $assertActiveWorkspaceUser();
    abort_unless($user->role === 'manager', 403);
    $role = $request->validate(['role' => ['required', 'in:manager,cashier,mechanic,customer']])['role'];
    session(['preview_role' => $role]);

    return redirect()->route('dashboard')->with('success', "Tampilan {$role} dibuka untuk pemantauan. Akun utama tetap Manager.");
})->name('dashboard.role');
Route::post('/logout', function (Request $request) { $request->session()->invalidate(); $request->session()->regenerateToken(); return redirect()->route('landing'); })->name('logout');
