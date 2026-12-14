<?php

use App\Mail\ResetPasswordLink;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InventoryMovement;
use App\Models\Payment;
use App\Models\ServiceCatalog;
use App\Models\ServiceAssignment;
use App\Models\ServiceBooking;
use App\Models\ServicePartRequest;
use App\Models\ServiceWorkRequest;
use App\Models\ServiceProgress;
use App\Models\SparePart;
use App\Models\User;
use App\Models\WorkshopNotification;
use App\Models\WorkshopPricingRule;
use App\Services\MidtransSnapGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

$sections = [
    'manager' => ['dashboard', 'inventory', 'accounts', 'services', 'installation-labor', 'pricing', 'payment-settings', 'notifications'],
    'cashier' => ['dashboard', 'booking', 'assignment', 'invoice', 'payments', 'transactions', 'reports', 'receipt', 'notifications'],
    'mechanic' => ['dashboard', 'jobs', 'pickup', 'service', 'delivery', 'history', 'notifications'],
    'customer' => ['dashboard', 'booking', 'tracking', 'invoice', 'history', 'notifications'],
];

$bookingAvailableFrom = function (): \Carbon\Carbon {
    return now()->addHours(2);
};

$availableServiceSlots = function (string $date) use ($bookingAvailableFrom): array {
    $capacity = max(1, (int) config('workshop.service_slot_capacity', 1));
    $bookingAvailableFrom = $bookingAvailableFrom();
    $bookedTimes = ServiceBooking::query()
        ->whereDate('service_date', $date)
        ->pluck('service_time')
        ->all();

    return collect(config('workshop.service_slots', []))
        ->map(function (string $time) use ($bookedTimes, $capacity, $date, $bookingAvailableFrom) {
            $slotStart = \Carbon\Carbon::parse($date.' '.$time);
            $booked = collect($bookedTimes)->filter(function ($bookedTime) use ($time) {
                return substr((string) $bookedTime, 0, 5) === $time;
            })->count();
            $noticeMet = $slotStart->gte($bookingAvailableFrom);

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

$assertServiceSlotAvailable = function (string $date, string $time, string $field = 'time') use ($availableServiceSlots): void {
    $slot = collect($availableServiceSlots($date))->firstWhere('value', $time);
    if (! $slot) {
        throw ValidationException::withMessages([$field => 'Pilih jam servis dari slot yang tersedia.']);
    }
    if (! $slot['notice_met']) {
        throw ValidationException::withMessages([$field => 'Booking harus dibuat minimal 2 jam sebelum jadwal servis.']);
    }
    if (! $slot['available']) {
        throw ValidationException::withMessages([$field => 'Slot jam servis ini sudah penuh. Silakan pilih jam lain.']);
    }
};

$assertPickupBeforeService = function (array $data): void {
    if (($data['pickup'] ?? $data['pickup_type'] ?? 'self') !== 'pickup' || empty($data['pickup_time'])) {
        return;
    }

    $serviceDate = $data['date'] ?? $data['service_date'];
    $serviceTime = $data['time'] ?? $data['service_time'];
    $pickupAt = \Carbon\Carbon::parse($serviceDate.' '.$data['pickup_time']);
    $latestPickupAt = \Carbon\Carbon::parse($serviceDate.' '.$serviceTime)->subHours(2);
    if ($pickupAt->gt($latestPickupAt)) {
        throw ValidationException::withMessages(['pickup_time' => 'Jam jemput harus minimal 2 jam sebelum jadwal servis.']);
    }
};

$applyServicePartDecision = function (ServicePartRequest $partRequest, string $decision, callable $notifyLowStock): bool {
    return \Illuminate\Support\Facades\DB::transaction(function () use ($partRequest, $decision, $notifyLowStock) {
        $lockedRequest = ServicePartRequest::query()->lockForUpdate()->findOrFail($partRequest->id);
        if ($lockedRequest->status !== 'pending') {
            return false;
        }

        if ($decision === 'approve') {
            $part = SparePart::query()->lockForUpdate()->findOrFail($lockedRequest->spare_part_id);
            if ($part->stock < $lockedRequest->quantity) {
                throw ValidationException::withMessages([
                    'part_request' => "Stok {$part->name} sudah tidak mencukupi. Minta Mekanik mengajukan sparepart pengganti.",
                ]);
            }

            $wasLowStock = $part->stock <= $part->minimum_stock;
            $part->decrement('stock', $lockedRequest->quantity);
            $part->refresh();
            if (! $wasLowStock && $part->stock <= $part->minimum_stock) {
                $notifyLowStock($part);
            }
            InventoryMovement::create([
                'spare_part_id' => $part->id,
                'created_by' => $lockedRequest->mechanic_id,
                'type' => 'stock_out',
                'quantity' => $lockedRequest->quantity,
                'reference_type' => 'service_part_request',
                'reference_id' => $lockedRequest->id,
                'note' => 'Disetujui Customer untuk '.$lockedRequest->booking->booking_code,
            ]);
        }

        $lockedRequest->update([
            'status' => $decision === 'approve' ? 'approved' : 'rejected',
            'decided_at' => now(),
        ]);
        WorkshopNotification::create([
            'user_id' => $lockedRequest->mechanic_id,
            'type' => 'part_decision',
            'title' => $decision === 'approve' ? 'Sparepart disetujui Customer' : 'Sparepart ditolak Customer',
            'body' => $lockedRequest->booking->booking_code.' · '.$lockedRequest->part_name.' × '.$lockedRequest->quantity,
        ]);

        return true;
    });
};

$applyServiceWorkDecision = function (ServiceWorkRequest $workRequest, string $decision, callable $notifyLowStock): bool {
    return \Illuminate\Support\Facades\DB::transaction(function () use ($workRequest, $decision, $notifyLowStock) {
        $lockedRequest = ServiceWorkRequest::query()->lockForUpdate()->findOrFail($workRequest->id);
        if ($lockedRequest->status !== 'pending') {
            return false;
        }

        $booking = ServiceBooking::query()->lockForUpdate()->findOrFail($lockedRequest->service_booking_id);
        if ($decision === 'approve') {
            if ($booking->service_catalog_id && (int) $booking->service_catalog_id !== (int) $lockedRequest->service_catalog_id) {
                throw ValidationException::withMessages([
                    'service_request' => 'Booking sudah memiliki layanan yang dipilih. Hubungi Kasir untuk menyelesaikan perubahan ini.',
                ]);
            }

            if ($lockedRequest->spare_part_id && $lockedRequest->quantity > 0) {
                $part = SparePart::query()->lockForUpdate()->findOrFail($lockedRequest->spare_part_id);
                if ($part->stock < $lockedRequest->quantity) {
                    throw ValidationException::withMessages([
                        'service_request' => "Stok {$part->name} sudah tidak mencukupi. Minta Mekanik mengajukan layanan atau sparepart pengganti.",
                    ]);
                }

                $wasLowStock = $part->stock <= $part->minimum_stock;
                $part->decrement('stock', $lockedRequest->quantity);
                $part->refresh();
                if (! $wasLowStock && $part->stock <= $part->minimum_stock) {
                    $notifyLowStock($part);
                }
                InventoryMovement::create([
                    'spare_part_id' => $part->id,
                    'created_by' => $lockedRequest->mechanic_id,
                    'type' => 'stock_out',
                    'quantity' => $lockedRequest->quantity,
                    'reference_type' => 'service_work_request',
                    'reference_id' => $lockedRequest->id,
                    'note' => 'Layanan dan sparepart disetujui Customer untuk '.$booking->booking_code,
                ]);
            }

            $booking->update([
                'service_catalog_id' => $lockedRequest->service_catalog_id,
                'service' => $lockedRequest->service_name,
            ]);
        }

        $lockedRequest->update([
            'status' => $decision === 'approve' ? 'approved' : 'rejected',
            'decided_at' => now(),
        ]);
        WorkshopNotification::create([
            'user_id' => $lockedRequest->mechanic_id,
            'type' => 'service_decision',
            'title' => $decision === 'approve' ? 'Layanan disetujui Customer' : 'Layanan ditolak Customer',
            'body' => $booking->booking_code.' · '.$lockedRequest->service_name,
        ]);

        return true;
    });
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
        || ServicePartRequest::where('mechanic_id', $user->id)->exists()
        || ServiceWorkRequest::where('mechanic_id', $user->id)->exists()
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
        'part_requests' => ServicePartRequest::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'service_work_requests' => ServiceWorkRequest::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'invoices' => Invoice::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'payments' => Payment::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'spare_parts' => SparePart::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'inventory_movements' => InventoryMovement::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'notifications' => WorkshopNotification::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
        'users' => User::query()->selectRaw('COUNT(*) as total, MAX(id) as latest_id, MAX(updated_at) as updated_at')->first()->toArray(),
    ];

    return hash('sha256', json_encode($versions));
};

$isPaymentDemoEnabled = fn (): bool => app()->environment(['local', 'testing'])
    && filter_var(config('services.payment_demo.enabled', false), FILTER_VALIDATE_BOOLEAN);

$workspace = function (string $section) use ($workspaceContext, $liveDataVersion, $accountHasOperationalHistory, $isPaymentDemoEnabled) {
    ['accountRole' => $accountRole, 'canPreview' => $canPreview, 'workspaceRole' => $workspaceRole] = $workspaceContext();
    $currentUser = session('user_email')
        ? User::where('email', session('user_email'))->first()
        : (session('user_id') ? User::find(session('user_id')) : null);
    $isRolePreview = $canPreview && $workspaceRole !== $accountRole;
    $customerIds = $currentUser?->role === 'customer'
        ? [$currentUser->id]
        : ($isRolePreview && $workspaceRole === 'customer' ? User::where('role', 'customer')->pluck('id')->all() : []);
    $customerBookingRelations = ['vehicle', 'assignment.mechanic', 'invoice.payments', 'invoice.items', 'partRequests.mechanic', 'partRequests.sparePart', 'serviceWorkRequests.mechanic', 'serviceWorkRequests.sparePart'];
    if ($section === 'tracking') {
        $customerBookingRelations[] = 'progresses.updater';
    }
    $customerBookings = $customerIds
        ? ServiceBooking::query()->with($customerBookingRelations)->whereIn('user_id', $customerIds)->latest()->get()
        : collect();

    $bookings = ServiceBooking::query()
        ->with(['user', 'serviceCatalog.sparePart', 'assignment.mechanic', 'invoice', 'partRequests.sparePart', 'partRequests.mechanic', 'serviceWorkRequests.serviceCatalog', 'serviceWorkRequests.sparePart', 'serviceWorkRequests.mechanic'])
        ->latest()
        ->get();
    $mechanics = User::query()->where('role', 'mechanic')->orderBy('name')->get();
    $invoices = Invoice::query()->with(['booking.user', 'booking.serviceCatalog', 'payments', 'items.sparePart'])->latest()->get();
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
        ? ServiceAssignment::query()->with(['booking.user', 'booking.partRequests.sparePart', 'booking.partRequests.mechanic', 'booking.serviceCatalog.sparePart', 'booking.serviceWorkRequests.serviceCatalog', 'booking.serviceWorkRequests.sparePart', 'booking.serviceWorkRequests.mechanic'])->where('mechanic_id', $currentUser->id)->latest()->get()
        : ServiceAssignment::query()->with(['booking.user', 'booking.partRequests.sparePart', 'booking.partRequests.mechanic', 'booking.serviceCatalog.sparePart', 'booking.serviceWorkRequests.serviceCatalog', 'booking.serviceWorkRequests.sparePart', 'booking.serviceWorkRequests.mechanic', 'mechanic'])->latest()->get();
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
        'paymentGatewayConfigured' => app(MidtransSnapGateway::class)->isConfigured(),
        'paymentGatewayProduction' => app(MidtransSnapGateway::class)->isProduction(),
        'paymentDemoEnabled' => $isPaymentDemoEnabled() && $accountRole === 'customer' && ! $isRolePreview,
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
    if ($workspaceRole === 'cashier' && $section === 'assignment') {
        return redirect()->route('workspace.section', 'booking');
    }
    if ($workspaceRole === 'mechanic' && in_array($section, ['pickup', 'service', 'delivery'], true)) {
        return redirect()->route('workspace.section', ['section' => 'jobs', 'phase' => $section]);
    }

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

$bookingPageView = function () {
    $customer = User::where('email', session('user_email'))->where('role', 'customer')->first();
    $serviceCatalogs = $customer
        ? ServiceCatalog::query()->with('sparePart')->where('is_active', true)->orderBy('name')->get()
        : collect();
    $spareParts = $customer
        ? SparePart::query()->orderBy('name')->get()
        : collect();
    $whatsappNumber = preg_replace('/\D+/', '', (string) config('services.booking.whatsapp_number'));
    if (str_starts_with($whatsappNumber, '0')) {
        $whatsappNumber = '62'.substr($whatsappNumber, 1);
    }
    $whatsappBookingUrl = preg_match('/^62\d{8,12}$/', $whatsappNumber)
        ? 'https://wa.me/'.$whatsappNumber.'?text='.rawurlencode(
            "Halo, saya ingin booking servis.\nNama:\nKendaraan / nomor polisi:\nKeluhan:\nTanggal dan jam pilihan:\nLayanan (jika tahu):\nDatang sendiri atau perlu dijemput:\nAlamat jemput (jika perlu):",
        )
        : null;

    return view('booking-online', compact('customer', 'serviceCatalogs', 'spareParts', 'whatsappBookingUrl'));
};

Route::get('/booking-online', $bookingPageView)->name('booking.online');
Route::get('/booking', $bookingPageView)->name('booking.public');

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

    if ($booking->user_id === null) {
        return redirect()->to(URL::temporarySignedRoute(
            'booking.guest-status',
            now()->addDays(30),
            ['booking' => $booking->booking_code],
        ))->with('success', 'Tautan status booking dibuka kembali. Simpan halaman ini untuk melihat dan menyetujui permintaan sparepart.');
    }

    return view('booking-check', compact('booking') + ['checked' => true]);
})->middleware('throttle:10,1')->name('booking.check.submit');
Route::get('/booking-online/{booking:booking_code}', function (ServiceBooking $booking) {
    $booking->load(['assignment.mechanic', 'invoice.items', 'partRequests.mechanic', 'partRequests.sparePart', 'serviceWorkRequests.mechanic', 'serviceWorkRequests.sparePart']);

    return view('booking-guest-status', compact('booking'));
})->middleware('signed')->name('booking.guest-status');

Route::post('/booking', function (Request $request) use ($assertServiceSlotAvailable, $assertPickupBeforeService) {
    $user = User::where('email', session('user_email'))->first();
    if ($user && $user->role !== 'customer') {
        return redirect()->route('dashboard')->with('status', 'Akses booking hanya untuk akun customer.');
    }
    if (! $user) {
        return redirect()->route('booking.online')
            ->with('status', 'Booking tanpa akun diproses melalui WhatsApp bengkel. Kasir akan mengecek slot dan mencatat booking Anda.');
    }

    $data = $request->validate([
        'customer_name' => [$user ? 'nullable' : 'required', 'string', 'max:100'],
        'customer_phone' => [$user ? 'nullable' : 'required', 'string', 'max:30'],
        'customer_email' => ['nullable', 'email', 'max:255'],
        'date' => ['required', 'date', 'after_or_equal:today'],
        'time' => ['required', 'date_format:H:i'],
        'service_catalog_id' => ['nullable', 'exists:service_catalogs,id'],
        'spare_part_ids' => ['nullable', 'array'],
        'spare_part_ids.*' => ['integer', 'distinct', 'exists:spare_parts,id'],
        'complaint' => ['nullable', 'string', 'max:1000'],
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
    $requestedPartIds = collect($data['spare_part_ids'] ?? [])
        ->map(fn ($id) => (int) $id)
        ->unique()
        ->values();
    if ($requestedPartIds->isNotEmpty() && SparePart::query()
        ->whereIn('id', $requestedPartIds)
        ->where('stock', '>', 0)
        ->count() !== $requestedPartIds->count()) {
        throw ValidationException::withMessages(['spare_part_ids' => 'Salah satu sparepart yang dipilih sudah tidak tersedia. Silakan pilih ulang.']);
    }
    $assertServiceSlotAvailable($data['date'], $data['time']);
    $assertPickupBeforeService($data);

    $booking = ServiceBooking::create([
        'booking_code' => 'BK-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)),
        'booking_source' => 'online',
        'user_id' => $user->id,
        'customer_name' => $data['customer_name'] ?? $user->name,
        'customer_phone' => $data['customer_phone'] ?? null,
        'customer_email' => $data['customer_email'] ?? $user->email,
        'service_catalog_id' => $serviceCatalog?->id,
        'requested_spare_part_ids' => $requestedPartIds->all(),
        'service_date' => $data['date'],
        'service_time' => $data['time'],
        'service' => $serviceCatalog?->name ?? ($requestedPartIds->isNotEmpty() ? 'Permintaan sparepart' : ($data['service'] ?? 'Servis sesuai keluhan')),
        'complaint' => filled($data['complaint'] ?? null)
            ? $data['complaint']
            : 'Belum ada keluhan; perlu pemeriksaan Mekanik.',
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

    return redirect()->route('workspace.section', 'tracking')->with('success', "Booking {$booking->booking_code} menunggu persetujuan Kasir.");
})->name('booking.store');

Route::post('/cashier/bookings/offline', function (Request $request) use ($assertActiveWorkspaceUser, $assertServiceSlotAvailable, $assertPickupBeforeService, $assignmentScheduleFromBooking) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    $data = $request->validate([
        'customer_name' => ['required', 'string', 'max:100'],
        'customer_phone' => ['required', 'string', 'max:30'],
        'customer_email' => ['nullable', 'email', 'max:255'],
        'service_date' => ['required', 'date', 'after_or_equal:today'],
        'service_time' => ['required', 'date_format:H:i'],
        'service_catalog_id' => ['nullable', 'exists:service_catalogs,id'],
        'complaint' => ['nullable', 'string', 'max:1000'],
        'pickup_type' => ['required', Rule::in(['self', 'pickup'])],
        'pickup_address' => ['nullable', 'required_if:pickup_type,pickup', 'string', 'max:1000'],
        'pickup_time' => ['nullable', 'required_if:pickup_type,pickup', 'date_format:H:i'],
        'mechanic_id' => ['nullable', 'exists:users,id'],
    ]);
    $serviceCatalog = ! empty($data['service_catalog_id'])
        ? ServiceCatalog::with('sparePart')->whereKey($data['service_catalog_id'])->where('is_active', true)->firstOrFail()
        : null;
    if ($serviceCatalog?->spare_part_id && (! $serviceCatalog->sparePart || $serviceCatalog->sparePart->stock < $serviceCatalog->spare_part_quantity)) {
        throw ValidationException::withMessages(['service_catalog_id' => 'Sparepart untuk layanan ini sedang tidak tersedia.']);
    }
    $assertServiceSlotAvailable($data['service_date'], $data['service_time'], 'service_time');
    $assertPickupBeforeService($data);
    $mechanic = ! empty($data['mechanic_id'])
        ? User::whereKey($data['mechanic_id'])->where('role', 'mechanic')->firstOrFail()
        : null;
    $cashier = User::where('email', session('user_email'))->first();
    $status = $mechanic
        ? ($data['pickup_type'] === 'pickup' ? 'Menunggu mekanik jemput' : 'Menunggu servis')
        : 'Menunggu penugasan mekanik';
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
        'complaint' => filled($data['complaint'] ?? null)
            ? $data['complaint']
            : 'Belum ada keluhan; perlu pemeriksaan Mekanik.',
        'pickup_type' => $data['pickup_type'],
        'pickup_address' => $data['pickup_address'] ?? null,
        'pickup_time' => $data['pickup_time'] ?? null,
        'status' => $status,
    ]);
    ServiceProgress::create([
        'service_booking_id' => $booking->id,
        'updated_by' => $cashier?->id,
        'status' => $booking->status,
        'note' => $mechanic
            ? 'Booking offline dicatat dan langsung ditugaskan ke '.$mechanic->name.'.'
            : 'Booking offline dicatat dan menunggu penugasan mekanik.',
        'progress_percent' => 0,
    ]);

    if ($mechanic) {
        ServiceAssignment::create(array_merge([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
        ], $assignmentScheduleFromBooking($booking)));
        WorkshopNotification::create([
            'user_id' => $mechanic->id,
            'type' => 'job_assigned',
            'title' => 'Penugasan baru dari Kasir',
            'body' => $booking->booking_code.' · '.$booking->customer_display_name,
        ]);
    }

    return back()->with('success', $mechanic
        ? "Booking offline {$booking->booking_code} dibuat dan langsung ditugaskan ke {$mechanic->name}."
        : "Booking offline {$booking->booking_code} dibuat; pilih mekanik dari antrean penugasan.");
})->name('cashier.bookings.offline');

Route::post('/cashier/bookings/{booking}/approve', function (ServiceBooking $booking) use ($assertActiveWorkspaceUser, $assignmentScheduleFromBooking) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    abort_unless($booking->booking_source === 'online' && in_array($booking->status, ['Menunggu persetujuan kasir', 'Menunggu konfirmasi bengkel'], true), 404);
    $data = request()->validate([
        'mechanic_id' => ['nullable', Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'mechanic'))],
    ]);
    $mechanic = ! empty($data['mechanic_id'])
        ? User::whereKey($data['mechanic_id'])->where('role', 'mechanic')->firstOrFail()
        : null;
    $booking->update(['status' => 'Menunggu penugasan mekanik']);
    $cashierId = User::where('email', session('user_email'))->value('id');
    ServiceProgress::create(['service_booking_id' => $booking->id, 'updated_by' => $cashierId, 'status' => $booking->status, 'note' => 'Booking disetujui Kasir; data dan pilihan layanan Customer dipertahankan.', 'progress_percent' => 0]);
    if ($booking->user_id) {
        if ($mechanic) {
            WorkshopNotification::create([
                'user_id' => $booking->user_id,
                'type' => 'mechanic_assigned',
                'title' => 'Mekanik sudah ditugaskan',
                'body' => 'Mekanik untuk booking '.$booking->booking_code.': '.$mechanic->name,
            ]);
        }
        WorkshopNotification::create(['user_id' => $booking->user_id, 'type' => 'booking_approved', 'title' => 'Booking disetujui Kasir', 'body' => $booking->booking_code.' · '.($booking->pickup_type === 'pickup' ? 'Antar jemput' : 'Datang sendiri')]);
    }
    if ($mechanic) {
        ServiceAssignment::create(array_merge([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
        ], $assignmentScheduleFromBooking($booking)));
        $status = $booking->pickup_type === 'pickup' ? 'Menunggu mekanik jemput' : 'Menunggu servis';
        $booking->update(['status' => $status]);
        ServiceProgress::create(['service_booking_id' => $booking->id, 'updated_by' => $cashierId, 'status' => $status, 'note' => 'Ditugaskan Kasir ke '.$mechanic->name, 'progress_percent' => 0]);
        WorkshopNotification::create(['user_id' => $mechanic->id, 'type' => 'job_assigned', 'title' => 'Penugasan baru dari Kasir', 'body' => $booking->booking_code.' · '.$booking->customer_display_name]);

        return redirect()->route('workspace.section', 'booking')->with('success', "Booking {$booking->booking_code} disetujui dan ditugaskan ke {$mechanic->name}.");
    }

    return back()->with('success', "Booking {$booking->booking_code} disetujui; pilih mekanik pada antrean di halaman Booking & Walk-in.");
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

    if ($booking->user_id) {
        WorkshopNotification::create([
            'user_id' => $booking->user_id,
            'type' => 'mechanic_assigned',
            'title' => 'Mekanik sudah ditugaskan',
            'body' => 'Mekanik untuk booking '.$booking->booking_code.': '.$mechanic->name,
        ]);
    }

    return redirect()->route('workspace.section', 'booking')->with('success', "{$booking->booking_code} ditugaskan ke {$mechanic->name}; job masuk ke akun Mekanik.");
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
        'catalog_type' => ['nullable', Rule::in(['service', 'installation'])],
        'code' => ['nullable', 'string', 'max:40', 'unique:service_catalogs,code'],
        'name' => ['nullable', 'string', 'max:255'],
        'labor_price' => ['required', 'numeric', 'min:0'],
        'spare_part_id' => ['nullable', 'exists:spare_parts,id'],
        'spare_part_quantity' => ['nullable', 'integer', 'min:0'],
    ]);
    $catalogType = $data['catalog_type'] ?? null;
    unset($data['catalog_type']);

    if ($catalogType === 'service') {
        if (blank($data['name'] ?? null)) {
            throw ValidationException::withMessages(['name' => 'Nama layanan wajib diisi.']);
        }
        $data['spare_part_id'] = null;
        $data['spare_part_quantity'] = 0;
    }

    if ($catalogType === 'installation') {
        if (empty($data['spare_part_id'])) {
            throw ValidationException::withMessages(['spare_part_id' => 'Pilih sparepart untuk jasa pemasangan.']);
        }
        $part = SparePart::findOrFail($data['spare_part_id']);
        if (ServiceCatalog::where('spare_part_id', $part->id)->exists()) {
            throw ValidationException::withMessages(['spare_part_id' => 'Jasa pemasangan untuk '.$part->name.' sudah ada. Ubah tarifnya pada daftar jasa pemasangan.']);
        }
        $data['name'] = 'Pemasangan '.$part->name;
        $data['spare_part_quantity'] = 0;
    }

    if (blank($data['name'] ?? null)) {
        throw ValidationException::withMessages(['name' => 'Nama layanan wajib diisi.']);
    }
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
    } else {
        $data['spare_part_quantity'] = 0;
    }
    ServiceCatalog::create(array_merge($data, ['spare_part_quantity' => $data['spare_part_quantity'] ?? 0, 'is_active' => true]));

    return back()->with('success', $catalogType === 'installation'
        ? 'Jasa pemasangan berhasil ditetapkan.'
        : 'Layanan servis berhasil ditetapkan.');
})->name('manager.service-catalogs.store');

