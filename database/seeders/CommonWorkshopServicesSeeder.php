<?php

namespace Database\Seeders;

use App\Models\ServiceCatalog;
use App\Models\SparePart;
use Illuminate\Database\Seeder;

class CommonWorkshopServicesSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['code' => 'SERVIS-BERKALA-RINGAN', 'name' => 'Servis berkala ringan', 'labor_price' => 180000],
            ['code' => 'TUNE-UP-MESIN', 'name' => 'Tune up mesin', 'labor_price' => 200000],
            ['code' => 'SCAN-DIAGNOSTIK-ECU', 'name' => 'Scan diagnostik ECU', 'labor_price' => 150000],
            ['code' => 'BERSIHKAN-THROTTLE-BODY', 'name' => 'Pembersihan throttle body', 'labor_price' => 150000],
            ['code' => 'SERVIS-AC-DASAR', 'name' => 'Servis AC dasar', 'labor_price' => 200000],
            ['code' => 'FLUSH-COOLANT', 'name' => 'Flush coolant radiator', 'labor_price' => 150000],
            ['code' => 'SPOORING-RODA', 'name' => 'Spooring roda', 'labor_price' => 250000],
            ['code' => 'BALANCING-4-RODA', 'name' => 'Balancing 4 roda', 'labor_price' => 160000],
            ['code' => 'CEK-KAKI-KAKI', 'name' => 'Pemeriksaan kaki-kaki', 'labor_price' => 100000],
            ['code' => 'CEK-AKI-PENGISIAN', 'name' => 'Pemeriksaan aki dan sistem pengisian', 'labor_price' => 50000],
            ['code' => 'SERVIS-TRANSMISI', 'name' => 'Servis transmisi', 'labor_price' => 250000],
        ] as $service) {
            ServiceCatalog::firstOrCreate(
                ['code' => $service['code']],
                $service + ['spare_part_id' => null, 'spare_part_quantity' => 0, 'is_active' => true],
            );
        }

        foreach ([
            ['sku' => 'OLI-10W40', 'code' => 'GANTI-OLI', 'name' => 'Ganti oli mesin', 'labor_price' => 80000],
            ['sku' => 'KAMPAS-REM', 'code' => 'SERVIS-REM', 'name' => 'Servis rem', 'labor_price' => 120000],
            ['sku' => 'FILTER-OLI', 'code' => 'PASANG-FILTER-OLI', 'name' => 'Ganti filter oli mesin', 'labor_price' => 35000],
            ['sku' => 'FILTER-UDARA', 'code' => 'PASANG-FILTER-UDARA', 'name' => 'Ganti filter udara mesin', 'labor_price' => 40000],
            ['sku' => 'FILTER-KABIN', 'code' => 'FILTER-AC-KABIN', 'name' => 'Ganti filter AC kabin', 'labor_price' => 40000],
            ['sku' => 'BUSI-STANDAR', 'code' => 'PASANG-BUSI-STANDAR', 'name' => 'Ganti busi standar', 'labor_price' => 50000],
            ['sku' => 'COOLANT-1L', 'code' => 'GANTI-COOLANT', 'name' => 'Ganti coolant radiator', 'labor_price' => 80000],
            ['sku' => 'MINYAK-REM-DOT3', 'code' => 'GANTI-MINYAK-REM', 'name' => 'Ganti minyak rem', 'labor_price' => 80000],
            ['sku' => 'OLI-TRANSMISI', 'code' => 'GANTI-OLI-TRANSMISI', 'name' => 'Ganti oli transmisi', 'labor_price' => 100000],
            ['sku' => 'KAMPAS-REM-BELAKANG', 'code' => 'PASANG-KAMPAS-REM-BELAKANG', 'name' => 'Ganti kampas rem belakang', 'labor_price' => 150000],
            ['sku' => 'WIPER-UNIVERSAL', 'code' => 'PASANG-WIPER', 'name' => 'Ganti karet wiper', 'labor_price' => 15000],
            ['sku' => 'AKI-NS40', 'code' => 'PASANG-AKI-NS40', 'name' => 'Ganti aki NS40', 'labor_price' => 30000],
            ['sku' => 'V-BELT', 'code' => 'PASANG-V-BELT', 'name' => 'Ganti V-belt alternator', 'labor_price' => 100000],
        ] as $service) {
            $part = SparePart::query()->where('sku', $service['sku'])->firstOrFail();
            $catalog = ServiceCatalog::firstOrCreate(
                ['code' => $service['code']],
                [
                    'name' => $service['name'],
                    'labor_price' => $service['labor_price'],
                    'spare_part_id' => $part->id,
                    'spare_part_quantity' => 1,
                    'is_active' => true,
                ],
            );

            if ((int) $catalog->spare_part_id !== $part->id || (int) $catalog->spare_part_quantity !== 1) {
                $catalog->update([
                    'spare_part_id' => $part->id,
                    'spare_part_quantity' => 1,
                ]);
            }
        }
    }
}
