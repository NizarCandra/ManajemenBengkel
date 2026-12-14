<?php

namespace Tests\Feature;

use App\Models\User;
use App\Mail\ResetPasswordLink;
use App\Models\ServiceBooking;
use App\Models\ServiceAssignment;
use App\Models\ServiceCatalog;
use App\Models\ServicePartRequest;
use App\Models\ServiceWorkRequest;
use App\Models\SparePart;
use App\Models\WorkshopNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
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
            'customer' => 'Booking dan servis kendaraan dalam satu tempat.',
        ];
        $menus = [
            'manager' => ['dashboard', 'inventory', 'accounts', 'pricing', 'payment-settings', 'notifications'],
            'cashier' => ['dashboard', 'booking', 'invoice', 'payments', 'transactions', 'reports', 'receipt', 'notifications'],
            'mechanic' => ['dashboard', 'jobs', 'history', 'notifications'],
            'customer' => ['booking', 'tracking', 'invoice', 'history', 'notifications'],
        ];

        foreach ($menus as $role => $sections) {
            $this->withSession(['role' => $role, 'user_name' => 'Test User'])
                ->get('/dashboard')->assertOk()->assertSee($dashboardCopy[$role])->assertSee('data-notification-link');

            if ($role === 'mechanic') {
                $this->withSession(['role' => $role, 'user_name' => 'Test User'])
                    ->get('/dashboard')
                    ->assertSee('Job Saya')
                    ->assertSee('Riwayat Job');
            }
            if ($role === 'customer') {
                $this->withSession(['role' => $role, 'user_name' => 'Test User'])
                    ->get('/dashboard')
                    ->assertSee('Booking Servis')
                    ->assertSee('Status Servis')
                    ->assertSee('Tagihan & Pembayaran')
                    ->assertSee('Riwayat Servis');
            }

            foreach ($sections as $section) {
                $this->withSession(['role' => $role, 'user_name' => 'Test User'])
                    ->get('/workspace/'.$section)->assertOk();
            }
        }

        $mechanicSession = ['role' => 'mechanic', 'account_role' => 'mechanic', 'user_name' => 'Test User'];
        $this->withSession($mechanicSession)
            ->get('/workspace/pickup')
            ->assertRedirect(route('workspace.section', ['section' => 'jobs', 'phase' => 'pickup']));
        $this->withSession($mechanicSession)
            ->get('/workspace/service')
            ->assertRedirect(route('workspace.section', ['section' => 'jobs', 'phase' => 'service']));
        $this->withSession($mechanicSession)
            ->get('/workspace/delivery')
            ->assertRedirect(route('workspace.section', ['section' => 'jobs', 'phase' => 'delivery']));

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier'])
            ->get('/workspace/assignment')
            ->assertRedirect(route('workspace.section', 'booking'));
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

    public function test_customer_workspace_shows_real_empty_states_before_the_first_booking(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $customerSession = ['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email];

        $this->withSession($customerSession)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Servis berjalan')
            ->assertSee('Buat booking servis')
            ->assertDontSee('Doni Saputra')
            ->assertDontSee('15:30');
        $this->withSession($customerSession)
            ->get('/workspace/tracking')
            ->assertOk()
            ->assertSee('Belum ada kendaraan yang sedang diproses.')
            ->assertDontSee('Rp 280.000');
        $this->withSession($customerSession)
            ->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('BELUM ADA TAGIHAN')
            ->assertDontSee('Rp 280.000');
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
        $customerSession = ['role' => 'customer', 'account_role' => 'customer', 'user_name' => $user->name, 'user_email' => $user->email];
        $this->withSession($customerSession)->get('/booking')
            ->assertOk()
            ->assertSee('BOOKING ONLINE CUSTOMER')
            ->assertSee('data-booking-form', false);
        $response = $this->withSession($customerSession)
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(), 'time' => '10:00',
                'service' => 'Servis AC', 'pickup' => 'pickup',
                'address' => 'Jl. Contoh No. 1', 'pickup_time' => '08:00',
                'complaint' => 'AC tidak dingin dan terdengar bunyi berisik.',
            ]);

        $response->assertRedirect('/workspace/tracking');
        $booking = ServiceBooking::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('AC tidak dingin dan terdengar bunyi berisik.', $booking->complaint);
        $this->assertDatabaseHas('workshop_notifications', [
            'user_id' => $cashier->id,
            'type' => 'new_booking',
            'title' => 'Booking customer baru',
        ]);
        $this->assertDatabaseHas('service_bookings', ['user_id' => $user->id, 'status' => 'Menunggu persetujuan kasir']);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_name' => $user->name, 'user_email' => $user->email])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('AC tidak dingin dan terdengar bunyi berisik.');
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_name' => $user->name, 'user_email' => $user->email])->get('/workspace/tracking')
            ->assertSee('STATUS SERVIS')
            ->assertSee($booking->booking_code)
            ->assertSee('AC tidak dingin dan terdengar bunyi berisik.');
    }

    public function test_pickup_time_must_be_at_least_two_hours_before_the_service_slot(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email])
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(),
                'time' => '10:00',
                'pickup' => 'pickup',
                'address' => 'Jl. Contoh 1',
                'pickup_time' => '09:00',
                'complaint' => 'Mesin terasa kurang bertenaga saat dipakai.',
            ])
            ->assertSessionHasErrors('pickup_time');
    }

    public function test_mechanic_part_request_requires_customer_approval_before_completion_and_is_invoiced_once(): void
    {
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $customer = User::factory()->create(['role' => 'customer']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $part = SparePart::create([
            'sku' => 'FILTER-TEST',
            'name' => 'Filter oli mesin test',
            'unit' => 'pcs',
            'purchase_price' => 15000,
            'selling_price' => 25000,
            'stock' => 5,
            'minimum_stock' => 1,
        ]);
        $catalogPart = SparePart::create([
            'sku' => 'GASKET-TEST',
            'name' => 'Gasket test',
            'unit' => 'pcs',
            'purchase_price' => 5000,
            'selling_price' => 10000,
            'stock' => 4,
            'minimum_stock' => 1,
        ]);
        $catalog = ServiceCatalog::create([
            'code' => 'SERVIS-PART-APPROVAL-TEST',
            'name' => 'Servis dengan paket sparepart',
            'labor_price' => 100000,
            'spare_part_id' => $catalogPart->id,
            'spare_part_quantity' => 1,
            'is_active' => true,
        ]);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-PART-APPROVAL-001',
            'user_id' => $customer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '10:00',
            'service_catalog_id' => $catalog->id,
            'service' => $catalog->name,
            'complaint' => 'Mesin membutuhkan pemeriksaan lanjutan.',
            'pickup_type' => 'self',
            'status' => 'Sedang dikerjakan',
        ]);
        $assignment = ServiceAssignment::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'status' => 'Sedang dikerjakan',
        ]);
        $mechanicSession = ['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email];
        $customerSession = ['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email];

        $this->withSession($mechanicSession)->get('/workspace/jobs')
            ->assertOk()
            ->assertSee('Filter oli mesin test')
            ->assertSee('Minta persetujuan Customer');
        $this->withSession($mechanicSession)->post(route('assignments.part-requests.store', $assignment), [
            'spare_part_id' => $part->id,
            'quantity' => 2,
        ])->assertSessionHas('success');

        $partRequest = ServicePartRequest::where('service_booking_id', $booking->id)->firstOrFail();
        $rejectedPart = SparePart::create([
            'sku' => 'COOLANT-REJECT-TEST',
            'name' => 'Coolant test',
            'unit' => 'botol',
            'purchase_price' => 20000,
            'selling_price' => 35000,
            'stock' => 3,
            'minimum_stock' => 1,
        ]);
        $this->withSession($mechanicSession)->post(route('assignments.part-requests.store', $assignment), [
            'spare_part_id' => $rejectedPart->id,
            'quantity' => 1,
        ])->assertSessionHas('success');
        $rejectedRequest = ServicePartRequest::where('service_booking_id', $booking->id)
            ->where('spare_part_id', $rejectedPart->id)
            ->firstOrFail();
        $this->assertSame(5, $part->fresh()->stock);
        $this->assertDatabaseHas('workshop_notifications', [
            'user_id' => $customer->id,
            'type' => 'part_approval',
            'body' => 'BK-PART-APPROVAL-001 · Filter oli mesin test × 2 · Rp 50.000',
        ]);
        $this->withSession($mechanicSession)->post(route('assignments.status', $assignment), [
            'status' => 'QC selesai',
        ])->assertSessionHasErrors('status');
        $this->withSession($mechanicSession)->post(route('assignments.status', $assignment), [
            'status' => 'Sudah selesai',
        ])->assertSessionHasErrors('status');
        $this->withSession($customerSession)->get('/workspace/tracking')
            ->assertOk()
            ->assertSee('Filter oli mesin test')
            ->assertSee('Setujui sparepart');
        $this->withSession($customerSession)->post(route('customer.part-requests.decision', $rejectedRequest), [
            'decision' => 'reject',
        ])->assertSessionHas('success');
        $this->assertSame('rejected', $rejectedRequest->fresh()->status);
        $this->assertSame(3, $rejectedPart->fresh()->stock);

        $this->withSession($customerSession)->post(route('customer.part-requests.decision', $partRequest), [
            'decision' => 'approve',
        ])->assertSessionHas('success');

        $this->assertSame('approved', $partRequest->fresh()->status);
        $this->assertSame(3, $part->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'spare_part_id' => $part->id,
            'type' => 'stock_out',
            'quantity' => 2,
            'reference_type' => 'service_part_request',
            'reference_id' => $partRequest->id,
        ]);
        $this->assertDatabaseHas('workshop_notifications', [
            'user_id' => $mechanic->id,
            'type' => 'part_decision',
            'title' => 'Sparepart disetujui Customer',
        ]);

        $this->withSession($mechanicSession)->post(route('assignments.status', $assignment), [
            'status' => 'Sudah selesai',
        ])->assertSessionHas('success');
        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email];
        $this->withSession($cashierSession)->post(route('invoices.store'), [
            'service_booking_id' => $booking->id,
            'labor_total' => 100000,
            'parts_total' => 0,
        ])->assertSessionHas('success');

        $invoice = $booking->fresh()->invoice;
        $this->assertSame('160000.00', $invoice->grand_total);
        $this->assertSame(3, $part->fresh()->stock);
        $this->assertSame(3, $catalogPart->fresh()->stock);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'spare_part_id' => $part->id,
            'description' => 'Filter oli mesin test',
            'quantity' => 2,
            'unit_price' => 25000,
            'line_total' => 50000,
        ]);
        $this->assertDatabaseMissing('invoice_items', [
            'invoice_id' => $invoice->id,
            'spare_part_id' => $rejectedPart->id,
        ]);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'spare_part_id' => $catalogPart->id,
            'description' => 'Gasket test',
            'quantity' => 1,
            'unit_price' => 10000,
            'line_total' => 10000,
        ]);
        $this->assertSame($invoice->id, $partRequest->fresh()->invoice_id);
        $this->withSession($customerSession)->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Filter oli mesin test')
            ->assertSee('Rincian item invoice');
    }

    public function test_guest_customer_can_approve_part_request_from_signed_booking_status_link(): void
    {
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $part = SparePart::create([
            'sku' => 'COOLANT-TEST',
            'name' => 'Coolant radiator test',
            'unit' => 'botol',
            'purchase_price' => 20000,
            'selling_price' => 35000,
            'stock' => 3,
            'minimum_stock' => 1,
        ]);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-GUEST-PART-001',
            'customer_name' => 'Customer Tamu',
            'customer_phone' => '08123456789',
            'booking_source' => 'online',
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis umum',
            'complaint' => 'Coolant terlihat berkurang.',
            'pickup_type' => 'self',
            'status' => 'Sedang dikerjakan',
        ]);
        $assignment = ServiceAssignment::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'status' => 'Sedang dikerjakan',
        ]);
        $mechanicSession = ['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email];
        $this->withSession($mechanicSession)->post(route('assignments.part-requests.store', $assignment), [
            'spare_part_id' => $part->id,
            'quantity' => 1,
        ])->assertSessionHas('success');
        $partRequest = ServicePartRequest::where('service_booking_id', $booking->id)->firstOrFail();

        $this->post(route('booking.check.submit'), [
            'booking_code' => $booking->booking_code,
            'contact' => 'nomor-salah',
        ])->assertSessionHasErrors('booking_code');
        $recoveryResponse = $this->post(route('booking.check.submit'), [
            'booking_code' => $booking->booking_code,
            'contact' => $booking->customer_phone,
        ]);
        $recoveryResponse->assertRedirect();
        $statusUrl = $recoveryResponse->headers->get('Location');
        $this->assertNotEmpty($statusUrl);
        $this->get($statusUrl)->assertOk()->assertSee('Coolant radiator test')->assertSee('Setujui sparepart');
        $decisionUrl = URL::temporarySignedRoute('booking.guest-part-requests.decision', now()->addDays(30), [
            'booking' => $booking->booking_code,
            'partRequest' => $partRequest->id,
        ]);
        $this->post($decisionUrl, ['decision' => 'approve'])->assertSessionHas('success');

        $this->assertSame('approved', $partRequest->fresh()->status);
        $this->assertSame(2, $part->fresh()->stock);
    }

    public function test_booking_slots_are_two_hours_apart_with_independent_capacity_per_start_time(): void
    {
        $date = now()->addDay()->toDateString();
        ServiceBooking::create([
            'booking_code' => 'BK-LEGACY-TIME',
            'customer_name' => 'Customer Legacy',
            'customer_phone' => '08123456780',
            'booking_source' => 'online',
            'service_date' => $date,
            'service_time' => '09:00',
            'service' => 'Servis umum',
            'complaint' => 'Pemeriksaan kendaraan rutin.',
            'pickup_type' => 'self',
        ]);
        foreach (range(1, 2) as $index) {
            ServiceBooking::create([
                'booking_code' => 'BK-TWO-HOUR-'.$index,
                'customer_name' => 'Customer '.$index,
                'customer_phone' => '0812345678'.$index,
                'booking_source' => 'online',
                'service_date' => $date,
                'service_time' => '10:00',
                'service' => 'Servis umum',
                'complaint' => 'Pemeriksaan kendaraan rutin.',
                'pickup_type' => 'self',
            ]);
        }

        $response = $this->get(route('booking.slots', ['date' => $date]))
            ->assertOk()
            ->assertJsonPath('capacity', 2)
            ->assertJsonPath('slots.0.label', '08:00 WIB')
            ->assertJsonPath('slots.0.remaining', 2)
            ->assertJsonPath('slots.0.available', true)
            ->assertJsonPath('slots.1.label', '10:00 WIB')
            ->assertJsonPath('slots.1.remaining', 0)
            ->assertJsonPath('slots.1.available', false);

        $this->assertSame(['08:00', '10:00', '13:00', '16:00'], array_column($response->json('slots'), 'value'));
    }

    public function test_service_slot_requires_two_hour_advance_notice(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $this->travelTo(now()->setTime(7, 0));
        $date = now()->toDateString();

        $this->get(route('booking.slots', ['date' => $date]))
            ->assertOk()
            ->assertJsonPath('slots.0.available', false)
            ->assertJsonPath('slots.1.available', true);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email])
            ->post('/booking', [
                'date' => $date,
                'time' => '08:00',
                'pickup' => 'self',
                'complaint' => 'Mesin terdengar berisik saat dinyalakan.',
            ])
            ->assertSessionHasErrors('time');

        $this->travelBack();
    }

    public function test_cashier_approves_online_booking_without_changing_customer_choices(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = User::factory()->create(['role' => 'customer']);

        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email, 'user_name' => $customer->name])
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(),
                'time' => '10:00',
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
            ->assertSee('BOOKING WHATSAPP / WALK-IN');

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

    public function test_cashier_offline_booking_uses_available_slots_and_can_assign_a_mechanic_immediately(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $session = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email];

        $this->withSession($session)->get('/workspace/booking')
            ->assertOk()
            ->assertSee('data-booking-slots', false)
            ->assertSee('name="service_time"', false)
            ->assertSee('name="mechanic_id"', false);

        $bookingData = [
            'customer_name' => 'Customer Offline',
            'customer_phone' => '081111333344',
            'service_date' => now()->addDays(3)->toDateString(),
            'service_time' => '09:00',
            'complaint' => 'Mesin terasa bergetar saat berjalan.',
            'pickup_type' => 'self',
        ];
        $this->withSession($session)->post(route('cashier.bookings.offline'), $bookingData)
            ->assertSessionHasErrors('service_time');

        $bookingData['service_time'] = '10:00';
        $bookingData['mechanic_id'] = $mechanic->id;
        $this->withSession($session)->post(route('cashier.bookings.offline'), $bookingData)
            ->assertSessionHas('success');

        $booking = ServiceBooking::where('customer_phone', '081111333344')->firstOrFail();
        $this->assertSame('Menunggu servis', $booking->status);
        $this->assertDatabaseHas('service_assignments', [
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
        ]);
        $this->assertDatabaseHas('workshop_notifications', [
            'user_id' => $mechanic->id,
            'type' => 'job_assigned',
            'body' => $booking->booking_code.' · Customer Offline',
        ]);
    }

    public function test_cashier_can_approve_online_booking_before_a_mechanic_is_available(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = User::factory()->create(['role' => 'customer']);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-NO-MECHANIC-001',
            'booking_source' => 'online',
            'user_id' => $customer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis umum',
            'complaint' => 'Mesin terdengar kasar saat langsam.',
            'pickup_type' => 'self',
            'status' => 'Menunggu persetujuan kasir',
        ]);
        $session = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email];

        $this->withSession($session)->get('/workspace/booking')
            ->assertOk()
            ->assertSee('Setujui booking')
            ->assertSee('Booking tetap bisa disetujui');
        $this->withSession($session)->post(route('cashier.bookings.approve', $booking))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_bookings', [
            'id' => $booking->id,
            'status' => 'Menunggu penugasan mekanik',
        ]);

        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $this->withSession($session)->post(route('assignments.store'), [
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('service_assignments', [
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
        ]);
        $this->assertDatabaseHas('service_bookings', [
            'id' => $booking->id,
            'status' => 'Menunggu servis',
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
            ->assertRedirect(route('workspace.section', 'booking'));

        $this->assertDatabaseHas('service_assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanic->id]);
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Menunggu servis']);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $mechanic->id, 'type' => 'job_assigned']);
        $assignment = $booking->fresh()->assignment;
        $this->assertSame(now()->addDay()->format('Y-m-d 09:00'), $assignment->service_scheduled_at->format('Y-m-d H:i'));
        $this->assertNull($assignment->pickup_scheduled_at);
        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email])
            ->get('/workspace/jobs')->assertOk()->assertSee($booking->booking_code);
    }

    public function test_guest_whatsapp_booking_can_be_recorded_by_cashier_and_completed_without_an_account(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $catalog = ServiceCatalog::create([
            'code' => 'SERVIS-WHATSAPP-GUEST',
            'name' => 'Servis starter tamu',
            'labor_price' => 100000,
            'is_active' => true,
        ]);
        $userCountBeforeGuestBooking = User::count();

        config(['services.booking.whatsapp_number' => '6281234567890']);
        $this->get('/login')->assertOk();
        $this->get(route('booking.online'))
            ->assertOk()
            ->assertSee('BOOKING SERVIS VIA WHATSAPP')
            ->assertSee('https://wa.me/6281234567890')
            ->assertDontSee('data-booking-form', false);
        $this->post(route('booking.store'))->assertRedirect(route('booking.online'))->assertSessionHas('status');
        $this->assertSame(0, ServiceBooking::count());

        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name];
        $this->withSession($cashierSession)->post(route('cashier.bookings.offline'), [
            'customer_name' => 'Budi Tanpa Akun',
            'customer_phone' => '081234567890',
            'customer_email' => 'budi.guest@example.test',
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '10:00',
            'complaint' => 'Mesin sulit dinyalakan saat pagi.',
            'pickup_type' => 'pickup',
            'pickup_address' => 'Jl. Merdeka No. 12',
            'pickup_time' => '08:00',
        ])->assertSessionHas('success');
        $booking = ServiceBooking::where('customer_phone', '081234567890')->firstOrFail();
        $this->assertSame($userCountBeforeGuestBooking, User::count());
        $this->assertNull($booking->user_id);
        $this->assertSame('offline', $booking->booking_source);
        $this->assertSame('pickup', $booking->pickup_type);
        $this->assertSame('081234567890', $booking->customer_phone);
        $statusUrl = URL::temporarySignedRoute('booking.guest-status', now()->addDays(30), ['booking' => $booking->booking_code]);
        $this->get($statusUrl)->assertOk()->assertSee($booking->booking_code)->assertSee('Budi Tanpa Akun');

        $this->withSession($cashierSession)->get('/workspace/booking')
            ->assertOk()
            ->assertSee('Budi Tanpa Akun')
            ->assertSee($booking->booking_code);

        $this->withSession($cashierSession)
            ->post('/assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanic->id])
            ->assertSessionHas('success');
        $assignment = $booking->fresh()->assignment;
        $mechanicSession = ['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email, 'user_name' => $mechanic->name];
        foreach (['Mekanik menuju lokasi', 'Sedang dikerjakan'] as $status) {
            $this->withSession($mechanicSession)->post(route('assignments.status', $assignment), ['status' => $status])->assertSessionHas('success');
        }
        $this->withSession($mechanicSession)->post(route('assignments.service-work-requests.store', $assignment), [
            'service_catalog_id' => $catalog->id,
            'diagnosis' => 'Dinamo starter perlu dibersihkan.',
        ])->assertSessionHas('success');
        $workRequest = ServiceWorkRequest::where('service_booking_id', $booking->id)->firstOrFail();
        $this->assertSame('pending', $workRequest->status);
        $this->get($statusUrl)
            ->assertOk()
            ->assertSee('Dinamo starter perlu dibersihkan.')
            ->assertSee('Setujui layanan');
        $approvalUrl = URL::temporarySignedRoute('booking.guest-service-work-requests.decision', now()->addDays(30), [
            'booking' => $booking->booking_code,
            'workRequest' => $workRequest->id,
        ]);
        $this->post($approvalUrl, ['decision' => 'approve'])->assertSessionHas('success');
        $this->assertSame('approved', $workRequest->fresh()->status);
        $this->withSession($mechanicSession)->post(route('assignments.status', $assignment), ['status' => 'Sudah selesai'])->assertSessionHas('success');
        foreach (['Kendaraan dijemput', 'Sampai bengkel', 'QC selesai'] as $status) {
            $this->assertDatabaseHas('service_progresses', ['service_booking_id' => $booking->id, 'status' => $status]);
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
            ->assertSee('Restok')
            ->assertSee('Pengaturan tambahan')
            ->assertSee('Pembelian baru')
            ->assertSee($manager->name);
    }

    public function test_manager_can_delete_unused_inventory_and_service_but_not_items_with_history(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $session = ['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name];

        $this->withSession($session)->post(route('manager.spare-parts.store'), [
            'sku' => 'DELETE-OPENING-STOCK',
            'name' => 'Sparepart salah input',
            'selling_price' => 10000,
            'stock' => 3,
        ])->assertSessionHas('success');

        $openingStockPart = SparePart::where('sku', 'DELETE-OPENING-STOCK')->firstOrFail();
        $this->withSession($session)->get('/workspace/inventory')
            ->assertOk()
            ->assertSee('Hapus sparepart')
            ->assertSee('DELETE-OPENING-STOCK');
        $this->withSession($session)->delete(route('manager.spare-parts.delete', $openingStockPart))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('spare_parts', ['id' => $openingStockPart->id]);
        $this->assertDatabaseMissing('inventory_movements', ['spare_part_id' => $openingStockPart->id]);

        $this->withSession($session)->post(route('manager.spare-parts.store'), [
            'sku' => 'DELETE-USED-STOCK',
            'name' => 'Sparepart dengan riwayat',
            'selling_price' => 10000,
            'stock' => 2,
        ])->assertSessionHas('success');
        $usedPart = SparePart::where('sku', 'DELETE-USED-STOCK')->firstOrFail();
        $this->withSession($session)->post(route('manager.spare-parts.stock', $usedPart), [
            'direction' => 'in',
            'quantity' => 1,
        ])->assertSessionHas('success');
        $this->withSession($session)->delete(route('manager.spare-parts.delete', $usedPart))
            ->assertSessionHasErrors('inventory');
        $this->assertDatabaseHas('spare_parts', ['id' => $usedPart->id]);

        $unusedService = ServiceCatalog::create([
            'code' => 'DELETE-UNUSED-SERVICE',
            'name' => 'Layanan salah input',
            'labor_price' => 100000,
            'spare_part_quantity' => 0,
            'is_active' => true,
        ]);
        $this->withSession($session)->get('/workspace/services')
            ->assertOk()
            ->assertSee('Hapus layanan')
            ->assertSee('DELETE-UNUSED-SERVICE');
        $this->withSession($session)->delete(route('manager.service-catalogs.delete', $unusedService))
            ->assertSessionHas('success');
        $this->assertDatabaseMissing('service_catalogs', ['id' => $unusedService->id]);

        $usedService = ServiceCatalog::create([
            'code' => 'DELETE-USED-SERVICE',
            'name' => 'Layanan sudah dipesan',
            'labor_price' => 100000,
            'spare_part_quantity' => 0,
            'is_active' => true,
        ]);
        ServiceBooking::create([
            'booking_code' => 'BK-DELETE-SERVICE',
            'service_catalog_id' => $usedService->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => $usedService->name,
            'complaint' => 'Pemeriksaan kendaraan.',
            'pickup_type' => 'self',
        ]);
        $this->withSession($session)->delete(route('manager.service-catalogs.delete', $usedService))
            ->assertSessionHasErrors('service');
        $this->assertDatabaseHas('service_catalogs', ['id' => $usedService->id]);
    }

    public function test_manager_can_block_change_password_and_delete_only_unused_accounts(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier', 'password' => 'kasir123']);
        $unusedCustomer = User::factory()->create(['role' => 'customer']);
        $customerWithHistory = User::factory()->create(['role' => 'customer']);
        $mechanicWithHistory = User::factory()->create(['role' => 'mechanic']);
        ServiceBooking::create([
            'booking_code' => 'BK-ACCOUNT-HISTORY',
            'user_id' => $customerWithHistory->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => 'Servis umum',
            'complaint' => 'Mesin terdengar kasar saat langsam.',
            'pickup_type' => 'self',
        ]);
        $catalog = ServiceCatalog::create([
            'code' => 'SERVIS-MECHANIC-HISTORY',
            'name' => 'Servis dengan riwayat mekanik',
            'labor_price' => 100000,
            'is_active' => true,
        ]);
        $mechanicBooking = ServiceBooking::create([
            'booking_code' => 'BK-MECHANIC-ACCOUNT-HISTORY',
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis umum',
            'complaint' => 'Mesin perlu diperiksa.',
            'pickup_type' => 'self',
        ]);
        ServiceWorkRequest::create([
            'service_booking_id' => $mechanicBooking->id,
            'mechanic_id' => $mechanicWithHistory->id,
            'service_catalog_id' => $catalog->id,
            'service_name' => $catalog->name,
            'diagnosis' => 'Komponen perlu dibersihkan.',
            'labor_price' => $catalog->labor_price,
            'status' => 'rejected',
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
        $this->withSession($managerSession)->delete(route('manager.accounts.delete', $mechanicWithHistory))
            ->assertSessionHasErrors('account');
        $this->assertDatabaseHas('users', ['id' => $mechanicWithHistory->id]);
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
        ServiceBooking::create([
            'booking_code' => 'BK-MECHANIC-OPTIONS-001',
            'booking_source' => 'offline',
            'customer_name' => 'Walk-in Test',
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '09:00',
            'service' => 'Servis umum',
            'complaint' => 'Pemeriksaan rutin kendaraan.',
            'pickup_type' => 'self',
            'status' => 'Menunggu penugasan mekanik',
        ]);

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name])
            ->get('/workspace/booking')
            ->assertOk()
            ->assertSee('Mekanik 1')
            ->assertSee('Mekanik 2');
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
            ->assertSee('Mulai pengerjaan')
            ->assertSee('Mulai servis')
            ->assertSee('Rem berbunyi ketika diinjak.');
        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanicOne->id, 'user_email' => $mechanicOne->email, 'user_name' => $mechanicOne->name])
            ->get('/workspace/jobs?phase=service')
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Mulai servis');
        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanicOne->id, 'user_email' => $mechanicOne->email, 'user_name' => $mechanicOne->name])
            ->get('/workspace/jobs?phase=pickup')
            ->assertOk()
            ->assertDontSee($booking->booking_code)
            ->assertSee('Belum ada job pada kategori ini');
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

    public function test_guest_booking_submission_is_redirected_to_whatsapp_flow(): void
    {
        config(['services.booking.whatsapp_number' => null]);
        $this->get(route('booking.online'))
            ->assertOk()
            ->assertSee('Nomor WhatsApp resmi bengkel belum disiapkan')
            ->assertSee(route('register'));
        $this->post('/booking')
            ->assertRedirect(route('booking.online'))
            ->assertSessionHas('status');
        $this->assertSame(0, ServiceBooking::count());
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

    public function test_manager_report_is_on_dashboard_and_cashier_report_stays_separate(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $cashier = User::factory()->create(['role' => 'cashier']);

        $this->actingAs($manager)->withSession(['role' => 'manager', 'user_id' => $manager->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Uang diterima bulan ini')
            ->assertSee('LAPORAN BULAN INI')
            ->assertSee('Status booking')
            ->assertDontSee('Laporan Manager');
        $this->get('/workspace/reports')->assertNotFound();

        $this->actingAs($cashier)->withSession([
            'role' => 'cashier',
            'account_role' => 'cashier',
            'user_id' => $cashier->id,
            'user_email' => $cashier->email,
            'user_name' => $cashier->name,
        ])
            ->get('/workspace/reports')
            ->assertOk()
            ->assertSee('Pendapatan tercatat')
            ->assertDontSee('Uang diterima bulan ini');
    }

    public function test_manager_promotion_form_explains_automatic_scope(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);

        $this->withSession([
            'role' => 'manager',
            'account_role' => 'manager',
            'user_id' => $manager->id,
            'user_email' => $manager->email,
            'user_name' => $manager->name,
        ])
            ->get('/workspace/pricing')
            ->assertOk()
            ->assertSee('Diskon persentase')
            ->assertSee('Potongan nominal')
            ->assertSee('Satu promo berlaku otomatis pada invoice baru');
    }

    public function test_manager_can_link_a_labor_service_to_a_spare_part(): void
    {
        $manager = User::factory()->create(['role' => 'manager']);
        $part = SparePart::create([
            'sku' => 'FILTER-AC-LABOR-MAP',
            'name' => 'Filter AC mapping test',
            'unit' => 'pcs',
            'purchase_price' => 50000,
            'selling_price' => 100000,
            'stock' => 3,
            'minimum_stock' => 1,
        ]);
        $managerSession = ['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email];

        $this->withSession($managerSession)->get('/workspace/installation-labor')
            ->assertOk()
            ->assertSee('Sparepart terkait')
            ->assertSee('Tambah jasa pemasangan');
        $this->withSession($managerSession)->post(route('manager.service-catalogs.store'), [
            'code' => 'JASA-FILTER-AC-MAP',
            'name' => 'Jasa ganti filter AC mapping test',
            'labor_price' => 75000,
            'spare_part_id' => $part->id,
            'spare_part_quantity' => 0,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('service_catalogs', [
            'code' => 'JASA-FILTER-AC-MAP',
            'spare_part_id' => $part->id,
            'spare_part_quantity' => 0,
        ]);
    }

    public function test_seeded_spare_parts_can_be_requested_from_customer_booking_without_a_long_catalog(): void
    {
        $this->seed(\Database\Seeders\CommonSparePartsSeeder::class);
        $this->seed(\Database\Seeders\CommonWorkshopServicesSeeder::class);

        $catalogs = ServiceCatalog::query()->whereNotNull('spare_part_id')->with('sparePart')->get();
        $this->assertCount(13, $catalogs);
        foreach ($catalogs as $catalog) {
            $this->assertNotNull($catalog->sparePart);
            $this->assertSame(1, (int) $catalog->spare_part_quantity);
            $this->assertGreaterThan(0, (int) $catalog->labor_price);
        }

        $customer = User::factory()->create(['role' => 'customer']);
        $customerSession = [
            'role' => 'customer',
            'account_role' => 'customer',
            'user_id' => $customer->id,
            'user_email' => $customer->email,
            'user_name' => $customer->name,
        ];
        $this->withSession($customerSession)->get('/workspace/booking')
            ->assertOk()
            ->assertSee('Sparepart yang ingin diganti')
            ->assertSee('Filter oli mesin')
            ->assertSee('Rp 50.000')
            ->assertDontSee('KATALOG SPAREPART');

        $cashier = User::factory()->create(['role' => 'cashier']);
        $this->withSession([
            'role' => 'cashier',
            'account_role' => 'cashier',
            'user_id' => $cashier->id,
            'user_email' => $cashier->email,
            'user_name' => $cashier->name,
        ])->get('/workspace/booking')
            ->assertOk()
            ->assertSee('Servis berkala ringan')
            ->assertDontSee('Ganti filter oli mesin · Jasa Rp 35.000');

        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $part = SparePart::where('sku', 'FILTER-OLI')->firstOrFail();
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-PART-LABOR-CATALOG',
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis sesuai keluhan',
            'complaint' => 'Filter oli perlu diganti.',
            'status' => 'Sedang dikerjakan',
        ]);
        $assignment = ServiceAssignment::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'status' => 'Sedang dikerjakan',
        ]);
        ServicePartRequest::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'spare_part_id' => $part->id,
            'part_name' => $part->name,
            'quantity' => 1,
            'unit_price' => $part->selling_price,
            'status' => 'approved',
            'decided_at' => now(),
        ]);
        $this->withSession([
            'role' => 'mechanic',
            'account_role' => 'mechanic',
            'user_id' => $mechanic->id,
            'user_email' => $mechanic->email,
            'user_name' => $mechanic->name,
        ])->get('/workspace/jobs')
            ->assertOk()
            ->assertSee('Ganti filter oli mesin · Jasa Rp 35.000')
            ->assertSee('barang sudah disetujui terpisah');
    }

    public function test_mechanic_records_part_related_labor_without_an_extra_customer_approval(): void
    {
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $customer = User::factory()->create(['role' => 'customer']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $manager = User::factory()->create(['role' => 'manager']);
        $part = SparePart::create([
            'sku' => 'PACKAGE-FILTER-APPROVAL',
            'name' => 'Filter paket test',
            'unit' => 'pcs',
            'purchase_price' => 20000,
            'selling_price' => 40000,
            'stock' => 5,
            'minimum_stock' => 1,
        ]);
        $catalog = ServiceCatalog::create([
            'code' => 'SERVIS-WORK-APPROVAL',
            'name' => 'Servis injeksi test',
            'labor_price' => 125000,
            'spare_part_id' => $part->id,
            'spare_part_quantity' => 2,
            'is_active' => true,
        ]);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-WORK-APPROVAL-001',
            'user_id' => $customer->id,
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis sesuai keluhan',
            'complaint' => 'Mesin tersendat saat berakselerasi.',
            'pickup_type' => 'pickup',
            'pickup_address' => 'Jl. Contoh 1',
            'status' => 'Sedang dikerjakan',
        ]);
        $assignment = ServiceAssignment::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'status' => 'Sedang dikerjakan',
        ]);
        ServicePartRequest::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'spare_part_id' => $part->id,
            'part_name' => $part->name,
            'quantity' => 2,
            'unit_price' => 40000,
            'status' => 'approved',
            'decided_at' => now(),
        ]);
        $mechanicSession = ['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email];
        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email];
        $diagnosis = 'Throttle body kotor dan perlu dibersihkan.';

        $this->withSession($mechanicSession)->get('/workspace/jobs')
            ->assertOk()
            ->assertSee('AJUKAN LAYANAN')
            ->assertSee('Servis injeksi test');
        $this->withSession($mechanicSession)->post(route('assignments.service-work-requests.store', $assignment), [
            'service_catalog_id' => $catalog->id,
            'diagnosis' => $diagnosis,
        ])->assertSessionHas('success');

        $workRequest = ServiceWorkRequest::where('service_booking_id', $booking->id)->firstOrFail();
        $this->assertSame(5, $part->fresh()->stock);
        $managerSession = ['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email];
        $this->withSession($managerSession)->delete(route('manager.service-catalogs.delete', $catalog))
            ->assertSessionHasErrors('service');
        $this->withSession($managerSession)->delete(route('manager.spare-parts.delete', $part))
            ->assertSessionHasErrors('inventory');
        $this->assertDatabaseHas('workshop_notifications', [
            'user_id' => $customer->id,
            'type' => 'service_approval',
        ]);
        $customerSession = [
            'role' => 'customer',
            'account_role' => 'customer',
            'user_id' => $customer->id,
            'user_email' => $customer->email,
        ];
        $this->withSession($customerSession)->post(route('customer.service-work-requests.decision', $workRequest), [
            'decision' => 'approve',
        ])->assertSessionHas('success');
        $this->withSession($mechanicSession)->post(route('assignments.status', $assignment), [
            'status' => 'Sudah selesai',
        ])->assertSessionHas('success');
        $this->withSession($customerSession)->get('/workspace/tracking')
            ->assertOk()
            ->assertSee($diagnosis)
            ->assertSee('Jasa terkait Filter paket test · barang sudah disetujui terpisah')
            ->assertSee('Disetujui')
            ->assertDontSee('Setujui jasa & barang');

        $this->assertSame('approved', $workRequest->fresh()->status);
        $this->assertSame($catalog->id, $booking->fresh()->service_catalog_id);
        $this->assertSame(5, $part->fresh()->stock);

        $catalog->update(['labor_price' => 400000]);
        $part->update(['selling_price' => 99000]);
        $this->withSession($cashierSession)->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Jasa disetujui Customer:')
            ->assertSee('Rp 125.000')
            ->assertSee('Disetujui Customer · Filter paket test × 2')
            ->assertSee('Jasa terkait Filter paket test · barang sudah disetujui terpisah')
            ->assertSee('Diagnosa Mekanik: '.$diagnosis);
        $this->withSession($cashierSession)->post(route('invoices.store'), [
            'service_booking_id' => $booking->id,
            'labor_total' => 1,
            'parts_total' => 1,
        ])->assertSessionHas('success');

        $invoice = $booking->fresh()->invoice;
        $this->assertSame('235000.00', $invoice->grand_total);
        $this->assertSame(5, $part->fresh()->stock);
        $this->assertSame($invoice->id, $workRequest->fresh()->invoice_id);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'type' => 'labor',
            'description' => 'Servis injeksi test',
            'unit_price' => 125000,
        ]);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'spare_part_id' => $part->id,
            'description' => 'Filter paket test',
            'quantity' => 2,
            'unit_price' => 40000,
            'line_total' => 80000,
        ]);
        $this->assertDatabaseMissing('invoice_items', [
            'invoice_id' => $invoice->id,
            'description' => 'Filter paket test',
            'quantity' => 2,
            'unit_price' => 99000,
        ]);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'description' => 'Antar jemput kendaraan',
            'line_total' => 30000,
        ]);
    }

    public function test_guest_customer_must_approve_mechanic_labor_proposal(): void
    {
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $catalog = ServiceCatalog::create([
            'code' => 'SERVIS-GUEST-APPROVAL',
            'name' => 'Tune up tamu test',
            'labor_price' => 90000,
            'is_active' => true,
        ]);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-GUEST-WORK-001',
            'customer_name' => 'Customer Tamu',
            'customer_phone' => '08123456789',
            'booking_source' => 'online',
            'service_date' => now()->addDay()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis sesuai keluhan',
            'complaint' => 'Mesin sulit dinyalakan.',
            'pickup_type' => 'self',
            'status' => 'Sedang dikerjakan',
        ]);
        $assignment = ServiceAssignment::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'status' => 'Sedang dikerjakan',
        ]);
        $this->withSession([
            'role' => 'mechanic',
            'account_role' => 'mechanic',
            'user_id' => $mechanic->id,
            'user_email' => $mechanic->email,
        ])->post(route('assignments.service-work-requests.store', $assignment), [
            'service_catalog_id' => $catalog->id,
            'diagnosis' => 'Busi aus dan perlu diganti.',
        ])->assertSessionHas('success');
        $workRequest = ServiceWorkRequest::where('service_booking_id', $booking->id)->firstOrFail();
        $statusUrl = URL::temporarySignedRoute('booking.guest-status', now()->addDays(30), [
            'booking' => $booking->booking_code,
        ]);

        $this->get($statusUrl)
            ->assertOk()
            ->assertSee('Busi aus dan perlu diganti.')
            ->assertSee('Perlu ditinjau')
            ->assertSee('Setujui layanan');

        $approvalUrl = URL::temporarySignedRoute('booking.guest-service-work-requests.decision', now()->addDays(30), [
            'booking' => $booking->booking_code,
            'workRequest' => $workRequest->id,
        ]);
        $this->post($approvalUrl, ['decision' => 'approve'])->assertSessionHas('success');
        $this->assertSame('approved', $workRequest->fresh()->status);
        $this->assertSame($catalog->id, $booking->fresh()->service_catalog_id);
    }

    public function test_invoice_preview_shows_approved_costs_until_mechanic_records_service_labor(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $customer = User::factory()->create(['role' => 'customer']);
        $part = SparePart::create([
            'sku' => 'FILTER-AC-INVOICE-TEST',
            'name' => 'Filter AC kabin',
            'unit' => 'pcs',
            'purchase_price' => 50000,
            'selling_price' => 100000,
            'stock' => 2,
            'minimum_stock' => 1,
        ]);
        \App\Models\WorkshopPricingRule::create([
            'pickup_delivery_fee' => 30000,
            'discount_type' => 'none',
            'discount_value' => 0,
            'is_active' => true,
        ]);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-INVOICE-PREVIEW-001',
            'user_id' => $customer->id,
            'service_date' => now()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis sesuai keluhan',
            'complaint' => 'AC kendaraan tidak dingin.',
            'pickup_type' => 'pickup',
            'pickup_address' => 'Jl. Contoh 1',
            'pickup_time' => '09:00',
            'status' => 'Sudah selesai',
        ]);
        ServicePartRequest::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'spare_part_id' => $part->id,
            'part_name' => $part->name,
            'quantity' => 1,
            'unit_price' => 100000,
            'status' => 'approved',
            'decided_at' => now(),
        ]);
        $assignment = ServiceAssignment::create([
            'service_booking_id' => $booking->id,
            'mechanic_id' => $mechanic->id,
            'status' => 'Sudah selesai',
        ]);
        $catalog = ServiceCatalog::create([
            'code' => 'SERVIS-AC-INVOICE-TEST',
            'name' => 'Jasa ganti filter AC',
            'labor_price' => 100000,
            'spare_part_id' => $part->id,
            'spare_part_quantity' => 0,
            'is_active' => true,
        ]);
        $unrelatedCatalog = ServiceCatalog::create([
            'code' => 'PEMERIKSAAN-KAKI-INVOICE-TEST',
            'name' => 'Pemeriksaan kaki-kaki',
            'labor_price' => 100000,
            'is_active' => true,
        ]);
        $cashierSession = [
            'role' => 'cashier',
            'account_role' => 'cashier',
            'user_id' => $cashier->id,
            'user_email' => $cashier->email,
        ];

        $this->withSession($cashierSession)->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Sparepart yang disetujui belum memiliki layanan.')
            ->assertSee('Jasa pengerjaan')
            ->assertSee('Menunggu usulan tarif Mekanik')
            ->assertSee('Disetujui Customer · Filter AC kabin × 1')
            ->assertSee('Antar-jemput')
            ->assertSee('Rp 30.000')
            ->assertSee('Biaya terkonfirmasi · belum termasuk jasa')
            ->assertSee('Rp 130.000')
            ->assertSee('disabled>Terbitkan invoice', false);

        $this->withSession($cashierSession)->post(route('invoices.store'), [
            'service_booking_id' => $booking->id,
            'service_catalog_id' => $catalog->id,
        ])->assertSessionHasErrors('service_catalog_id');
        $this->assertDatabaseMissing('invoices', ['service_booking_id' => $booking->id]);

        $mechanicSession = ['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email];
        $this->withSession($mechanicSession)->get('/workspace/jobs')
            ->assertOk()
            ->assertSee('Pekerjaan sudah ditandai selesai, tetapi invoice belum terbit.')
            ->assertSee('Jasa pengerjaan untuk sparepart yang disetujui')
            ->assertSee('Jasa ganti filter AC')
            ->assertDontSee('Pemeriksaan kaki-kaki');
        $this->withSession($mechanicSession)->post(route('assignments.service-work-requests.store', $assignment), [
            'service_catalog_id' => $unrelatedCatalog->id,
            'diagnosis' => 'Kompresor AC perlu diperiksa.',
        ])->assertSessionHasErrors('service_catalog_id');
        $this->withSession($mechanicSession)->post(route('assignments.service-work-requests.store', $assignment), [
            'service_catalog_id' => $catalog->id,
            'diagnosis' => 'Kompresor AC perlu diperiksa.',
        ])->assertSessionHas('success');
        $workRequest = ServiceWorkRequest::where('service_booking_id', $booking->id)->firstOrFail();
        $this->withSession([
            'role' => 'customer',
            'account_role' => 'customer',
            'user_id' => $customer->id,
            'user_email' => $customer->email,
        ])->get('/workspace/tracking')
            ->assertOk()
            ->assertSee('Jasa terkait Filter AC kabin · barang sudah disetujui terpisah');
        $this->withSession([
            'role' => 'customer',
            'account_role' => 'customer',
            'user_id' => $customer->id,
            'user_email' => $customer->email,
        ])->post(route('customer.service-work-requests.decision', $workRequest), [
            'decision' => 'approve',
        ])->assertSessionHas('success');
        $this->assertSame('approved', $workRequest->fresh()->status);

        $this->withSession($cashierSession)->post(route('invoices.store'), [
            'service_booking_id' => $booking->id,
        ])->assertSessionHas('success');
        $invoice = $booking->fresh()->invoice;
        $this->assertSame('230000.00', $invoice->grand_total);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'type' => 'labor',
            'description' => 'Jasa ganti filter AC',
            'line_total' => 100000,
        ]);
        $this->assertDatabaseHas('invoice_items', [
            'invoice_id' => $invoice->id,
            'description' => 'Filter AC kabin',
            'line_total' => 100000,
        ]);
    }

    public function test_invoice_uses_customer_selected_service_and_rejects_an_unapproved_replacement(): void
    {
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = User::factory()->create(['role' => 'customer']);
        $selectedCatalog = ServiceCatalog::create([
            'code' => 'SERVIS-DIPILIH-TEST',
            'name' => 'Servis pilihan customer',
            'labor_price' => 100000,
            'is_active' => true,
        ]);
        $otherCatalog = ServiceCatalog::create([
            'code' => 'SERVIS-LAIN-TEST',
            'name' => 'Layanan lain',
            'labor_price' => 200000,
            'is_active' => true,
        ]);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-CUSTOMER-SERVICE-001',
            'user_id' => $customer->id,
            'service_catalog_id' => $selectedCatalog->id,
            'service_date' => now()->toDateString(),
            'service_time' => '10:00',
            'service' => $selectedCatalog->name,
            'complaint' => 'Servis rutin kendaraan.',
            'pickup_type' => 'self',
            'status' => 'Sudah selesai',
        ]);
        $cashierSession = [
            'role' => 'cashier',
            'account_role' => 'cashier',
            'user_id' => $cashier->id,
            'user_email' => $cashier->email,
        ];

        $this->withSession($cashierSession)->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Pilihan customer:')
            ->assertSee('Servis pilihan customer · Rp 100.000')
            ->assertDontSee('Pilih harga jasa setelah pemeriksaan');

        $this->withSession($cashierSession)->post(route('invoices.store'), [
            'service_booking_id' => $booking->id,
            'service_catalog_id' => $otherCatalog->id,
        ])->assertSessionHasErrors('service_catalog_id');
        $this->assertDatabaseMissing('invoices', ['service_booking_id' => $booking->id]);

        $this->withSession($cashierSession)->post(route('invoices.store'), [
            'service_booking_id' => $booking->id,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('invoices', [
            'service_booking_id' => $booking->id,
            'labor_total' => 100000,
        ]);
    }

    public function test_manager_can_view_gateway_status_without_exposing_credentials(): void
    {
        config([
            'services.midtrans.server_key' => 'SB-Mid-server-test-secret',
            'services.midtrans.client_key' => 'SB-Mid-client-test',
            'services.midtrans.signature_key' => 'SB-Mid-signature-test-secret',
            'services.midtrans.is_production' => false,
        ]);
        $manager = User::factory()->create(['role' => 'manager']);
        $managerSession = ['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name];

        $this->withSession($managerSession)->get('/workspace/payment-settings')
            ->assertOk()
            ->assertSee('Mode sandbox aktif')
            ->assertDontSee('SB-Mid-server-test-secret');

        $cashier = User::factory()->create(['role' => 'cashier']);
        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name];
        $this->withSession($cashierSession)->get('/workspace/payment-settings')->assertNotFound();
        $this->withSession($cashierSession)->post('/payment-settings')->assertNotFound();
    }

    public function test_customer_cannot_start_online_payment_without_gateway_credentials(): void
    {
        config([
            'services.midtrans.server_key' => null,
            'services.midtrans.client_key' => null,
            'services.midtrans.signature_key' => null,
        ]);
        $customer = User::factory()->create(['role' => 'customer']);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-NO-GATEWAY-001',
            'user_id' => $customer->id,
            'service_date' => now()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis berkala',
            'complaint' => 'Pemeriksaan rutin.',
            'pickup_type' => 'self',
            'status' => 'Sudah selesai',
        ]);
        $invoice = \App\Models\Invoice::create([
            'invoice_number' => 'INV-NO-GATEWAY-001',
            'service_booking_id' => $booking->id,
            'labor_total' => 50000,
            'parts_total' => 0,
            'pickup_delivery_fee' => 0,
            'discount_total' => 0,
            'grand_total' => 50000,
            'paid_total' => 0,
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
        $customerSession = ['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email];

        $this->withSession($customerSession)->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Pembayaran sungguhan belum diaktifkan')
            ->assertDontSee('Bayar melalui Midtrans');
        $this->withSession($customerSession)->post(route('customer.payments.store', $invoice), ['amount' => 50000])
            ->assertSessionHasErrors('payment');

        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'unpaid', 'paid_total' => 0]);
        $this->assertDatabaseMissing('payments', ['invoice_id' => $invoice->id]);
    }

    public function test_local_demo_payment_unlocks_the_demo_flow_without_counting_as_real_revenue(): void
    {
        config([
            'services.payment_demo.enabled' => true,
            'services.midtrans.server_key' => null,
            'services.midtrans.client_key' => null,
            'services.midtrans.signature_key' => null,
        ]);
        $customer = User::factory()->create(['role' => 'customer']);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-DEMO-PAYMENT-001',
            'user_id' => $customer->id,
            'service_date' => now()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis berkala',
            'complaint' => 'Pemeriksaan rutin.',
            'pickup_type' => 'self',
            'status' => 'Sudah selesai',
        ]);
        $invoice = \App\Models\Invoice::create([
            'invoice_number' => 'INV-DEMO-PAYMENT-001',
            'service_booking_id' => $booking->id,
            'labor_total' => 50000,
            'parts_total' => 0,
            'pickup_delivery_fee' => 0,
            'discount_total' => 0,
            'grand_total' => 50000,
            'paid_total' => 0,
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
        $customerSession = [
            'role' => 'customer',
            'account_role' => 'customer',
            'user_id' => $customer->id,
            'user_email' => $customer->email,
            'user_name' => $customer->name,
        ];

        $this->withSession($customerSession)->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Mode DEMO aktif')
            ->assertSee('Simulasikan pembayaran (DEMO)');

        $this->withSession($customerSession)
            ->post(route('customer.demo-payments.store', $invoice), ['amount' => 50001])
            ->assertSessionHasErrors('amount');

        $this->withSession($customerSession)
            ->post(route('customer.demo-payments.store', $invoice), ['amount' => 50000])
            ->assertSessionHas('success');

        $this->assertDatabaseHas('payments', [
            'invoice_id' => $invoice->id,
            'method' => 'demo',
            'amount' => 50000,
            'status' => 'paid',
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoice->id,
            'status' => 'paid',
            'paid_total' => 50000,
        ]);
        $this->assertDatabaseHas('service_bookings', [
            'id' => $booking->id,
            'status' => 'Siap diambil customer',
        ]);
        $this->withSession($customerSession)->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Invoice lunas untuk DEMO')
            ->assertSee('Dibayar sungguhan')
            ->assertDontSee('Checkout online belum aktif');

        $cashier = User::factory()->create(['role' => 'cashier']);
        $cashierSession = [
            'role' => 'cashier',
            'account_role' => 'cashier',
            'user_id' => $cashier->id,
            'user_email' => $cashier->email,
        ];
        $this->withSession($cashierSession)->get(route('workspace.section', 'reports'))
            ->assertOk()
            ->assertSee('Rp 0')
            ->assertSee('1 invoice DEMO dikecualikan');
        $this->withSession($cashierSession)->get(route('cashier.reports.export', 'excel'))
            ->assertOk()
            ->assertSee('Rp 0')
            ->assertSee('Lunas (DEMO)');
        $this->withSession($cashierSession)->get(route('cashier.reports.export', 'pdf'))
            ->assertOk()
            ->assertSee('Total diterima')
            ->assertSee('Rp 0');

        $this->withSession($cashierSession)->post(route('cashier.customer-pickup.confirm', $invoice))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_bookings', [
            'id' => $booking->id,
            'status' => 'Sudah diambil customer',
        ]);
    }

    public function test_demo_payment_route_is_disabled_outside_local_and_testing(): void
    {
        config(['services.payment_demo.enabled' => true]);
        app()->detectEnvironment(fn () => 'production');

        $customer = User::factory()->create(['role' => 'customer']);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-DEMO-PRODUCTION-001',
            'user_id' => $customer->id,
            'service_date' => now()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis berkala',
            'complaint' => 'Pemeriksaan rutin.',
            'pickup_type' => 'self',
            'status' => 'Sudah selesai',
        ]);
        $invoice = \App\Models\Invoice::create([
            'invoice_number' => 'INV-DEMO-PRODUCTION-001',
            'service_booking_id' => $booking->id,
            'labor_total' => 50000,
            'parts_total' => 0,
            'pickup_delivery_fee' => 0,
            'discount_total' => 0,
            'grand_total' => 50000,
            'paid_total' => 0,
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
        $customerSession = [
            'role' => 'customer',
            'account_role' => 'customer',
            'user_id' => $customer->id,
            'user_email' => $customer->email,
            '_token' => 'local-demo-production-test-token',
        ];

        $this->withSession($customerSession)
            ->post(route('customer.demo-payments.store', $invoice), [
                '_token' => 'local-demo-production-test-token',
                'amount' => 50000,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('payments', ['invoice_id' => $invoice->id, 'method' => 'demo']);
    }

    public function test_partial_gateway_payment_does_not_release_the_vehicle(): void
    {
        config([
            'services.midtrans.server_key' => 'SB-Mid-server-partial-test',
            'services.midtrans.client_key' => 'SB-Mid-client-partial-test',
            'services.midtrans.signature_key' => 'SB-Mid-signature-partial-test',
            'services.midtrans.is_production' => false,
        ]);
        $customer = User::factory()->create(['role' => 'customer']);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-PARTIAL-PAYMENT-001',
            'user_id' => $customer->id,
            'service_date' => now()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis berkala',
            'complaint' => 'Pemeriksaan rutin.',
            'pickup_type' => 'self',
            'status' => 'Sudah selesai',
        ]);
        $invoice = \App\Models\Invoice::create([
            'invoice_number' => 'INV-PARTIAL-PAYMENT-001',
            'service_booking_id' => $booking->id,
            'labor_total' => 50000,
            'parts_total' => 0,
            'pickup_delivery_fee' => 0,
            'discount_total' => 0,
            'grand_total' => 50000,
            'paid_total' => 0,
            'status' => 'unpaid',
            'issued_at' => now(),
        ]);
        $payment = \App\Models\Payment::create([
            'invoice_id' => $invoice->id,
            'method' => 'midtrans',
            'amount' => 30000,
            'status' => 'pending',
            'gateway_order_id' => 'KG-PARTIAL-PAYMENT-001',
        ]);
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'status_code' => '200',
                'order_id' => $payment->gateway_order_id,
                'gross_amount' => '30000.00',
                'currency' => 'IDR',
                'transaction_status' => 'settlement',
                'transaction_id' => 'midtrans-partial-transaction',
            ]),
        ]);
        $grossAmount = '30000.00';
        $notification = [
            'order_id' => $payment->gateway_order_id,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => hash('sha512', $payment->gateway_order_id.'200'.$grossAmount.'SB-Mid-signature-partial-test'),
        ];

        $this->postJson(route('payments.midtrans.notification'), $notification)->assertOk();

        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => 'paid']);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'partial', 'paid_total' => 30000]);
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Sudah selesai']);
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
            ->assertRedirect(route('workspace.section', 'booking'));
        $this->get('/workspace/booking')
            ->assertOk()
            ->assertDontSee('name="service_booking_id"')
            ->assertDontSee('Setujui &amp; tugaskan mekanik');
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
        $this->assertDatabaseHas('spare_parts', ['sku' => 'FILTER-OLI', 'name' => 'Filter oli mesin']);
        $this->assertDatabaseHas('spare_parts', ['sku' => 'AKI-NS40', 'name' => 'Aki mobil 12 V tipe NS40']);
        $this->assertDatabaseHas('service_catalogs', ['code' => 'SPOORING-RODA', 'name' => 'Spooring roda']);
        $this->assertDatabaseHas('service_catalogs', ['code' => 'SERVIS-AC-DASAR', 'name' => 'Servis AC dasar']);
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
        config([
            'services.midtrans.server_key' => 'SB-Mid-server-test-secret',
            'services.midtrans.client_key' => 'SB-Mid-client-test',
            'services.midtrans.signature_key' => 'SB-Mid-signature-test-secret',
            'services.midtrans.is_production' => false,
        ]);
        $orderId = null;
        $statusGrossAmount = '279999.00';
        Http::fake(function ($request) use (&$orderId, &$statusGrossAmount) {
            if (str_ends_with($request->url(), '/snap/v1/transactions')) {
                $orderId = $request->data()['transaction_details']['order_id'];

                return Http::response([
                    'token' => 'sandbox-snap-token',
                    'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-snap-token',
                ], 201);
            }

            return Http::response([
                'status_code' => '200',
                'order_id' => $orderId,
                'gross_amount' => $statusGrossAmount,
                'currency' => 'IDR',
                'transaction_status' => 'settlement',
                'transaction_id' => 'midtrans-transaction-001',
                'fraud_status' => 'accept',
            ]);
        });
        $manager = User::factory()->create(['role' => 'manager']);
        $mechanic = User::factory()->create(['role' => 'mechanic']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $customer = User::factory()->create(['role' => 'customer']);
        $catalog = ServiceCatalog::create([
            'code' => 'SERVIS-FLOW-001',
            'name' => 'Servis AC',
            'labor_price' => 250000,
            'is_active' => true,
        ]);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-FLOW-001',
            'user_id' => $customer->id,
            'service_catalog_id' => $catalog->id,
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

        foreach (['Mekanik menuju lokasi', 'Sedang dikerjakan', 'Sudah selesai'] as $status) {
            $this->withSession($mechanicSession)
                ->post("/assignments/{$assignmentId}/status", ['status' => $status, 'note' => 'Pembaruan '.$status])
                ->assertSessionHas('success');
        }
        foreach (['Kendaraan dijemput', 'Sampai bengkel', 'QC selesai'] as $status) {
            $this->assertDatabaseHas('service_progresses', ['service_booking_id' => $booking->id, 'status' => $status]);
        }
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $cashier->id, 'type' => 'service_completed']);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $customer->id, 'type' => 'booking_progress']);
        $this->assertDatabaseMissing('workshop_notifications', ['user_id' => $manager->id, 'type' => 'booking_progress']);
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_email' => $cashier->email])
            ->post('/invoices', ['service_booking_id' => $booking->id, 'labor_total' => 100000, 'parts_total' => 150000])
            ->assertSessionHas('success');
        $invoice = $booking->fresh()->invoice;
        $this->assertSame('280000.00', $invoice->grand_total);
        $invoice->update(['issued_at' => now()->subDay()]);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $customer->id, 'type' => 'invoice_issued']);

        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email, 'user_name' => $customer->name])
            ->get('/workspace/invoice')
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee('Bayar melalui Midtrans')
            ->assertDontSee('Bukti pembayaran');
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email])
            ->post("/customer/invoices/{$invoice->id}/payments", ['amount' => 280001])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, $invoice->payments()->count());
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email])
            ->post("/customer/invoices/{$invoice->id}/payments", ['amount' => 280000])
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-snap-token');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'unpaid', 'paid_total' => 0]);
        $pendingPayment = $invoice->fresh()->payments()->where('status', 'pending')->firstOrFail();
        $this->assertSame('midtrans', $pendingPayment->method);
        $this->assertMatchesRegularExpression(
            '/^KG-'.$invoice->id.'-'.$pendingPayment->id.'-[A-Z0-9]{8}$/',
            $pendingPayment->gateway_order_id,
        );
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->get('/workspace/payments')
            ->assertOk()
            ->assertSee('checkout masih menunggu customer')
            ->assertSee($invoice->invoice_number)
            ->assertDontSee('Dana sudah masuk — verifikasi pembayaran');
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->post(route('payments.store', $invoice), ['method' => 'cash', 'amount' => 280000])
            ->assertSessionHasErrors('payment');
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email])
            ->post("/customer/invoices/{$invoice->id}/payments", ['amount' => 280000])
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v2/vtweb/sandbox-snap-token');
        $this->assertSame(1, $invoice->fresh()->payments()->count());
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Sudah selesai']);
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->get('/workspace/booking')
            ->assertOk()
            ->assertSee('class="status done">Sudah selesai', false);
        $this->withSession($mechanicSession)
            ->post("/assignments/{$assignmentId}/status", ['status' => 'Menunggu mekanik antar'])
            ->assertStatus(422);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email])
            ->get('/workspace/invoice')
            ->assertOk()
            ->assertSee('Menunggu pembayaran Midtrans');
        $pendingPaymentId = $invoice->fresh()->payments()->where('status', 'pending')->value('id');
        $this->withSession(['role' => 'manager', 'account_role' => 'manager', 'user_id' => $manager->id, 'user_email' => $manager->email])
            ->post("/payments/{$pendingPaymentId}/confirm")
            ->assertForbidden();
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->post("/payments/{$pendingPaymentId}/confirm")
            ->assertStatus(422);
        $grossAmount = '280000.00';
        $notification = [
            'order_id' => $pendingPayment->gateway_order_id,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'signature_key' => hash('sha512', $pendingPayment->gateway_order_id.'200'.$grossAmount.'SB-Mid-signature-test-secret'),
        ];
        $this->postJson(route('payments.midtrans.notification'), array_merge($notification, [
            'signature_key' => str_repeat('0', 128),
        ]))->assertForbidden();
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'unpaid', 'paid_total' => 0]);
        $this->postJson(route('payments.midtrans.notification'), $notification)->assertStatus(422);
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'unpaid', 'paid_total' => 0]);
        $statusGrossAmount = $grossAmount;
        $this->postJson(route('payments.midtrans.notification'), $notification)->assertOk();
        $this->postJson(route('payments.midtrans.notification'), $notification)->assertOk();
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid', 'paid_total' => 280000]);
        $this->assertDatabaseHas('payments', [
            'id' => $pendingPaymentId,
            'received_by' => null,
            'status' => 'paid',
            'gateway_transaction_id' => 'midtrans-transaction-001',
        ]);
        $this->assertSame(1, WorkshopNotification::where('user_id', $customer->id)->where('type', 'payment_recorded')->count());
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Uang masuk hari ini')
            ->assertSee('Rp 280.000')
            ->assertSee('1 pembayaran tercatat');
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->get('/workspace/receipt?invoice_id='.$invoice->id)
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee('Servis AC')
            ->assertSee('Status pembayaran');
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->get('/workspace/receipt?invoice_id=999999')
            ->assertOk()
            ->assertSee('Invoice tidak ditemukan.');
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Menunggu mekanik antar']);
        $this->assertDatabaseHas('workshop_notifications', ['user_id' => $mechanic->id, 'type' => 'delivery_ready']);
        foreach (['Mekanik menuju rumah', 'Kendaraan diantar'] as $status) {
            $this->withSession($mechanicSession)
                ->post("/assignments/{$assignmentId}/status", ['status' => $status, 'note' => 'Pembaruan '.$status])
                ->assertSessionHas('success');
        }
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Kendaraan diantar']);
        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email])
            ->get('/workspace/booking')
            ->assertOk()
            ->assertSee('class="status done">Kendaraan diantar', false);
        $this->assertNotNull($booking->fresh()->assignment->delivery_scheduled_at);
        $this->withSession($mechanicSession)->get('/workspace/jobs')
            ->assertOk()
            ->assertSee('Tandai selesai');
        $this->withSession($mechanicSession)
            ->post("/assignments/{$assignmentId}/status", ['status' => 'Selesai', 'note' => 'Pembaruan Selesai'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Selesai']);
        $this->assertDatabaseHas('service_progresses', [
            'service_booking_id' => $booking->id,
            'status' => 'Selesai',
            'note' => 'Pembaruan Selesai',
        ]);
        $this->withSession($mechanicSession)
            ->get('/workspace/history')
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Selesai');
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email, 'user_name' => $customer->name])
            ->get('/workspace/tracking')
            ->assertOk()
            ->assertSee('Riwayat pembaruan')
            ->assertSee('class="status done">Selesai', false)
            ->assertSee('Kendaraan diantar')
            ->assertSee('Pembaruan Selesai');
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

    public function test_paid_self_service_booking_is_complete_in_customer_views(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $cashier = User::factory()->create(['role' => 'cashier']);
        $catalog = ServiceCatalog::create([
            'code' => 'SERVIS-SELF-READY',
            'name' => 'Servis berkala',
            'labor_price' => 75000,
            'is_active' => true,
        ]);
        $booking = ServiceBooking::create([
            'booking_code' => 'BK-SELF-READY-001',
            'booking_source' => 'online',
            'user_id' => $customer->id,
            'service_catalog_id' => $catalog->id,
            'service_date' => now()->subDay()->toDateString(),
            'service_time' => '10:00',
            'service' => 'Servis berkala',
            'complaint' => 'Pemeriksaan rutin kendaraan.',
            'pickup_type' => 'self',
            'status' => 'Sudah selesai',
        ]);
        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email];
        $customerSession = ['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email];

        $this->withSession($customerSession)->get('/workspace/tracking')
            ->assertOk()
            ->assertSee('class="status done">Sudah selesai', false);

        $this->withSession($cashierSession)->post(route('invoices.store'), [
            'service_booking_id' => $booking->id,
            'labor_total' => 75000,
            'parts_total' => 0,
        ])->assertSessionHas('success');
        $invoice = $booking->fresh()->invoice;
        $this->withSession($cashierSession)->post(route('payments.store', $invoice), [
            'method' => 'cash',
            'amount' => 75000,
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('service_bookings', [
            'id' => $booking->id,
            'status' => 'Siap diambil customer',
        ]);
        $this->withSession($customerSession)->get('/dashboard')
            ->assertOk()
            ->assertSee('BELUM ADA SERVIS AKTIF')
            ->assertSee('BK-SELF-READY-001');
        $this->withSession($customerSession)->get('/workspace/tracking')
            ->assertOk()
            ->assertSee('BK-SELF-READY-001')
            ->assertSee('Siap diambil customer');
        $this->withSession($customerSession)->get('/workspace/history')
            ->assertOk()
            ->assertSee('Siap diambil customer')
            ->assertDontSee('Tracking');

        $this->withSession($cashierSession)->get('/workspace/payments')
            ->assertOk()
            ->assertSee('Konfirmasi pengambilan')
            ->assertSee($invoice->invoice_number);
        $this->withSession($cashierSession)->post(route('cashier.customer-pickup.confirm', $invoice))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_bookings', [
            'id' => $booking->id,
            'status' => 'Sudah diambil customer',
        ]);
        $this->assertDatabaseHas('service_progresses', [
            'service_booking_id' => $booking->id,
            'updated_by' => $cashier->id,
            'status' => 'Sudah diambil customer',
        ]);
        $this->withSession($cashierSession)->post(route('cashier.customer-pickup.confirm', $invoice))
            ->assertStatus(422);
        $this->withSession($customerSession)->get('/workspace/tracking')
            ->assertOk()
            ->assertSee('Sudah diambil customer');
        $this->withSession($customerSession)->get('/workspace/history')
            ->assertOk()
            ->assertSee('Sudah diambil customer')
            ->assertDontSee('Tracking');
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
        $cashierSession = ['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name];

        $this->withSession(['role' => 'manager', 'account_role' => 'manager', 'is_manager' => true, 'user_id' => $manager->id, 'user_email' => $manager->email, 'user_name' => $manager->name])
            ->get('/workspace/dashboard')
            ->assertOk()
            ->assertSee($booking->booking_code);

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_id' => $cashier->id, 'user_email' => $cashier->email, 'user_name' => $cashier->name])
            ->get('/workspace/booking')
            ->assertOk()
            ->assertSee($booking->booking_code)
            ->assertSee('Setujui & tugaskan mekanik');

        $this->withSession($cashierSession)
            ->get('/workspace/invoice')
            ->assertOk()
            ->assertDontSee($booking->booking_code);
        $this->withSession($cashierSession)
            ->post('/invoices', ['service_booking_id' => $booking->id, 'labor_total' => 100000, 'parts_total' => 0])
            ->assertStatus(422);
        $this->assertDatabaseMissing('invoices', ['service_booking_id' => $booking->id]);

        $this->withSession($cashierSession)
            ->get('/workspace/assignment')
            ->assertRedirect(route('workspace.section', 'booking'));

        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_id' => $mechanic->id, 'user_email' => $mechanic->email, 'user_name' => $mechanic->name])
            ->get('/workspace/jobs')
            ->assertOk();

        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Menunggu persetujuan kasir']);
    }

    public function test_customer_can_book_a_service_and_sparepart_request_together(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $part = SparePart::create([
            'sku' => 'BOOKING-PART-REQUEST',
            'name' => 'Sparepart permintaan booking',
            'unit' => 'pcs',
            'purchase_price' => 30000,
            'selling_price' => 50000,
            'stock' => 3,
            'minimum_stock' => 1,
        ]);
        $service = ServiceCatalog::create([
            'code' => 'BOOKING-SERVICE-REQUEST',
            'name' => 'Servis booking pilihan',
            'labor_price' => 125000,
            'spare_part_quantity' => 0,
            'is_active' => true,
        ]);

        $this->withSession([
            'role' => 'customer',
            'account_role' => 'customer',
            'user_id' => $customer->id,
            'user_email' => $customer->email,
        ])->post(route('booking.store'), [
            'date' => now()->addDay()->toDateString(),
            'time' => '10:00',
            'service_catalog_id' => $service->id,
            'spare_part_ids' => [$part->id],
            'pickup' => 'self',
            'complaint' => 'Mohon periksa servis dan sparepart ini.',
        ])->assertRedirect(route('workspace.section', 'tracking'));

        $booking = ServiceBooking::query()->latest('id')->firstOrFail();
        $this->assertSame($service->id, $booking->service_catalog_id);
        $this->assertSame([$part->id], $booking->requested_spare_part_ids);
        $this->assertSame('Servis booking pilihan', $booking->service);
    }

    public function test_public_landing_page_and_slot_capacity_are_available(): void
    {
        $date = now()->addDay()->toDateString();
        $this->get('/')
            ->assertOk()
            ->assertSee('Servis mobil terasa lebih pasti.')
            ->assertSee('application/ld+json');

        foreach (range(1, 2) as $index) {
            ServiceBooking::create([
                'booking_code' => 'BK-SLOT-'.$index,
                'customer_name' => 'Customer '.$index,
                'customer_phone' => '0812345678'.$index,
                'booking_source' => 'online',
                'service_date' => $date,
                'service_time' => '10:00',
                'service' => 'Servis umum',
                'complaint' => 'Pemeriksaan kendaraan rutin.',
                'pickup_type' => 'self',
            ]);
        }

        $this->get(route('booking.slots', ['date' => $date]))
            ->assertOk()
            ->assertJsonPath('slots.1.value', '10:00')
            ->assertJsonPath('slots.1.remaining', 0)
            ->assertJsonPath('slots.1.available', false);
        $customer = User::factory()->create(['role' => 'customer']);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_id' => $customer->id, 'user_email' => $customer->email])
            ->post(route('booking.store'), [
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