Route::post('/manager/service-catalogs/{serviceCatalog}/price', function (Request $request, ServiceCatalog $serviceCatalog) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate(['labor_price' => ['required', 'numeric', 'min:0']]);
    $serviceCatalog->update(['labor_price' => $data['labor_price']]);

    return back()->with('success', 'Harga jasa '.$serviceCatalog->name.' berhasil diperbarui.');
})->name('manager.service-catalogs.price');

Route::delete('/manager/service-catalogs/{serviceCatalog}', function (ServiceCatalog $serviceCatalog) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);

    if (ServiceBooking::where('service_catalog_id', $serviceCatalog->id)->exists()
        || ServiceWorkRequest::where('service_catalog_id', $serviceCatalog->id)->exists()) {
        return back()->withErrors(['service' => 'Layanan sudah dipakai atau diajukan pada pekerjaan dan tidak dapat dihapus agar riwayat tetap utuh.']);
    }

    $serviceCatalog->delete();

    return back()->with('success', 'Layanan '.$serviceCatalog->name.' berhasil dihapus.');
})->name('manager.service-catalogs.delete');

Route::post('/manager/spare-parts/{sparePart}/price', function (Request $request, SparePart $sparePart) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);
    $data = $request->validate(['selling_price' => ['required', 'numeric', 'min:0']]);
    $sparePart->update(['selling_price' => $data['selling_price']]);

    return back()->with('success', 'Harga jual '.$sparePart->name.' berhasil diperbarui.');
})->name('manager.spare-parts.price');

