<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\ServiceAssignment;
use App\Models\Invoice;
use App\Models\SparePart;
use App\Models\ServiceCatalog;
use App\Models\WorkshopPricingRule;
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
            ['name' => 'Mekanik 1', 'email' => 'mekanik1@bengkel.test', 'role' => 'mechanic', 'password' => 'password123'],
            ['name' => 'Mekanik 2', 'email' => 'mekanik2@bengkel.test', 'role' => 'mechanic', 'password' => 'password123'],
            ['name' => 'Raka Pratama', 'email' => 'pelanggan@bengkel.test', 'role' => 'customer', 'password' => 'pelanggan123'],
        ];

        foreach ($accounts as $account) {
            $user = User::firstOrNew(['email' => $account['email']]);

            if (! $user->exists) {
                $user->fill($account);
            } else {
                // Preserve existing profile/password, but repair a legacy default role.
                $user->role = $account['role'];
                $user->name = $account['name'];
                if (in_array($account['email'], ['mekanik1@bengkel.test', 'mekanik2@bengkel.test'], true)) {
                    $user->password = $account['password'];
                }
            }

            $user->save();
        }

        User::query()
            ->whereIn('role', ['manager', 'owner'])
            ->where('email', '!=', 'manager@bengkel.test')
            ->update(['role' => 'customer']);

        foreach (['manajer@bengkel.com', 'kasir@bengkel.com', 'mekanik@bengkel.com', 'pelanggan@bengkel.com'] as $legacyEmail) {
            $legacyAccount = User::where('email', $legacyEmail)->first();
            if (! $legacyAccount || $legacyAccount->bookings()->exists()) {
                continue;
            }
            if (ServiceAssignment::where('mechanic_id', $legacyAccount->id)->exists()) {
                continue;
            }
            if (Invoice::where('cashier_id', $legacyAccount->id)->exists()) {
                continue;
            }

            $legacyAccount->delete();
        }

        $oil = SparePart::firstOrCreate(['sku' => 'OLI-10W40'], [
            'name' => 'Oli mesin 10W-40', 'unit' => 'botol', 'purchase_price' => 55000,
            'selling_price' => 75000, 'stock' => 20, 'minimum_stock' => 3,
        ]);
        $brakePad = SparePart::firstOrCreate(['sku' => 'KAMPAS-REM'], [
            'name' => 'Kampas rem depan', 'unit' => 'set', 'purchase_price' => 140000,
            'selling_price' => 190000, 'stock' => 12, 'minimum_stock' => 2,
        ]);

        foreach ([
            ['code' => 'SERVIS-UMUM', 'name' => 'Servis umum', 'labor_price' => 100000, 'spare_part_id' => null, 'spare_part_quantity' => 0],
            ['code' => 'GANTI-OLI', 'name' => 'Ganti oli mesin', 'labor_price' => 80000, 'spare_part_id' => $oil->id, 'spare_part_quantity' => 1],
            ['code' => 'SERVIS-REM', 'name' => 'Servis rem', 'labor_price' => 120000, 'spare_part_id' => $brakePad->id, 'spare_part_quantity' => 1],
        ] as $catalog) {
            ServiceCatalog::updateOrCreate(['code' => $catalog['code']], $catalog + ['is_active' => true]);
        }

        WorkshopPricingRule::firstOrCreate(['is_active' => true], [
            'pickup_delivery_fee' => 30000, 'discount_type' => 'none', 'discount_value' => 0,
        ]);
    }
}
    
