<?php

namespace Tests\Feature;

use App\Models\User;
use App\Mail\ResetPasswordLink;
use App\Models\ServiceBooking;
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
            'mechanic' => 'Job mekanik yang ditugaskan Manager.',
            'customer' => 'Kendaraanmu dalam pantauan.',
        ];
        $menus = [
            'manager' => ['dashboard', 'data', 'pricing', 'assignment', 'notifications'],
            'cashier' => ['dashboard', 'invoice', 'payments', 'transactions', 'reports', 'receipt'],
            'mechanic' => ['jobs', 'pickup', 'service', 'delivery'],
            'customer' => ['booking', 'tracking', 'invoice', 'history'],
        ];

        foreach ($menus as $role => $sections) {
            $this->withSession(['role' => $role, 'user_name' => 'Test User'])
                ->get('/dashboard')->assertOk()->assertSee($dashboardCopy[$role]);

            foreach ($sections as $section) {
                $this->withSession(['role' => $role, 'user_name' => 'Test User'])
                    ->get('/workspace/'.$section)->assertOk();
            }
        }
    }

    public function test_customer_can_create_a_pickup_booking(): void
    {
        $user = User::factory()->create(['role' => 'customer']);
        $response = $this->withSession(['role' => 'customer', 'user_name' => $user->name, 'user_email' => $user->email])
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(), 'time' => '09:00',
                'service' => 'Servis AC', 'pickup' => 'pickup',
                'address' => 'Jl. Contoh No. 1', 'pickup_time' => '08:30',
                'complaint' => 'AC tidak dingin dan terdengar bunyi berisik.',
            ]);

        $response->assertRedirect('/workspace/tracking');
        $this->assertDatabaseHas('service_bookings', ['user_id' => $user->id, 'complaint' => 'AC tidak dingin dan terdengar bunyi berisik.']);
        $this->withSession(['role' => 'customer', 'user_name' => $user->name, 'user_email' => $user->email])->get('/workspace/tracking')
            ->assertSee('TRACKING BOOKING ASLI')
            ->assertSee('AC tidak dingin dan terdengar bunyi berisik.');
    }

    public function test_manager_can_preview_all_four_role_workspaces(): void
    {
        foreach (['manager', 'cashier', 'mechanic', 'customer'] as $role) {
            $this->withSession([
                'role' => 'manager',
                'account_role' => 'manager',
                'is_manager' => true,
                'user_name' => 'Andi Saputra',
            ])->post('/dashboard/role', ['role' => $role])
                ->assertRedirect('/dashboard')
                ->assertSessionHas('role', 'manager')
                ->assertSessionHas('preview_role', $role);
        }
    }

    public function test_manager_role_stays_manager_while_previewing_customer(): void
    {
        $manager = User::factory()->create(['email' => 'owner@bengkel.test', 'role' => 'manager']);

        $this->post('/login', ['email' => $manager->email, 'password' => 'password'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('role', 'manager')
            ->assertSessionHas('account_role', 'manager');

        $this->post('/dashboard/role', ['role' => 'customer'])
            ->assertRedirect('/dashboard')
            ->assertSessionHas('role', 'manager')
            ->assertSessionHas('preview_role', 'customer');

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('Pratinjau Customer')
            ->assertSee('Kendaraanmu dalam pantauan.');
    }

    public function test_legacy_manager_email_is_seeded_with_manager_role(): void
    {
        User::factory()->create(['email' => 'manajer@bengkel.com', 'role' => 'customer']);

        $this->seed();

        $this->assertDatabaseHas('users', [
            'email' => 'manajer@bengkel.com',
            'role' => 'manager',
        ]);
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
            'pickup_type' => 'pickup',
            'pickup_address' => 'Jl. Contoh 1',
            'pickup_time' => '08:30',
        ]);

        $this->withSession(['role' => 'manager', 'account_role' => 'manager', 'is_manager' => true, 'user_id' => $manager->id])
            ->post('/assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanic->id])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_assignments', ['service_booking_id' => $booking->id, 'mechanic_id' => $mechanic->id]);

        $assignmentId = $booking->fresh()->assignment->id;
        $this->withSession(['role' => 'mechanic', 'account_role' => 'mechanic', 'user_email' => $mechanic->email])
            ->post("/assignments/{$assignmentId}/status", ['status' => 'Sampai bengkel', 'progress_percent' => 25])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('service_bookings', ['id' => $booking->id, 'status' => 'Sampai bengkel']);

        $this->withSession(['role' => 'cashier', 'account_role' => 'cashier', 'user_email' => $cashier->email])
            ->post('/invoices', ['service_booking_id' => $booking->id, 'labor_total' => 100000, 'parts_total' => 150000])
            ->assertSessionHas('success');
        $invoice = $booking->fresh()->invoice;
        $this->assertSame('280000.00', $invoice->grand_total);

        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email, 'user_name' => $customer->name])
            ->get('/workspace/invoice')->assertOk()->assertSee($invoice->invoice_number);
        $this->withSession(['role' => 'customer', 'account_role' => 'customer', 'user_email' => $customer->email])
            ->post("/customer/invoices/{$invoice->id}/payments", ['method' => 'qris', 'amount' => 280000])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'status' => 'paid', 'paid_total' => 280000]);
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