Route::delete('/manager/spare-parts/{sparePart}', function (SparePart $sparePart) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'manager', 403);

    $deleteError = \Illuminate\Support\Facades\DB::transaction(function () use ($sparePart) {
        $part = SparePart::query()->lockForUpdate()->findOrFail($sparePart->id);

        if (ServicePartRequest::where('spare_part_id', $part->id)->exists()) {
            return 'Sparepart sudah diajukan pada pekerjaan dan tidak dapat dihapus.';
        }
        if (ServiceWorkRequest::where('spare_part_id', $part->id)->exists()) {
            return 'Sparepart sudah menjadi bagian dari usulan jasa dan tidak dapat dihapus.';
        }
        if (InvoiceItem::where('spare_part_id', $part->id)->exists()) {
            return 'Sparepart sudah tercatat pada invoice dan tidak dapat dihapus agar riwayat tetap utuh.';
        }
        if (ServiceCatalog::where('spare_part_id', $part->id)->exists()) {
            return 'Sparepart masih terhubung ke layanan. Hapus atau ubah layanan terkait terlebih dahulu.';
        }

        $movements = InventoryMovement::where('spare_part_id', $part->id)->get();
        $hasOnlyOpeningMovement = $movements->count() === 1
            && $movements->first()->type === 'stock_in'
            && $movements->first()->note === 'Stok awal sparepart.'
            && (int) $movements->first()->quantity === (int) $part->stock;

        if ($movements->isNotEmpty() && ! $hasOnlyOpeningMovement) {
            return 'Sparepart memiliki riwayat mutasi stok. Item tidak dapat dihapus agar riwayat tetap utuh.';
        }

        if ($hasOnlyOpeningMovement) {
            $movements->first()->delete();
        }
        $part->delete();

        return null;
    });

    if ($deleteError) {
        return back()->withErrors(['inventory' => $deleteError]);
    }

    return back()->with('success', 'Sparepart '.$sparePart->name.' berhasil dihapus.');
})->name('manager.spare-parts.delete');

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

    if (in_array($data['status'], ['Menunggu mekanik antar', 'Mekanik menuju rumah'], true)) {
        abort_unless($assignment->booking->invoice?->status === 'paid', 422, 'Pengantaran hanya dapat dimulai setelah invoice lunas.');
    }

    $booking = $assignment->booking;
    if (in_array($data['status'], ['QC selesai', 'Sudah selesai'], true)) {
        if ($booking->partRequests()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Tunggu keputusan Customer untuk semua permintaan sparepart sebelum menyelesaikan pemeriksaan akhir.',
            ]);
        }
        if ($booking->serviceWorkRequests()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Tunggu persetujuan Customer atas usulan jasa servis sebelum menyelesaikan pemeriksaan akhir.',
            ]);
        }
        if (! $booking->service_catalog_id && ! $booking->serviceWorkRequests()->whereIn('status', ['approved', 'recorded'])->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Catat jasa pengerjaan dari katalog Manager sebelum menyelesaikan servis.',
            ]);
        }
    }

    $intermediateStatuses = match ([$booking->status, $data['status']]) {
        ['Mekanik menuju lokasi', 'Sedang dikerjakan'] => ['Kendaraan dijemput', 'Sampai bengkel'],
        ['Kendaraan dijemput', 'Sedang dikerjakan'],
        ['Menunggu servis', 'Sedang dikerjakan'] => ['Sampai bengkel'],
        ['Sedang dikerjakan', 'Sudah selesai'] => ['QC selesai'],
        default => [],
    };
    $assignmentUpdates = ['status' => $data['status']];
    if ($data['status'] === 'Mekanik menuju rumah') {
        $assignmentUpdates['delivery_scheduled_at'] = $data['delivery_scheduled_at'] ?? now();
    }
    $assignment->update($assignmentUpdates);
    $booking->update(['status' => $data['status']]);
    foreach ($intermediateStatuses as $status) {
        ServiceProgress::create([
            'service_booking_id' => $assignment->service_booking_id,
            'updated_by' => $assignment->mechanic_id,
            'status' => $status,
            'note' => match ($status) {
                'Kendaraan dijemput' => 'Pembaruan jemput digabung saat job diteruskan ke servis.',
                'Sampai bengkel' => 'Kendaraan tiba di bengkel sebelum servis dimulai.',
                'QC selesai' => 'Pemeriksaan akhir diselesaikan saat servis ditandai selesai.',
                default => null,
            },
        ]);
    }
    ServiceProgress::create([
        'service_booking_id' => $assignment->service_booking_id,
        'updated_by' => $assignment->mechanic_id,
        'status' => $data['status'],
        'note' => $data['note'] ?? null,
        'progress_percent' => $data['progress_percent'] ?? null,
    ]);
    if ($booking->user_id) {
        $serviceFinished = in_array($data['status'], ['Sudah selesai', 'Selesai'], true);
        WorkshopNotification::create([
            'user_id' => $booking->user_id,
            'type' => 'booking_progress',
            'title' => $data['status'] === 'Selesai' ? 'Pengantaran kendaraan selesai' : ($serviceFinished ? 'Servis mobil selesai' : 'Progres servis diperbarui'),
            'body' => $data['status'] === 'Selesai'
                ? $booking->booking_code.' · Kendaraan sudah diserahkan dan job selesai.'
                : ($serviceFinished ? $booking->booking_code.' · Mobil Anda sudah selesai dikerjakan.' : $booking->booking_code.' · '.$data['status']),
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

Route::post('/assignments/{assignment}/service-work-requests', function (Request $request, ServiceAssignment $assignment) use ($assertActiveWorkspaceUser) {
    $mechanic = $assertActiveWorkspaceUser();
    abort_unless($mechanic->role === 'mechanic' && session('account_role', session('role')) === 'mechanic', 403);
    abort_unless($assignment->mechanic_id === $mechanic->id, 403);

    $booking = $assignment->booking;
    abort_unless(in_array($booking->status, ['Sedang dikerjakan', 'Sudah selesai'], true), 422, 'Usulan jasa hanya dapat dibuat saat servis dikerjakan atau sebelum invoice diterbitkan.');
    abort_if($booking->invoice()->exists(), 422, 'Invoice sudah terbit; usulan jasa tidak dapat ditambahkan.');
    abort_if($booking->service_catalog_id, 422, 'Customer sudah memilih jenis jasa untuk booking ini.');
    abort_if(
        $booking->serviceWorkRequests()->whereIn('status', ['pending', 'approved', 'recorded'])->exists(),
        422,
        'Masih ada usulan jasa yang menunggu keputusan atau sudah disetujui Customer.'
    );

    $data = $request->validate([
        'service_catalog_id' => ['required', 'exists:service_catalogs,id'],
        'diagnosis' => ['required', 'string', 'min:5', 'max:1000'],
    ]);

    $workRequest = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $mechanic, $booking) {
        $lockedBooking = ServiceBooking::query()->lockForUpdate()->findOrFail($booking->id);
        abort_unless(in_array($lockedBooking->status, ['Sedang dikerjakan', 'Sudah selesai'], true), 422, 'Usulan jasa hanya dapat dibuat saat servis dikerjakan atau sebelum invoice diterbitkan.');
        abort_if($lockedBooking->invoice()->exists(), 422, 'Invoice sudah terbit; usulan jasa tidak dapat ditambahkan.');
        abort_if($lockedBooking->service_catalog_id, 422, 'Customer sudah memilih jenis jasa untuk booking ini.');
        abort_if(
            $lockedBooking->serviceWorkRequests()->whereIn('status', ['pending', 'approved', 'recorded'])->exists(),
            422,
            'Masih ada usulan jasa yang menunggu keputusan atau sudah disetujui Customer.'
        );

        $approvedPartRequests = $lockedBooking->partRequests()
            ->where('status', 'approved')
            ->lockForUpdate()
            ->get();
        $approvedPartIds = $approvedPartRequests->pluck('spare_part_id')->unique();
        $catalogQuery = ServiceCatalog::query()
            ->with('sparePart')
            ->whereKey($data['service_catalog_id'])
            ->where('is_active', true)
            ->lockForUpdate();
        if ($approvedPartIds->isNotEmpty()) {
            $catalogQuery->whereIn('spare_part_id', $approvedPartIds);
        } else {
            $catalogQuery->whereNull('spare_part_id')->where('spare_part_quantity', 0);
        }
        $catalog = $catalogQuery->first();
        if (! $catalog) {
            throw ValidationException::withMessages([
                'service_catalog_id' => $approvedPartIds->isNotEmpty()
                    ? 'Pilih jasa yang Manager hubungkan dengan sparepart yang sudah disetujui Customer.'
                    : 'Pilih jasa tanpa paket barang. Sparepart perlu diminta dan disetujui Customer secara terpisah.',
            ]);
        }
        $part = $catalog->sparePart;
        $approvedPartQuantity = $approvedPartRequests
            ->where('spare_part_id', $catalog->spare_part_id)
            ->sum('quantity');
        if ($catalog->spare_part_quantity > $approvedPartQuantity) {
            throw ValidationException::withMessages([
                'service_catalog_id' => 'Sparepart paket belum disetujui Customer dalam jumlah yang cukup. Minta persetujuan sparepart terlebih dahulu.',
            ]);
        }

        $lockedBooking->update([
            'service_catalog_id' => $catalog->id,
            'service' => $catalog->name,
        ]);

        return ServiceWorkRequest::create([
            'service_booking_id' => $lockedBooking->id,
            'mechanic_id' => $mechanic->id,
            'service_catalog_id' => $catalog->id,
            'service_name' => $catalog->name,
            'diagnosis' => $data['diagnosis'],
            'labor_price' => $catalog->labor_price,
            'spare_part_id' => $part?->id,
            'part_name' => $part?->name,
            'quantity' => 0,
            'unit_price' => 0,
            'status' => 'pending',
        ]);
    });

    if ($booking->user_id) {
        WorkshopNotification::create([
            'user_id' => $booking->user_id,
            'type' => 'service_approval',
            'title' => 'Persetujuan layanan diperlukan',
            'body' => $booking->booking_code.' · '.$workRequest->service_name.' · Jasa Rp '.number_format((float) $workRequest->labor_price, 0, ',', '.').($workRequest->part_name ? ' · untuk '.$workRequest->part_name : ''),
        ]);
    }

    return back()->with('success', 'Usulan jasa dikirim kepada Customer untuk disetujui.');
})->name('assignments.service-work-requests.store');

Route::post('/assignments/{assignment}/part-requests', function (Request $request, ServiceAssignment $assignment) use ($assertActiveWorkspaceUser) {
    $mechanic = $assertActiveWorkspaceUser();
    abort_unless($mechanic->role === 'mechanic' && session('account_role', session('role')) === 'mechanic', 403);
    abort_unless($assignment->mechanic_id === $mechanic->id, 403);
    $booking = $assignment->booking;
    abort_unless($booking->status === 'Sedang dikerjakan', 422, 'Permintaan sparepart hanya dapat dibuat saat servis sedang dikerjakan.');

    $data = $request->validate([
        'spare_part_id' => ['required', 'exists:spare_parts,id'],
        'quantity' => ['required', 'integer', 'min:1', 'max:100'],
    ]);

    $partRequest = \Illuminate\Support\Facades\DB::transaction(function () use ($data, $mechanic, $booking) {
        $part = SparePart::query()->lockForUpdate()->findOrFail($data['spare_part_id']);
        if ($part->stock < $data['quantity']) {
            throw ValidationException::withMessages([
                'quantity' => "Stok {$part->name} tersisa {$part->stock} {$part->unit}.",
            ]);
        }

        return ServicePartRequest::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'spare_part_id' => $part->id,
            'part_name' => $part->name,
            'quantity' => $data['quantity'],
            'unit_price' => $part->selling_price,
            'status' => 'pending',
        ]);
    });

    if ($booking->user_id) {
        WorkshopNotification::create([
            'user_id' => $booking->user_id,
            'type' => 'part_approval',
            'title' => 'Persetujuan sparepart diperlukan',
            'body' => $booking->booking_code.' · '.$partRequest->part_name.' × '.$partRequest->quantity.' · Rp '.number_format((float) $partRequest->unit_price * $partRequest->quantity, 0, ',', '.'),
        ]);
    }

    return back()->with('success', 'Permintaan sparepart dikirim kepada Customer.');
})->name('assignments.part-requests.store');

