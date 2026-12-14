<?php

namespace Database\Seeders;

use App\Models\SparePart;
use Illuminate\Database\Seeder;

class CommonSparePartsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['sku' => 'OLI-10W40', 'name' => 'Oli mesin 10W-40', 'unit' => 'botol', 'purchase_price' => 55000, 'selling_price' => 75000, 'stock' => 20, 'minimum_stock' => 3],
            ['sku' => 'KAMPAS-REM', 'name' => 'Kampas rem depan', 'unit' => 'set', 'purchase_price' => 140000, 'selling_price' => 190000, 'stock' => 12, 'minimum_stock' => 2],
            ['sku' => 'FILTER-OLI', 'name' => 'Filter oli mesin', 'unit' => 'pcs', 'purchase_price' => 35000, 'selling_price' => 50000, 'stock' => 15, 'minimum_stock' => 3],
            ['sku' => 'FILTER-UDARA', 'name' => 'Filter udara mesin', 'unit' => 'pcs', 'purchase_price' => 80000, 'selling_price' => 115000, 'stock' => 8, 'minimum_stock' => 2],
            ['sku' => 'FILTER-KABIN', 'name' => 'Filter AC kabin', 'unit' => 'pcs', 'purchase_price' => 70000, 'selling_price' => 100000, 'stock' => 8, 'minimum_stock' => 2],
            ['sku' => 'BUSI-STANDAR', 'name' => 'Busi standar', 'unit' => 'pcs', 'purchase_price' => 30000, 'selling_price' => 45000, 'stock' => 24, 'minimum_stock' => 4],
            ['sku' => 'COOLANT-1L', 'name' => 'Coolant radiator 1 L', 'unit' => 'botol', 'purchase_price' => 30000, 'selling_price' => 45000, 'stock' => 10, 'minimum_stock' => 2],
            ['sku' => 'MINYAK-REM-DOT3', 'name' => 'Minyak rem DOT 3', 'unit' => 'botol', 'purchase_price' => 35000, 'selling_price' => 50000, 'stock' => 8, 'minimum_stock' => 2],
            ['sku' => 'OLI-TRANSMISI', 'name' => 'Oli transmisi 1 L', 'unit' => 'botol', 'purchase_price' => 65000, 'selling_price' => 90000, 'stock' => 8, 'minimum_stock' => 2],
            ['sku' => 'KAMPAS-REM-BELAKANG', 'name' => 'Kampas rem belakang', 'unit' => 'set', 'purchase_price' => 125000, 'selling_price' => 175000, 'stock' => 8, 'minimum_stock' => 2],
            ['sku' => 'WIPER-UNIVERSAL', 'name' => 'Karet wiper universal', 'unit' => 'pcs', 'purchase_price' => 45000, 'selling_price' => 70000, 'stock' => 10, 'minimum_stock' => 2],
            ['sku' => 'AKI-NS40', 'name' => 'Aki mobil 12 V tipe NS40', 'unit' => 'unit', 'purchase_price' => 650000, 'selling_price' => 800000, 'stock' => 4, 'minimum_stock' => 1],
            ['sku' => 'V-BELT', 'name' => 'V-belt alternator', 'unit' => 'pcs', 'purchase_price' => 85000, 'selling_price' => 120000, 'stock' => 6, 'minimum_stock' => 2],
        ] as $part) {
            $sku = $part['sku'];
            unset($part['sku']);

            SparePart::firstOrCreate(['sku' => $sku], $part);
        }
    }
}
