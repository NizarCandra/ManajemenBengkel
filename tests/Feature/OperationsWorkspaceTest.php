<?php

namespace Tests\Feature;

use App\Models\User;
use App\Mail\ResetPasswordLink;
use App\Models\ServiceBooking;
use App\Models\ServiceCatalog;
use App\Models\WorkshopNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class OperationsWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_role_can_open_its_complete_workspace_menu(): void
    {
        $dashboardCopy = [
            'manager' => 'Seluruh bengkel dalam satu pandangan.',
            'cashier' => 'Semua pembayaran terkendali.',
            'mechanic' => 'Job dari Kasir, siap ditindaklanjuti.',
            'customer' => 'Kendaraanmu dalam pantauan.',
        ];
        $menus = [
            'manager' => ['dashboard', 'inventory', 'accounts', 'pricing', 'notifications'],
            'cashier' => ['dashboard', 'booking', 'assignment', 'invoice', 'payments', 'transactions', 'reports', 'receipt', 'notifications'],
            'mechanic' => ['jobs', 'pickup', 'service', 'delivery', 'notifications'],
            'customer' => ['booking', 'tracking', 'invoice', 'history', 'notifications'],
        ];

        foreach ($menus as $role => $sections) {
            $this->withSession(['role' => $role, 'user_name' => 'Test User'])
                ->get('/dashboard')->assertOk()->assertSee($dashboardCopy[$role])->assertSee('data-notification-link');

            foreach ($sections as $section) {
                $this->withSession(['role' => $role, 'user_name' => 'Test User'])
                    ->get('/workspace/'.$section)->assertOk();
            }
        }
    }

    public function test_notification_center_describes_alerts_for_each_role(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $customer = User::factory()->create(['role' => 'customer']);

        WorkshopNotification::create(['user_id' => $manager->id, 'type' => 'low_stock', 'title' => 'Stok sparepart menipis']);
        WorkshopNotification::create(['user_id' => $cashier->id, 'type' => 'new_booking', 'title' => 'Booking customer baru']);
        WorkshopNotification::create(['user_id' => $mechanic->id, 'type' => 'job_assigned', 'title' => 'Penugasan baru dari Kasir']);
        WorkshopNotification::create(['user_id' => $customer->id, 'type' => 'booking_progress', 'title' => 'Servis mobil selesai']);

        $this->withSession(['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email])
            ->get('/workspace/notifications')->assertOk()->assertSee('Stok sparepart menipis')->assertSee('Stok menipis');
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->get('/workspace/notifications')->assertOk()->assertSee('Booking customer baru')->assertSee('Booking baru');
        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email])
            ->get('/workspace/notifications')->assertOk()->assertSee('Penugasan baru dari Kasir')->assertSee('Penugasan baru');
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email])
            ->get('/workspace/notifications')->assertOk()->assertSee('Servis mobil selesai')->assertSee('Progres servis');
    }

    public function test_live_workspace_version_changes_when_another_role_creates_a_booking(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $customer = User::factory()->create(['role' => 'customer']);
        $managerSession = ['role' => 'manager', 'account_role' => 'manager', 'is_manager' => true, 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name];

        $initialResponse = $this->withSession($managerSession)
            ->get(route('workspace.live', 'dashboard'))
            ->assertOk()
            ->assertJsonStructure(['version', 'checked_at']);
        $initialVersion = $initialResponse->json('version');

        ServiceBooking::create([
            'booking_code' => 'BK-LIVE-001',
            'user_id' => $customer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => 'Servis rem',
            'complaint' => 'Rem terasa bergetar saat diinjak.',
            'pickup_type' => 'self',
            'status' => 'Menunggu persetujuan kasir',
        ]);

        $this->withSession($managerSession)
            ->get(route('workspace.live', 'dashboard'))
            ->assertOk()
            ->assertJson(fn ($json) => $json->where('version', fn ($version) => $version !== $initialVersion)->etc());

        $this->withSession(['role' => null, 'account_role' => null])->get(route('workspace.live', 'dashboard'))->assertUnauthorized();
        $this->withSession(['role' => 'customer', 'account_role' => 'customer'])
            ->get(route('workspace.live', 'jobs'))
            ->assertNotFound();
    }

    public function test_customer_can_create_a_pickup_booking(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $user = User::factory()->create(['role' => 'customer']);
        $response = $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_name' => $user->name, 'user_email' => $user->email])
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(), 'time' => '09:00',
                'service' => 'Servis AC', 'pickup' => 'pickup',
                'address' => 'Jl. Contoh No. 1', 'pickup_time' => '08:30',
                'complaint' => 'AC tidak dingin dan terdengar bunyi berisik.',
            ]);

        $response->assertRedirect('/workspace/tracking');
        $this->assertDatabaseHas('service_bookings', ['user_id' => $user->id, 'complaint' => 'AC tidak dingin dan terdengar bunyi berisik.']);
        $this->assertDatabaseHas('workshop_notifications', [
            'user_id' => $cashier->id,
            'type' => 'new_booking',
            'title' => 'Booking customer baru',
        ]);
        $this->assertDatabaseHas('service_bookings', ['user_id' => $user->id, 'status' => 'Menunggu persetujuan kasir']);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_name' => $user->name, 'user_email' => $user->email])->get('/workspace/tracking')
            ->assertSee('TRACKING BOOKING ASLI')
            ->assertSee('AC tidak dingin dan terdengar bunyi berisik.');
    }

    public function test_pickup_time_must_be_before_the_reserved_service_slot(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email])
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(),
                'time' => '09:00',
                'pickup' => 'pickup',
                'address' => 'Jl. Contoh 1',
                'pickup_time' => '09:00',
                'complaint' => 'Mesin terasa kurang bertenaga saat dipakai.',
            ])
            ->assertSessionHasErrors('pickup_time');
    }

    public function test_cashier_approves_online_booking_without_changing_customer_choices(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = User::factory()->create(['role' => 'customer']);

        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email, 'user_name' => $customer->name])
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(),
                'time' => '09:00',
                'pickup' => 'self',
                'complaint' => 'Mesin mengeluarkan bunyi saat dinyalakan.',
            ])
            ->assertRedirect('/workspace/tracking');

        $booking = ServiceBooking::where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('Menunggu persetujuan kasir', $booking->status);
        $this->withSession(['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name])
            ->post('/assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => User::factory()->create(['role' => 'mechanic'])->id])
            ->assertForbidden();

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name])
            ->get('/workspace/booking')
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('BOOKING OFFLINE / WALK-IN');

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->post(route('cashier.bookings.approve', $booking), [
                'pickup_type' => 'pickup',
                'pickup_address' => 'Nilai ini harus diabaikan',
                'pickup_time' => '08:00',
            ])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('service_bookings', [
            'id' => $booking->id,
            'pickup_type' => 'self',
            'pickup_address' => null,
            'pickup_time' => null,
            'status' => 'Menunggu penugasan mekanik',
        ]);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $customer->id, 'type' => 'booking_approved']);

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->post(route('cashier.bookings.offline'), [
                'customer_name' => 'Customer Walk-in',
                'customer_phone' => '081111222233',
                'service_date' => now()->addDay()->toDateString(),
                'service_time' => '10:00',
                'complaint' => 'Roda depan mengeluarkan suara berdecit.',
                'pickup_type' => 'self',
            ])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_bookings', [
            'user_id' => null,
            'customer_name' => 'Customer Walk-in',
            'customer_phone' => '081111222233',
            'booking_source' => 'offline',
            'status' => 'Menunggu penugasan mekanik',
        ]);
    }

    public function test_cashier_can_assign_a_mechanic_while_approving_a_customer_booking(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $customer = User::factory()->create(['role' => 'customer']);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-APPROVE-ASSIGN-001',
            'booking_source' => 'online',
            'user_id' => $customer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => 'Servis umum',
            'complaint' => 'Mesin terdengar kasar saat langsam.',
            'pickup_type' => 'self',
            'status' => 'Menunggu persetujuan kasir',
        ]);
        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email];

        $this->withSession($cashierSession)
            ->post(route('cashier.bookings.approve', $booking), ['mechanic_id' => $mechanic->id])
            ->assertRedirect(route('workspace.section', 'assignment'));

        $this->assertDatabaseHas('service_assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanic->id]);
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Menunggu servis']);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $mechanic->id, 'type' => 'job_assigned']);
        $assignment = $booking->fresh()->assignment;
        $this->assertSame(now()->addDay()->format('Y-m-d 09:00'), $assignment->service_scheduled_at->format('Y-m-d H:i'));
        $this->assertNull($assignment->pickup_scheduled_at);
        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email])
            ->get('/workspace/jobs')->assertOk()->assertSee($booking->booking_code);
    }

    public function test_guest_online_booking_reaches_cashier_mechanic_and_paid_invoice_without_creating_account(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $manager = User::factory()->create(['role' => 'manager']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $userCountBeforeGuestBooking = User::count();

        $this->get('/login')->assertOk();
        $this->get(route('booking.online'))->assertOk()->assertSee('BOOKING ONLINE TANPA AKUN');
        $response = $this->post(route('booking.store'), [
            'customer_name' => 'Budi Tanpa Akun',
            'customer_phone' => '081234567890',
            'customer_email' => 'budi.guest@example.test',
            'date' => now()->addDay()->toDateString(),
            'time' => '10:00',
            'complaint' => 'Mesin sulit dinyalakan saat pagi.',
            'pickup' => 'pickup',
            'address' => 'Jl. Merdeka No. 12',
            'pickup_time' => '08:45',
            'note' => 'Hubungi sebelum datang.',
        ]);

        $booking = ServiceBooking::where('customer_phone', '081234567890')->firstOrFail();
        $this->assertSame($userCountBeforeGuestBooking, User::count());
        $this->assertNull($booking->user_id);
        $this->assertSame('pickup', $booking->pickup_type);
        $this->assertSame('081234567890', $booking->customer_phone);
        $response->assertRedirect();
        $statusUrl = $response->headers->get('Location');
        $this->get($statusUrl)->assertOk()->assertSee($booking->booking_code)->assertSee('Budi Tanpa Akun');

        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name];
        $this->withSession($cashierSession)->get('/workspace/booking')
            ->assertOk()
            ->assertSee('Budi Tanpa Akun')
            ->assertSee('Jl. Merdeka No. 12')
            ->assertSee('08:45');

        $this->withSession($cashierSession)->post(route('cashier.bookings.approve', $booking))->assertSessionHas('success');
        $this->assertDatabaseHas('service_bookings', [
            'id' => $booking->id,
            'status' => 'Menunggu penugasan mekanik',
            'pickup_type' => 'pickup',
            'pickup_address' => 'Jl. Merdeka No. 12',
            'pickup_time' => '08:45',
        ]);

        $this->withSession($cashierSession)
            ->post('/assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanic->id])
            ->assertSessionHas('success');
        $assignment = $booking->fresh()->assignment;
        $mechanicSession = ['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email, 'user_name' => $mechanic->name];
        foreach (['Mekanik menuju lokasi', 'Kendaraan dijemput', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai', 'Sudah selesai'] as $status) {
            $this->withSession($mechanicSession)->post(route('assignments.status', $assignment), ['status' => $status])->assertSessionHas('success');
        }

        $this->withSession($cashierSession)->post(route('invoices.store'), [
            'service_booking_id' => $booking->id,
            'labor_total' => 100000,
            'parts_total' => 0,
        ])->assertSessionHas('success');
        $invoice = $booking->fresh()->invoice;
        $this->assertSame('130000.00', $invoice->grand_total);
        $this->withSession($cashierSession)->get('/workspace/transactions')->assertOk()->assertSee('Budi Tanpa Akun');
        $this->withSession($cashierSession)->post(route('payments.store', $invoice), [
            'method' => 'cash',
            'amount' => 130000,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid', 'paid_total' => 130000]);
        $this->assertSame($userCountBeforeGuestBooking, User::count());
        $this->get($statusUrl)->assertOk()->assertSee('Lunas')->assertSee($invoice->invoice_number);
    }

    public function test_manager_can_add_parts_and_record_stock_movements(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $session = ['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name];

        $this->withSession($session)->post(route('manager.spare-parts.store'), [
            'sku' => 'OIL-TEST-01',
            'name' => 'Oli mesin test',
            'unit' => 'botol',
            'purchase_price' => 50000,
            'selling_price' => 65000,
            'stock' => 4,
            'minimum_stock' => 2,
        ])->assertSessionHas('success');

        $part = \App\Models\SparePart::where('sku', 'OIL-TEST-01')->firstOrFail();
        $this->withSession($session)->post(route('manager.spare-parts.stock', $part), [
            'direction' => 'in',
            'quantity' => 3,
            'note' => 'Pembelian baru',
        ])->assertSessionHas('success');
        $this->assertSame(7, $part->fresh()->stock);

        $this->withSession($session)->post(route('manager.spare-parts.stock', $part), [
            'direction' => 'out',
            'quantity' => 5,
            'note' => 'Dipakai untuk servis',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('workshop_notifications', [
            'user_id' => $manager->id,
            'type' => 'low_stock',
            'title' => 'Stok sparepart menipis',
        ]);

        $this->withSession($session)->post(route('manager.spare-parts.stock', $part->fresh()), [
            'direction' => 'out',
            'quantity' => 8,
        ])->assertSessionHasErrors('quantity');

        $this->withSession($session)->get('/workspace/inventory')
            ->assertOk()
            ->assertSee('Oli mesin test')
            ->assertSee('Pembelian baru')
            ->assertSee($manager->name);
    }

    public function test_manager_can_block_change_password_and_delete_only_unused_accounts(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier', 'password' => 'kasir123']);
        $unusedCustomer = User::factory()->create(['role' => 'customer']);
        $customerWithHistory = User::factory()->create(['role' => 'customer']);
        ServiceBooking::create([
            'booking_code' => 'BK-ACCOUNT-HISTORY',
            'user_id' => $customerWithHistory->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => 'Servis umum',
            'complaint' => 'Mesin terdengar kasar saat langsam.',
            'pickup_type' => 'self',
        ]);
        $managerSession = ['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name];

        $this->withSession($managerSession)->get('/workspace/accounts')
            ->assertOk()
            ->assertSee('Manajemen akun')
            ->assertSee($cashier->email)
            ->assertSee('Blokir')
            ->assertSee('Riwayat tersimpan; gunakan blokir');
        $this->withSession($managerSession)->post(route('manager.accounts.status', $manager), ['is_active' => 0])->assertSessionHasErrors('account');
        $this->withSession($managerSession)->delete(route('manager.accounts.delete', $manager))->assertSessionHasErrors('account');

        $this->withSession($managerSession)->post(route('manager.accounts.status', $cashier), ['is_active' => 0])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['id' => $cashier->id, 'is_active' => false]);
        $this->post('/login', ['email' => $cashier->email, 'password' => 'kasir123'])
            ->assertSessionHasErrors('email');
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->get('/dashboard')->assertForbidden();

        $this->withSession($managerSession)->post(route('manager.accounts.status', $cashier), ['is_active' => 1])
            ->assertSessionHas('success');
        $this->withSession($managerSession)->post(route('manager.accounts.password', $cashier), [
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ])->assertSessionHas('success');
        $this->post('/login', ['email' => $cashier->email, 'password' => 'password-baru-123'])
            ->assertRedirect('/dashboard');

        $this->withSession($managerSession)->delete(route('manager.accounts.delete', $unusedCustomer))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $unusedCustomer->id]);
        $this->withSession($managerSession)->delete(route('manager.accounts.delete', $customerWithHistory))
            ->assertSessionHasErrors('account');
        $this->assertDatabaseHas('users', ['id' => $customerWithHistory->id]);
    }

    public function test_manager_account_list_searches_and_shows_ten_accounts_per_page(): void
    {
        $manager = User::factory()->create(['name' => 'Manager Paging', 'role' => 'manager']);
        foreach (range(1, 23) as $index) {
            User::factory()->create([
                'name' => 'Paging Customer '.$index,
                'email' => 'paging-customer-'.$index.'@example.test',
                'role' => 'customer',
            ]);
        }
        $managerSession = ['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name];

        $firstPage = $this->withSession($managerSession)->get('/workspace/accounts');
        $firstPage->assertOk()->assertSee('24 akun')->assertSee('halaman 1 dari 3')->assertSee('Paging Customer 1');
        $this->assertSame(10, substr_count($firstPage->getContent(), 'class="account-item"'));

        $secondPage = $this->withSession($managerSession)->get('/workspace/accounts?page=2');
        $secondPage->assertOk()->assertSee('halaman 2 dari 3')->assertSee('page=3');
        $this->assertSame(10, substr_count($secondPage->getContent(), 'class="account-item"'));

        $searchResults = $this->withSession($managerSession)->get('/workspace/accounts?q=paging-customer-2');
        $searchResults->assertOk()->assertSee('paging-customer-2@example.test')->assertDontSee('paging-customer-19@example.test');
        $this->assertSame(5, substr_count($searchResults->getContent(), 'class="account-item"'));
    }

    public function test_seeded_mechanic_one_and_two_are_available_for_selection(): void
    {
        $this->seed();
        $this->assertDatabaseHas('users', ['email' => 'mekanik1@bengkel.test', 'name' => 'Mekanik 1', 'role' => 'mechanic']);
        $this->assertDatabaseHas('users', ['email' => 'mekanik2@bengkel.test', 'name' => 'Mekanik 2', 'role' => 'mechanic']);
        $mechanicOne = User::where('email', 'mekanik1@bengkel.test')->firstOrFail();
        $mechanicTwo = User::where('email', 'mekanik2@bengkel.test')->firstOrFail();
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('password123', $mechanicOne->password));
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('password123', $mechanicTwo->password));
        foreach (['mekanik1@bengkel.test', 'mekanik2@bengkel.test'] as $email) {
            $this->post('/login', ['email' => $email, 'password' => 'password123'])
                ->assertRedirect('/dashboard')
                ->assertSessionHas('account_role', 'mechanic');
        }
        $manager = User::where('email', 'manager@bengkel.test')->firstOrFail();
        $cashier = User::where('email', 'kasir@bengkel.test')->firstOrFail();

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name])
            ->get('/workspace/assignment')
            ->assertOk()
            ->assertSee('Mekanik 1 · mekanik1@bengkel.test')
            ->assertSee('Mekanik 2 · mekanik2@bengkel.test');
    }

    public function test_approved_booking_job_only_appears_for_the_selected_mechanic(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $mechanicOne = User::factory()->create(['name' => 'Mekanik 1', 'role' => 'mechanic']);
        $mechanicTwo = User::factory()->create(['name' => 'Mekanik 2', 'role' => 'mechanic']);
        $customer = User::factory()->create(['role' => 'customer']);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-DISPATCH-001',
            'user_id' => $customer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => 'Servis rem',
            'complaint' => 'Rem berbunyi ketika diinjak.',
            'pickup_type' => 'self',
            'status' => 'Menunggu penugasan mekanik',
        ]);

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name])
            ->post('/assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanicOne->id])
            ->assertSessionHas('success');

        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanicOne->id, 'user_email' => $mechanicOne->email, 'user_name' => $mechanicOne->name])
            ->get('/workspace/jobs')
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Terima unit dan mulai pemeriksaan')
            ->assertSee('Buka pekerjaan servis');
        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanicTwo->id, 'user_email' => $mechanicTwo->email, 'user_name' => $mechanicTwo->name])
            ->get('/workspace/jobs')->assertOk()->assertDontSee($booking->booking_code);
    }

    public function test_customer_booking_uses_account_role_when_role_is_stale(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $this->withSession(['role' => 'manager', 'account_role' => 'customer', 'user_name' => $user->name, 'user_email' => $user->email])
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(),
                'time' => '10:00',
                'service' => 'Servis sesuai keluhan',
                'pickup' => 'self',
                'complaint' => 'Kendaraan bergetar saat kecepatan 80 km/jam.',
            ])
            ->assertRedirect('/workspace/tracking');

        $this->assertDatabaseHas('service_bookings', [
            'user_id' => $user->id,
            'complaint' => 'Kendaraan bergetar saat kecepatan 80 km/jam.',
        ]);
    }

    public function test_guest_booking_requires_customer_contact_details_without_login(): void
    {
        $this->post('/booking', [
            'date' => now()->addDay()->toDateString(),
            'time' => '10:30',
            'service' => 'Servis sesuai keluhan',
            'pickup' => 'self',
            'complaint' => 'Kendaraan bergetar saat kecepatan 80 km/jam.',
        ])->assertSessionHasErrors(['customer_name', 'customer_phone']);
    }

    public function test_manager_and_mechanic_workspaces_are_separate(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $this->post('/login', ['email' => $manager->email, 'password' => 'password'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('role', 'manager')
            ->assertSessionHas('account_role', 'manager');
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Seluruh bengkel dalam satu pandangan.')
            ->assertSee('role-preview');
        $this->get('/workspace/jobs')->assertNotFound();
        $this->get('/workspace/assignment')->assertNotFound();
        $this->assertDatabaseHas('users', ['id' => $manager->id, 'role' => 'manager']);
        $this->assertSame(1, User::whereIn('role', ['manager', 'owner'])->count());

        $this->post('/login', ['email' => $mechanic->email, 'password' => 'password'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('account_role', 'mechanic');
        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Job dari Kasir, siap ditindaklanjuti.')
            ->assertDontSee('Manajemen Stok');
        $this->get('/workspace/assignment')->assertNotFound();

    }

    public function test_manager_can_monitor_cashier_role_without_dispatch_permission(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $managerSession = ['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name];

        $this->withSession($managerSession)->post('/dashboard/role', ['role' => 'cashier'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('account_role', 'manager')
            ->assertSessionHas('preview_role', 'cashier');
        $this->get('/dashboard')->assertOk()->assertSee('Pemantauan Kasir');
        $this->get('/workspace/assignment')
            ->assertOk()
            ->assertSee('Manager sedang memantau penugasan')
            ->assertDontSee('name="service_booking_id"');
        $this->assertDatabaseHas('users', ['id' => $manager->id, 'role' => 'manager']);
    }

    public function test_seeder_keeps_one_manager_and_preserves_registered_legacy_customer_data(): void
    {
        $legacyManager = User::factory()->create(['email' => 'manajer@bengkel.com', 'role' => 'customer']);
        $registeredCustomer = User::factory()->create(['email' => 'pelanggan@bengkel.com', 'role' => 'customer']);
        ServiceBooking::create([
            'booking_code' => 'BK-LEGACY-CUSTOMER-001',
            'user_id' => $registeredCustomer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => 'Servis umum',
            'complaint' => 'Mesin bergetar saat langsam.',
            'pickup_type' => 'self',
        ]);

        $this->seed();

        $this->assertDatabaseMissing('users', ['id' => $legacyManager->id]);
        $this->assertDatabaseHas('users', ['id' => $registeredCustomer->id, 'email' => 'pelanggan@bengkel.com', 'role' => 'customer']);
        $this->assertDatabaseHas('service_bookings', ['booking_code' => 'BK-LEGACY-CUSTOMER-001', 'user_id' => $registeredCustomer->id]);
        $this->assertDatabaseHas('users', ['email' => 'manager@bengkel.test', 'role' => 'manager']);
        $this->assertSame(1, User::whereIn('role', ['manager', 'owner'])->count());
    }

    public function test_forgot_password_page_and_email_request_work(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'reset@bengkel.test']);

        $this->get('/forgot-password')->assertOk()->assertSee('Lupa password?');
        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status', 'Jika email terdaftar, tautan ubah password sudah dikirim.');

        Mail::assertSent(ResetPasswordLink::class, function (ResetPasswordLink $mail) use ($user) {
            return $mail->hasTo($user->email);
        });
    }

    public function test_booking_assignment_service_invoice_and_payment_are_connected(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = User::factory()->create(['role' => 'customer']);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-FLOW-001',
            'user_id' => $customer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => 'Servis AC',
            'complaint' => 'AC kendaraan tidak dingin.',
            'booking_source' => 'offline',
            'pickup_type' => 'pickup',
            'pickup_address' => 'Jl. Contoh 1',
            'pickup_time' => '08:30',
            'status' => 'Menunggu penugasan mekanik',
        ]);

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->post('/assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanic->id])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanic->id]);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $mechanic->id, 'type' => 'job_assigned']);
        $scheduledAssignment = $booking->fresh()->assignment;
        $this->assertSame(now()->addDay()->format('Y-m-d 08:30'), $scheduledAssignment->pickup_scheduled_at->format('Y-m-d H:i'));
        $this->assertSame(now()->addDay()->format('Y-m-d 09:00'), $scheduledAssignment->service_scheduled_at->format('Y-m-d H:i'));

        $assignmentId = $booking->fresh()->assignment->id;
        $mechanicSession = ['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email, 'user_name' => $mechanic->name];
        $this->withSession($mechanicSession)
            ->post("/assignments/{$assignmentId}/status", ['status' => 'Sampai bengkel'])
            ->assertSessionHasErrors('status');

        foreach (['Mekanik menuju lokasi', 'Kendaraan dijemput', 'Sampai bengkel', 'Sedang dikerjakan', 'QC selesai', 'Sudah selesai'] as $status) {
            $this->withSession($mechanicSession)
                ->post("/assignments/{$assignmentId}/status", ['status' => $status, 'note' => 'Pembaruan '.$status])
                ->assertSessionHas('success');
        }
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $cashier->id, 'type' => 'service_completed']);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $customer->id, 'type' => 'booking_progress']);
        $this->assertDatabaseMissing('workshop_notifications', ['user_id' => $manager->id, 'type' => 'booking_progress']);
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_email' => $cashier->email])
            ->post('/invoices', ['service_booking_id' => $booking->id, 'labor_total' => 100000, 'parts_total' => 150000])
            ->assertSessionHas('success');
        $invoice = $booking->fresh()->invoice;
        $this->assertSame('280000.00', $invoice->grand_total);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $customer->id, 'type' => 'invoice_issued']);

        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email, 'user_name' => $customer->name])
            ->get('/workspace/invoice')->assertOk()->assertSee($invoice->invoice_number);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email])
            ->post("/customer/invoices/{$invoice->id}/payments", ['method' => 'qris', 'amount' => 280000, 'reference_number' => 'QRIS-TEST-001'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'unpaid', 'paid_total' => 0]);
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoice->id, 'status' => 'pending', 'amount' => 280000]);
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Sudah selesai']);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $cashier->id, 'type' => 'payment_verification']);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email])
            ->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Pembayaran menunggu verifikasi')
            ->assertDontSee('Invoice sudah lunas.');
        $pendingPaymentId = $invoice->fresh()->payments()->where('status', 'pending')->value('id');
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->post("/payments/{$pendingPaymentId}/confirm")
            ->assertSessionHas('success');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid', 'paid_total' => 280000]);
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Menunggu mekanik antar']);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $mechanic->id, 'type' => 'delivery_ready']);
        foreach (['Mekanik menuju rumah', 'Kendaraan diantar'] as $status) {
            $this->withSession($mechanicSession)
                ->post("/assignments/{$assignmentId}/status", ['status' => $status, 'note' => 'Pembaruan '.$status])
                ->assertSessionHas('success');
        }
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Kendaraan diantar']);
        $this->assertNotNull($booking->fresh()->assignment->delivery_scheduled_at);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email, 'user_name' => $customer->name])
            ->get('/workspace/tracking')
            ->assertOk()
            ->assertSee('Riwayat pembaruan')
            ->assertSee('Pembaruan Kendaraan diantar');
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $customer->id, 'type' => 'payment_recorded']);
        $this->withSession(['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Uang diterima bulan ini')
            ->assertSee('Rp 280.000');

        $this->assertTrue(WorkshopNotification::where('user_id', $customer->id)->whereNull('read_at')->exists());
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email])
            ->get('/workspace/notifications')
            ->assertOk()
            ->assertDontSee('Tandai dibaca');
        $this->assertFalse(WorkshopNotification::where('user_id', $customer->id)->whereNull('read_at')->exists());
    }

    public function test_cashier_can_create_an_invoice_for_a_walk_in_customer(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $catalog = ServiceCatalog::create([
            'code' => 'GANTI-OLI',
            'name' => 'Ganti oli mesin',
            'labor_price' => 85000,
            'spare_part_quantity' => 0,
            'is_active' => true,
        ]);

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->post(route('cashier.invoices.offline'), [
                'customer_name' => 'Budi Walk In',
                'customer_phone' => '081234567890',
                'service_catalog_id' => $catalog->id,
                'note' => 'Ganti oli di tempat.',
            ])
            ->assertRedirect(route('workspace.section', 'payments'));

        $this->assertDatabaseHas('service_bookings', [
            'booking_source' => 'offline',
            'customer_name' => 'Budi Walk In',
            'service_catalog_id' => $catalog->id,
            'status' => 'Sudah selesai',
        ]);
        $this->assertDatabaseHas('invoices', ['labor_total' => 85000, 'status' => 'unpaid']);
    }

    public function test_customer_booking_is_visible_across_manager_cashier_and_mechanic_workflows(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $customer = User::factory()->create(['role' => 'customer']);

        $booking = ServiceBooking::create([
            'booking_code' => 'BK-ROLE-FLOW-001',
            'user_id' => $customer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:15',
            'service' => 'Servis rem',
            'complaint' => 'Rem terasa blong saat pengereman.',
            'pickup_type' => 'self',
            'status' => 'Menunggu persetujuan kasir',
        ]);

        $this->withSession(['role' => 'manager', 'account_role' => 'manager', 'is_manager' => true, 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name])
            ->get('/workspace/dashboard')
            ->assertOk()
            ->assertSee($booking->booking_code);

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name])
            ->get('/workspace/assignment')
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('MENUNGGU PERSETUJUAN');

        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email, 'user_name' => $mechanic->name])
            ->get('/workspace/jobs')
            ->assertOk();

        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Menunggu persetujuan kasir']);
    }

    public function test_public_landing_page_and_slot_capacity_are_available(): void
    {
        $date = now()->addDay()->toDateString();
        $this->get('/')
            ->assertOk()
            ->assertSee('Servis mobil terasa lebih pasti.')
            ->assertSee('application/ld+json');

        foreach (range(1, 3) as $index) {
            ServiceBooking::create([
                'booking_code' => 'BK-SLOT-'.$index,
                'customer_name' => 'Customer '.$index,
                'customer_phone' => '0812345678'.$index,
                'booking_source' => 'online',
                'service_date' => $date,
                'service_time' => '09:00',
                'service' => 'Servis umum',
                'complaint' => 'Pemeriksaan kendaraan rutin.',
                'pickup_type' => 'self',
            ]);
        }

        $this->get(route('booking.slots', ['date' => $date]))
            ->assertOk()
            ->assertJsonPath('slots.1.value', '09:00')
            ->assertJsonPath('slots.1.available', false);
        $this->post(route('booking.store'), [
            'customer_name' => 'Customer Baru',
            'customer_phone' => '08123456789',
            'date' => $date,
            'time' => '09:00',
            'pickup' => 'self',
            'complaint' => 'Mesin terasa kurang bertenaga.',
        ])->assertSessionHasErrors('time');
    }

    public function test_only_cashier_can_export_excel_and_pdf_reports(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $manager = User::factory()->create(['role' => 'manager']);
        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email];

        $this->withSession($cashierSession)->get(route('cashier.reports.export', 'excel'))
            ->assertOk()
            ->assertHeader('content-type', 'application/vnd.ms-excel; charset=UTF-8');
        $this->withSession($cashierSession)->get(route('cashier.reports.export', 'pdf'))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->withSession(['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email])
            ->get(route('cashier.reports.export', 'pdf'))
            ->assertForbidden();
    }

    public function test_password_can_be_reset_through_a_valid_email_token(): void
    {
        $user = User::factory()->create(['email' => 'manager@bengkel.test', 'role' => 'manager', 'password' => 'manager123']);
        $token = Password::broker()->createToken($user);
        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertRedirect('/login');

        $this->post('/login', ['email' => 'manager@bengkel.test', 'password' => 'password-baru'])
            ->assertRedirect('/dashboard');
    }
}