Route::post('/service-part-requests/{partRequest}/decision', function (Request $request, ServicePartRequest $partRequest) use ($assertActiveWorkspaceUser, $applyServicePartDecision, $notifyManagersAboutLowStock) {
    $customer = $assertActiveWorkspaceUser();
    abort_unless($customer->role === 'customer' && session('account_role', session('role')) === 'customer', 403);
    abort_unless($partRequest->booking()->where('user_id', $customer->id)->exists(), 404);
    $decision = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]])['decision'];

    if (! $applyServicePartDecision($partRequest, $decision, $notifyManagersAboutLowStock)) {
        return back()->with('status', 'Permintaan sparepart ini sudah pernah diputuskan.');
    }

    return back()->with('success', $decision === 'approve'
        ? 'Sparepart disetujui. Stok sudah dicatat keluar dan biaya akan masuk ke invoice.'
        : 'Sparepart ditolak. Mekanik dapat melanjutkan tanpa item ini atau mengajukan pengganti.');
})->name('customer.part-requests.decision');

Route::post('/booking-online/{booking:booking_code}/part-requests/{partRequest}/decision', function (Request $request, ServiceBooking $booking, ServicePartRequest $partRequest) use ($applyServicePartDecision, $notifyManagersAboutLowStock) {
    abort_unless($booking->user_id === null && $partRequest->service_booking_id === $booking->id, 404);
    $decision = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]])['decision'];

    if (! $applyServicePartDecision($partRequest, $decision, $notifyManagersAboutLowStock)) {
        return back()->with('status', 'Permintaan sparepart ini sudah pernah diputuskan.');
    }

    return back()->with('success', $decision === 'approve'
        ? 'Sparepart disetujui. Stok sudah dicatat keluar dan biaya akan masuk ke invoice.'
        : 'Sparepart ditolak. Mekanik dapat melanjutkan tanpa item ini atau mengajukan pengganti.');
})->middleware('signed')->name('booking.guest-part-requests.decision');

