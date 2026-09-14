<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $accounts = [
            ['name' => 'Andi Saputra', 'email' => 'manager@bengkel.test', 'role' => 'manager', 'password' => 'manager123'],
            ['name' => 'Sinta Maharani', 'email' => 'kasir@bengkel.test', 'role' => 'cashier', 'password' => 'kasir123'],
            ['name' => 'Doni Saputra', 'email' => 'mekanik@bengkel.test', 'role' => 'mechanic', 'password' => 'mekanik123'],
            ['name' => 'Raka Pratama', 'email' => 'pelanggan@bengkel.test', 'role' => 'customer', 'password' => 'pelanggan123'],
        ];

        foreach ($accounts as $account) {
            $user = User::firstOrNew(['email' => $account['email']]);

            if (! $user->exists) {
                $user->fill($account);
            } else {
                // Preserve existing profile/password, but repair a legacy default role.
                $user->role = $account['role'];
            }

            $user->save();
        }

        // Legacy local accounts from the original project. Only their role is repaired.
        foreach ([
            'manajer@bengkel.com' => 'manager',
            'kasir@bengkel.com' => 'cashier',
            'mekanik@bengkel.com' => 'mechanic',
            'pelanggan@bengkel.com' => 'customer',
        ] as $email => $role) {
            User::where('email', $email)->update(['role' => $role]);
        }
    }
}
