<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OperationsWorkspaceTest extends TestCase
{
    public function test_each_role_can_open_its_complete_workspace_menu(): void
    {
        $dashboardCopy = [
            'manager' => 'Seluruh bengkel dalam satu pandangan.',
            'cashier' => 'Semua pembayaran terkendali.',
            'mechanic' => 'Ada 3 tugas prioritas.',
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
        $response = $this->withSession(['role' => 'customer', 'user_name' => 'Test User'])
            ->post('/booking', [
                'date' => now()->addDay()->toDateString(), 'time' => '09:00',
                'service' => 'Servis AC', 'pickup' => 'pickup',
                'address' => 'Jl. Contoh No. 1', 'pickup_time' => '08:30',
                'complaint' => 'AC tidak dingin dan terdengar bunyi berisik.',
            ]);

        $response->assertRedirect('/workspace/tracking')->assertSessionHas('bookings.0.complaint', 'AC tidak dingin dan terdengar bunyi berisik.');
        $this->followingRedirects()->get('/workspace/tracking')
            ->assertSee('TRACKING BOOKING ASLI')
            ->assertSee('AC tidak dingin dan terdengar bunyi berisik.');
    }

    public function test_password_can_be_reset_through_a_valid_email_token(): void
    {
        Mail::fake();

        $this->post('/forgot-password', ['email' => 'manager@bengkel.test'])
            ->assertSessionHas('status');

        Cache::put('bengkel-password-reset:test-reset-token', 'manager@bengkel.test', now()->addHour());
        $this->post('/reset-password', [
            'token' => 'test-reset-token',
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertRedirect('/login');

        $this->post('/login', ['email' => 'manager@bengkel.test', 'password' => 'password-baru'])
            ->assertRedirect('/dashboard');
    }
}