Route::post('/service-work-requests/{workRequest}/decision', function (Request $request, ServiceWorkRequest $workRequest) use ($assertActiveWorkspaceUser, $applyServiceWorkDecision, $notifyManagersAboutLowStock) {
    $customer = $assertActiveWorkspaceUser();
    abort_unless($customer->role === 'customer' && session('account_role', session('role')) === 'customer', 403);
    abort_unless($workRequest->booking()->where('user_id', $customer->id)->exists(), 404);
    $decision = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]])['decision'];

    if (! $applyServiceWorkDecision($workRequest, $decision, $notifyManagersAboutLowStock)) {
        return back()->with('status', 'Usulan jasa ini sudah pernah diputuskan.');
    }

    return back()->with('success', $decision === 'approve'
        ? 'Jasa disetujui. Biaya jasa dan barang yang tertera akan masuk ke invoice.'
        : 'Jasa ditolak. Mekanik dapat mengajukan pilihan lain.');
})->name('customer.service-work-requests.decision');

Route::post('/booking-online/{booking:booking_code}/service-work-requests/{workRequest}/decision', function (Request $request, ServiceBooking $booking, ServiceWorkRequest $workRequest) use ($applyServiceWorkDecision, $notifyManagersAboutLowStock) {
    abort_unless($booking->user_id === null && $workRequest->service_booking_id === $booking->id, 404);
    $decision = $request->validate(['decision' => ['required', Rule::in(['approve', 'reject'])]])['decision'];

    if (! $applyServiceWorkDecision($workRequest, $decision, $notifyManagersAboutLowStock)) {
        return back()->with('status', 'Usulan jasa ini sudah pernah diputuskan.');
    }

    return back()->with('success', $decision === 'approve'
        ? 'Jasa disetujui. Biaya jasa dan barang yang tertera akan masuk ke invoice.'
        : 'Jasa ditolak. Mekanik dapat mengajukan pilihan lain.');
})->middleware('signed')->name('booking.guest-service-work-requests.decision');

Route::get('/cashier/reports/export/{format}', function (Request $request, string $format) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    abort_unless(in_array($format, ['excel', 'pdf'], true), 404);

    $data = $request->validate([
        'start' => ['nullable', 'date'],
        'end' => ['nullable', 'date', 'after_or_equal:start'],
    ]);
    $invoices = Invoice::query()
        ->with(['booking', 'payments'])
        ->when($data['start'] ?? null, fn ($query, $start) => $query->whereDate('issued_at', '>=', $start))
        ->when($data['end'] ?? null, fn ($query, $end) => $query->whereDate('issued_at', '<=', $end))
        ->orderBy('issued_at')
        ->get();
    $period = ($data['start'] ?? 'Semua tanggal').' s.d. '.($data['end'] ?? 'hari ini');
    $realPaidTotal = fn (Invoice $invoice) => $invoice->payments
        ->where('status', 'paid')
        ->where('method', '!=', 'demo')
        ->sum('amount');
    $rows = $invoices->map(fn (Invoice $invoice) => [
        $invoice->invoice_number,
        optional($invoice->issued_at)->format('d-m-Y H:i') ?? '-',
        $invoice->booking?->customer_display_name ?? 'Customer',
        'Rp '.number_format((float) $invoice->grand_total, 0, ',', '.'),
        'Rp '.number_format((float) $realPaidTotal($invoice), 0, ',', '.'),
        $invoice->payments->contains(fn (Payment $payment) => $payment->method === 'demo' && $payment->status === 'paid')
            ? 'Lunas (DEMO)'
            : ($invoice->status === 'paid' ? 'Lunas' : 'Belum lunas'),
    ]);
    $totalReceived = $invoices->sum($realPaidTotal);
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
        ['', 'Total tagihan: Rp '.number_format((float) $invoices->sum('grand_total'), 0, ',', '.'), 'Total diterima (tanpa DEMO): Rp '.number_format((float) $totalReceived, 0, ',', '.')]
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
    ]);

    $booking = ServiceBooking::with('serviceCatalog.sparePart')->findOrFail($data['service_booking_id']);
    $selectedCatalog = null;
    if (! empty($data['service_catalog_id'])) {
        $catalogQuery = ServiceCatalog::with('sparePart')->whereKey($data['service_catalog_id']);
        if ((int) $booking->service_catalog_id !== (int) $data['service_catalog_id']) {
            $catalogQuery->where('is_active', true);
        }
        $selectedCatalog = $catalogQuery->firstOrFail();
    }
    if ($booking->service_catalog_id && $selectedCatalog && (int) $booking->service_catalog_id !== (int) $selectedCatalog->id) {
        throw ValidationException::withMessages([
            'service_catalog_id' => 'Gunakan layanan yang dipilih customer. Perubahan layanan perlu dikonfirmasi customer.',
        ]);
    }
    abort_if($booking->invoice, 422, 'Invoice booking ini sudah dibuat.');
    abort_unless(in_array($booking->status, ['Sudah selesai', 'Menunggu mekanik antar', 'Mekanik menuju rumah', 'Kendaraan diantar'], true), 422, 'Invoice hanya dapat dibuat setelah pekerjaan servis selesai.');
    abort_if($booking->partRequests()->where('status', 'pending')->exists(), 422, 'Invoice belum dapat dibuat selama ada permintaan sparepart yang menunggu keputusan Customer.');
    abort_if($booking->serviceWorkRequests()->where('status', 'pending')->exists(), 422, 'Invoice belum dapat dibuat selama usulan jasa menunggu keputusan Customer.');
    $cashier = User::where('email', session('user_email'))->first();
    $pricingRule = WorkshopPricingRule::where('is_active', true)->latest()->first()
        ?? new WorkshopPricingRule(['pickup_delivery_fee' => 30000, 'discount_type' => 'none', 'discount_value' => 0]);
    $invoice = \Illuminate\Support\Facades\DB::transaction(function () use ($booking, $cashier, $pricingRule, $selectedCatalog) {
        $approvedServiceWorkRequest = ServiceWorkRequest::query()
            ->where('service_booking_id', $booking->id)
            ->whereIn('status', ['approved', 'recorded'])
            ->whereNull('invoice_id')
            ->lockForUpdate()
            ->first();
        $lockedBooking = ServiceBooking::query()->lockForUpdate()->findOrFail($booking->id);
        abort_if($lockedBooking->invoice, 422, 'Invoice booking ini sudah dibuat.');
        $catalog = $selectedCatalog ?? $lockedBooking->serviceCatalog;
        if (! $catalog || (! $lockedBooking->service_catalog_id && ! $approvedServiceWorkRequest)) {
            throw ValidationException::withMessages([
                'service_catalog_id' => 'Mekanik harus mencatat jasa pengerjaan dari katalog Manager sebelum invoice dibuat.',
            ]);
        }
        if ($approvedServiceWorkRequest && (int) $approvedServiceWorkRequest->service_catalog_id !== (int) $catalog->id) {
            throw ValidationException::withMessages([
                'service_catalog_id' => 'Invoice harus memakai jasa pengerjaan yang dicatat Mekanik.',
            ]);
        }

        $approvedPartRequests = ServicePartRequest::query()
            ->where('service_booking_id', $lockedBooking->id)
            ->where('status', 'approved')
            ->whereNull('invoice_id')
            ->lockForUpdate()
            ->get();
        $laborTotal = $approvedServiceWorkRequest
            ? (float) $approvedServiceWorkRequest->labor_price
            : (float) $catalog->labor_price;
        $laborDescription = $approvedServiceWorkRequest?->service_name ?? $catalog->name;
        $partsTotal = 0;
        $partsTotal += $approvedPartRequests->sum(fn (ServicePartRequest $partRequest) => (float) $partRequest->unit_price * $partRequest->quantity);
        $packagePart = null;
        if ($approvedServiceWorkRequest) {
            if ($approvedServiceWorkRequest->spare_part_id && $approvedServiceWorkRequest->quantity > 0) {
                $packagePart = [
                    'id' => $approvedServiceWorkRequest->spare_part_id,
                    'name' => $approvedServiceWorkRequest->part_name,
                    'quantity' => $approvedServiceWorkRequest->quantity,
                    'unit_price' => (float) $approvedServiceWorkRequest->unit_price,
                ];
            }
        } elseif ($catalog->spare_part_id && $catalog->spare_part_quantity > 0) {
            $part = SparePart::whereKey($catalog->spare_part_id)->lockForUpdate()->firstOrFail();
            if ($part->stock < $catalog->spare_part_quantity) {
                throw ValidationException::withMessages(['service_booking_id' => 'Stok sparepart tidak mencukupi untuk menerbitkan invoice.']);
            }
            $packagePart = [
                'id' => $part->id,
                'name' => $part->name,
                'quantity' => $catalog->spare_part_quantity,
                'unit_price' => (float) $part->selling_price,
            ];
            $part->decrement('stock', $catalog->spare_part_quantity);
            InventoryMovement::create([
                'spare_part_id' => $part->id,
                'created_by' => $cashier?->id,
                'type' => 'stock_out',
                'quantity' => $catalog->spare_part_quantity,
                'note' => 'Dipakai untuk '.$lockedBooking->booking_code,
            ]);
        }
        if ($packagePart) {
            $packagePart['line_total'] = $packagePart['unit_price'] * $packagePart['quantity'];
            $partsTotal += $packagePart['line_total'];
        }
        $pickupFee = $lockedBooking->pickup_type === 'pickup' ? (float) $pricingRule->pickup_delivery_fee : 0;
        $subtotal = $laborTotal + $partsTotal + $pickupFee;
        $discount = $pricingRule->discountFor($subtotal);
        $invoice = Invoice::create([
            'invoice_number' => 'INV-'.now()->format('ymd-His').'-'.Str::upper(Str::random(3)),
            'service_booking_id' => $lockedBooking->id,
            'cashier_id' => $cashier?->id,
            'labor_total' => $laborTotal,
            'parts_total' => $partsTotal,
            'pickup_delivery_fee' => $pickupFee,
            'discount_total' => $discount,
            'discount_type' => $pricingRule->discount_type,
            'discount_value' => $pricingRule->discount_value,
            'grand_total' => max(0, $subtotal - $discount),
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
        InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'type' => 'labor',
            'description' => $laborDescription,
            'quantity' => 1,
            'unit_price' => $laborTotal,
            'line_total' => $laborTotal,
        ]);
        if ($packagePart) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'spare_part_id' => $packagePart['id'],
                'type' => 'part',
                'description' => $packagePart['name'],
                'quantity' => $packagePart['quantity'],
                'unit_price' => $packagePart['unit_price'],
                'line_total' => $packagePart['line_total'],
            ]);
        }
        foreach ($approvedPartRequests as $partRequest) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'spare_part_id' => $partRequest->spare_part_id,
                'type' => 'part',
                'description' => $partRequest->part_name,
                'quantity' => $partRequest->quantity,
                'unit_price' => $partRequest->unit_price,
                'line_total' => (float) $partRequest->unit_price * $partRequest->quantity,
            ]);
            $partRequest->update(['invoice_id' => $invoice->id]);
        }
        if ($approvedServiceWorkRequest) {
            $approvedServiceWorkRequest->update(['invoice_id' => $invoice->id]);
        }
        if ($pickupFee > 0) {
            InvoiceItem::create([
                'invoice_id' => $invoice->id,
                'type' => 'delivery',
                'description' => 'Antar jemput kendaraan',
                'quantity' => 1,
                'unit_price' => $pickupFee,
                'line_total' => $pickupFee,
            ]);
        }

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
            'discount_type' => $pricingRule->discount_type,
            'discount_value' => $pricingRule->discount_value,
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
    $cashier = User::where('email', session('user_email'))->first();
    \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $data, $cashier, $releaseVehicleAfterPayment) {
        $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
        $remaining = max(0, (float) $lockedInvoice->grand_total - (float) $lockedInvoice->paid_total);
        if ($lockedInvoice->status === 'paid' || $remaining <= 0) {
            throw ValidationException::withMessages(['amount' => 'Invoice ini sudah lunas; pembayaran tidak perlu dicatat lagi.']);
        }
        if ($lockedInvoice->payments()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['payment' => 'Ada pembayaran yang masih diproses. Tunggu statusnya sebelum mencatat pembayaran lain.']);
        }
        if ((float) $data['amount'] > $remaining) {
            throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan Rp '.number_format($remaining, 0, ',', '.').'.']);
        }

        Payment::create([
            'invoice_id' => $lockedInvoice->id,
            'received_by' => $cashier?->id,
            'method' => $data['method'],
            'amount' => $data['amount'],
            'status' => 'paid',
            'reference_number' => $data['reference_number'] ?? null,
            'paid_at' => now(),
        ]);
        $paidTotal = $lockedInvoice->payments()->where('status', 'paid')->sum('amount');
        $lockedInvoice->update([
            'paid_total' => $paidTotal,
            'status' => $paidTotal >= $lockedInvoice->grand_total ? 'paid' : 'partial',
        ]);
        $releaseVehicleAfterPayment($lockedInvoice->fresh());
        if ($lockedInvoice->booking->user_id) {
            WorkshopNotification::create([
                'user_id' => $lockedInvoice->booking->user_id,
                'type' => 'payment_recorded',
                'title' => 'Pembayaran berhasil dicatat',
                'body' => $lockedInvoice->invoice_number.' · '.($paidTotal >= $lockedInvoice->grand_total ? 'Lunas' : 'Pembayaran sebagian'),
            ]);
        }
    });

    return back()->with('success', 'Pembayaran berhasil dicatat.');
})->name('payments.store');

Route::post('/payments/{payment}/confirm', function (Payment $payment) use ($assertActiveWorkspaceUser, $releaseVehicleAfterPayment) {
    $verifier = $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    abort_unless($payment->method !== 'midtrans', 422, 'Pembayaran Midtrans hanya dapat dikonfirmasi oleh notifikasi gateway.');
    abort_unless($payment->status === 'pending', 422, 'Pengajuan pembayaran ini sudah diproses.');

    $invoice = $payment->invoice()->lockForUpdate()->firstOrFail();
    $remaining = max(0, (float) $invoice->grand_total - (float) $invoice->paid_total);
    if ((float) $payment->amount > $remaining) {
        return back()->withErrors(['payment' => 'Nominal pengajuan melebihi sisa tagihan. Periksa transaksi sebelum mengonfirmasi.']);
    }

    $payment->update(['status' => 'paid', 'received_by' => $verifier->id, 'paid_at' => now()]);
    $paidTotal = $invoice->payments()->where('status', 'paid')->sum('amount');
    $invoice->update(['paid_total' => $paidTotal, 'status' => $paidTotal >= $invoice->grand_total ? 'paid' : 'partial']);
    $releaseVehicleAfterPayment($invoice->fresh());
    if ($invoice->booking->user_id) {
        WorkshopNotification::create(['user_id' => $invoice->booking->user_id, 'type' => 'payment_recorded', 'title' => 'Pembayaran terverifikasi', 'body' => $invoice->invoice_number.' · '.($paidTotal >= $invoice->grand_total ? 'Lunas' : 'Pembayaran sebagian')]);
    }

    return back()->with('success', 'Pembayaran sudah diverifikasi dan dicatat.');
})->name('payments.confirm');

Route::get('/payments/{payment}/proof', function (Payment $payment) use ($assertActiveWorkspaceUser) {
    $assertActiveWorkspaceUser();
    abort_unless(session('account_role', session('role')) === 'cashier', 403);
    abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

    return Storage::disk('local')->response($payment->proof_path);
})->name('payments.proof');

Route::post('/invoices/{invoice}/customer-pickup', function (Invoice $invoice) use ($assertActiveWorkspaceUser) {
    $cashier = $assertActiveWorkspaceUser();
    abort_unless($cashier->role === 'cashier' && session('account_role', session('role')) === 'cashier', 403);

    $booking = \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $cashier) {
        $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
        abort_unless($lockedInvoice->status === 'paid', 422, 'Serah-terima hanya dapat dikonfirmasi setelah invoice lunas.');

        $booking = ServiceBooking::query()->lockForUpdate()->findOrFail($lockedInvoice->service_booking_id);
        abort_unless(
            $booking->pickup_type === 'self' && $booking->status === 'Siap diambil customer',
            422,
            'Kendaraan belum siap untuk dikonfirmasi pengambilannya.',
        );

        $booking->update(['status' => 'Sudah diambil customer']);
        ServiceProgress::create([
            'service_booking_id' => $booking->id,
            'updated_by' => $cashier->id,
            'status' => 'Sudah diambil customer',
            'note' => 'Kendaraan diserahkan kepada Customer oleh Kasir.',
            'progress_percent' => 100,
        ]);

        return $booking;
    });

    return back()->with('success', "Serah-terima {$booking->booking_code} dikonfirmasi.");
})->name('cashier.customer-pickup.confirm');

Route::post('/customer/invoices/{invoice}/demo-payments', function (Request $request, Invoice $invoice) use ($isPaymentDemoEnabled, $releaseVehicleAfterPayment) {
    abort_unless($isPaymentDemoEnabled(), 404);

    $user = User::where('email', session('user_email'))->first();
    if (! $user || ! $user->is_active) {
        return redirect()->route('login')->with('status', 'Silakan masuk untuk mencoba simulasi pembayaran.');
    }
    if ($user->role !== 'customer') {
        return redirect()->route('dashboard')->with('status', 'Simulasi pembayaran hanya tersedia untuk akun customer.');
    }
    if ($invoice->booking->user_id !== $user->id) {
        return redirect()->route('workspace.section', 'invoice')->with('status', 'Invoice ini bukan milik akun Anda.');
    }

    $data = $request->validate(['amount' => ['required', 'integer', 'min:1']]);
    \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $data, $releaseVehicleAfterPayment) {
        $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
        $remaining = max(0, (int) round((float) $lockedInvoice->grand_total - (float) $lockedInvoice->paid_total));
        if ($lockedInvoice->status === 'paid' || $remaining === 0) {
            throw ValidationException::withMessages(['payment' => 'Invoice ini sudah lunas.']);
        }
        if ((int) $data['amount'] > $remaining) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal melebihi sisa tagihan Rp '.number_format($remaining, 0, ',', '.').'.',
            ]);
        }
        if ($lockedInvoice->payments()->where('status', 'pending')->exists()) {
            throw ValidationException::withMessages(['payment' => 'Masih ada pembayaran yang sedang diproses untuk invoice ini.']);
        }

        Payment::create([
            'invoice_id' => $lockedInvoice->id,
            'method' => 'demo',
            'amount' => (int) $data['amount'],
            'status' => 'paid',
            'paid_at' => now(),
        ]);
        $paidTotal = $lockedInvoice->payments()->where('status', 'paid')->sum('amount');
        $lockedInvoice->update([
            'paid_total' => $paidTotal,
            'status' => $paidTotal >= $lockedInvoice->grand_total ? 'paid' : 'partial',
        ]);
        $releaseVehicleAfterPayment($lockedInvoice->fresh());
        if ($lockedInvoice->booking->user_id) {
            WorkshopNotification::create([
                'user_id' => $lockedInvoice->booking->user_id,
                'type' => 'demo_payment',
                'title' => 'Pembayaran DEMO disimulasikan',
                'body' => $lockedInvoice->invoice_number.' · '.($paidTotal >= $lockedInvoice->grand_total ? 'Alur lunas DEMO' : 'Pembayaran sebagian DEMO'),
            ]);
        }
    });

    return back()->with('success', 'Simulasi pembayaran DEMO berhasil. Status invoice diperbarui untuk mencoba alur berikutnya; tidak ada uang sungguhan yang diterima.');
})->name('customer.demo-payments.store');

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
    $gateway = app(MidtransSnapGateway::class);
    if (! $gateway->isConfigured()) {
        return back()->withErrors(['payment' => 'Checkout online belum aktif. Silakan hubungi Kasir untuk pembayaran langsung di bengkel.']);
    }
    $data = $request->validate(['amount' => ['required', 'integer', 'min:1']]);

    $payment = \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $data) {
        $lockedInvoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);
        $remaining = max(0, (int) round((float) $lockedInvoice->grand_total - (float) $lockedInvoice->paid_total));
        if ($lockedInvoice->status === 'paid' || $remaining === 0) {
            throw ValidationException::withMessages(['payment' => 'Invoice ini sudah lunas.']);
        }
        if ((int) $data['amount'] > $remaining) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal melebihi sisa tagihan Rp '.number_format($remaining, 0, ',', '.').'.',
            ]);
        }

        $pendingPayment = $lockedInvoice->payments()
            ->where('status', 'pending')
            ->lockForUpdate()
            ->first();
        if ($pendingPayment) {
            if ($pendingPayment->method === 'midtrans' && $pendingPayment->gateway_redirect_url) {
                return $pendingPayment;
            }
            throw ValidationException::withMessages(['payment' => 'Masih ada pembayaran yang sedang diproses untuk invoice ini.']);
        }

        $payment = Payment::create([
            'invoice_id' => $lockedInvoice->id,
            'method' => 'midtrans',
            'amount' => (int) $data['amount'],
            'status' => 'pending',
        ]);
        $payment->update([
            'gateway_order_id' => 'KG-'.$lockedInvoice->id.'-'.$payment->id.'-'.Str::upper(Str::random(8)),
        ]);

        return $payment;
    });

    if ($payment->gateway_redirect_url) {
        return redirect()->away($payment->gateway_redirect_url);
    }

    try {
        $redirectUrl = $gateway->createCheckout($payment, $invoice->loadMissing('booking.user'));
    } catch (\RuntimeException $exception) {
        $payment->update(['status' => 'failed', 'gateway_status' => 'checkout_creation_failed']);
        report($exception);

        return back()->withErrors(['payment' => 'Checkout Midtrans gagal dibuat. Coba kembali atau hubungi Kasir.']);
    }

    $payment->update([
        'gateway_redirect_url' => $redirectUrl,
        'gateway_status' => 'created',
    ]);

    return redirect()->away($redirectUrl);
})->name('customer.payments.store');

Route::post('/payments/midtrans/notification', function (Request $request) use ($releaseVehicleAfterPayment) {
    $gateway = app(MidtransSnapGateway::class);
    if (! $gateway->isConfigured()) {
        return response()->json(['message' => 'Payment gateway is not configured.'], 503);
    }

    $notification = $request->all();
    if (! $gateway->hasValidNotificationSignature($notification)) {
        return response()->json(['message' => 'Invalid notification signature.'], 403);
    }

    $orderId = $notification['order_id'];
    $payment = Payment::query()->where('gateway_order_id', $orderId)->first();
    if (! $payment || $payment->method !== 'midtrans') {
        return response()->json(['message' => 'Payment order was not found.'], 404);
    }

    try {
        $status = $gateway->getTransactionStatus($orderId);
    } catch (\RuntimeException $exception) {
        report($exception);

        return response()->json(['message' => 'Could not verify transaction status.'], 503);
    }

    $expectedAmountCents = (int) round((float) $payment->amount * 100);
    if (
        ($status['order_id'] ?? null) !== $orderId
        || (string) ($status['status_code'] ?? '') !== '200'
        || ($status['currency'] ?? null) !== 'IDR'
        || ! is_numeric($status['gross_amount'] ?? null)
        || (int) round((float) $status['gross_amount'] * 100) !== $expectedAmountCents
    ) {
        return response()->json(['message' => 'Transaction details did not match the invoice.'], 422);
    }

    $transactionStatus = strtolower((string) ($status['transaction_status'] ?? ''));
    $fraudStatus = strtolower((string) ($status['fraud_status'] ?? ''));
    $paid = $transactionStatus === 'settlement'
        || ($transactionStatus === 'capture' && $fraudStatus === 'accept');
    $failed = in_array($transactionStatus, ['deny', 'cancel', 'expire', 'failure'], true);
    $reversalStatus = in_array($transactionStatus, ['deny', 'cancel', 'expire', 'failure', 'refund', 'chargeback'], true);
    $partialAdjustmentStatus = in_array($transactionStatus, ['partial_refund', 'partial_chargeback'], true);

    \Illuminate\Support\Facades\DB::transaction(function () use ($payment, $status, $transactionStatus, $paid, $failed, $reversalStatus, $partialAdjustmentStatus, $releaseVehicleAfterPayment) {
        $lockedPayment = Payment::query()->lockForUpdate()->findOrFail($payment->id);
        $invoice = Invoice::query()->lockForUpdate()->findOrFail($lockedPayment->invoice_id);
        $gatewayFields = [
            'gateway_status' => $transactionStatus,
            'gateway_transaction_id' => $status['transaction_id'] ?? $lockedPayment->gateway_transaction_id,
        ];
        $notifyForReview = function (string $type, string $title) use ($invoice, $lockedPayment): void {
            $recipients = User::query()->whereIn('role', ['manager', 'cashier'])->get();
            if ($invoice->booking->user_id) {
                $recipients->push($invoice->booking->user);
            }
            $recipients->unique('id')->each(fn (User $recipient) => WorkshopNotification::create([
                'user_id' => $recipient->id,
                'type' => $type,
                'title' => $title,
                'body' => $invoice->invoice_number.' · Periksa transaksi Midtrans Rp '.number_format((float) $lockedPayment->amount, 0, ',', '.').'.',
            ]));
        };

        if ($paid && $lockedPayment->status !== 'reversed') {
            $alreadyPaid = $lockedPayment->status === 'paid';
            $lockedPayment->update(array_merge($gatewayFields, [
                'status' => 'paid',
                'reference_number' => $status['transaction_id'] ?? $lockedPayment->reference_number,
                'paid_at' => $lockedPayment->paid_at ?? now(),
            ]));

            if (! $alreadyPaid) {
                $paidTotal = (float) $invoice->payments()->where('status', 'paid')->sum('amount');
                $invoice->update([
                    'paid_total' => $paidTotal,
                    'status' => $paidTotal >= (float) $invoice->grand_total ? 'paid' : 'partial',
                ]);
                $releaseVehicleAfterPayment($invoice->fresh());

                if ($invoice->booking->user_id) {
                    WorkshopNotification::create([
                        'user_id' => $invoice->booking->user_id,
                        'type' => 'payment_recorded',
                        'title' => 'Pembayaran Midtrans berhasil',
                        'body' => $invoice->invoice_number.' · '.($paidTotal >= (float) $invoice->grand_total ? 'Lunas' : 'Pembayaran sebagian'),
                    ]);
                }
                User::where('role', 'cashier')->get()->each(fn (User $cashier) => WorkshopNotification::create([
                    'user_id' => $cashier->id,
                    'type' => 'payment_recorded',
                    'title' => 'Pembayaran online diterima',
                    'body' => $invoice->invoice_number.' · Rp '.number_format((float) $lockedPayment->amount, 0, ',', '.'),
                ]));
            }
        } elseif ($reversalStatus && $lockedPayment->status === 'paid') {
            $lockedPayment->update(array_merge($gatewayFields, ['status' => 'reversed']));
            $paidTotal = (float) $invoice->payments()->where('status', 'paid')->sum('amount');
            $invoice->update([
                'paid_total' => $paidTotal,
                'status' => $paidTotal >= (float) $invoice->grand_total
                    ? 'paid'
                    : ($paidTotal > 0 ? 'partial' : 'unpaid'),
            ]);

            $notifyForReview('payment_reversed', 'Transaksi Midtrans dibatalkan atau dikembalikan');
        } elseif ($partialAdjustmentStatus && $lockedPayment->status === 'paid') {
            $lockedPayment->update($gatewayFields);
            $notifyForReview('payment_adjustment_review', 'Penyesuaian transaksi Midtrans perlu diperiksa');
        } elseif ($lockedPayment->status === 'pending' && ($failed || $reversalStatus || $partialAdjustmentStatus)) {
            $lockedPayment->update(array_merge($gatewayFields, ['status' => 'failed']));
        } else {
            $lockedPayment->update($gatewayFields);
        }
    });

    return response()->json(['status' => 'ok']);
})->name('payments.midtrans.notification');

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
