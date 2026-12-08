<?php

namespace Database\Seeders;

use App\Models\DailySale;
use App\Models\InventoryLog;
use App\Models\Material;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Data dummy untuk uji coba sistem (BUKAN data asli Baso A Fung).
 *
 * Pola pemakaian dibuat mengikuti model linear:
 *   Y (pemakaian) = perPortion * X1 (porsi) + perCustomer * X2 (pelanggan) + noise
 * sehingga hasil regresi seharusnya mendekati koefisien di bawah.
 * Ganti dengan data historis asli melalui fitur impor Excel.
 */
class DummyDataSeeder extends Seeder
{
    private const DAYS = 90;

    /**
     * [kode, nama, satuan, stok minimum, pemakaian per porsi, pemakaian per pelanggan, noise maks]
     */
    private const MATERIALS = [
        ['BHN-001', 'Baso Gepeng',   'butir', 300, 2.0,   0.30,  15],
        ['BHN-002', 'Baso Urat',     'butir', 250, 1.5,   0.20,  12],
        ['BHN-003', 'Baso Tahu',     'butir', 150, 1.0,   0.10,  8],
        ['BHN-004', 'Tetelan',       'kg',    5,   0.03,  0.005, 0.4],
        ['BHN-005', 'Bawang Goreng', 'kg',    2,   0.008, 0.002, 0.15],
        ['BHN-006', 'Sambal',        'kg',    2,   0.01,  0.004, 0.2],
        ['BHN-007', 'Saos',          'liter', 2,   0.006, 0.003, 0.15],
        ['BHN-008', 'Kecap',         'liter', 2,   0.005, 0.002, 0.12],
        ['BHN-009', 'Jeruk Nipis',   'buah',  50,  0.3,   0.4,   6],
    ];

    public function run(): void
    {
        mt_srand(2026); // hasil acak yang sama setiap seeding, agar mudah dicocokkan

        $materials = [];
        foreach (self::MATERIALS as [$code, $name, $unit, $minStock, $perPortion, $perCustomer, $noise]) {
            $material = Material::create([
                'code' => $code,
                'name' => $name,
                'unit' => $unit,
                'min_stock' => $minStock,
            ]);
            $materials[] = compact('material', 'perPortion', 'perCustomer', 'noise');
        }

        $startDate = Carbon::today()->subDays(self::DAYS);

        // Stok awal cukup besar untuk seluruh periode.
        foreach ($materials as $item) {
            InventoryLog::create([
                'material_id' => $item['material']->id,
                'type' => 'in',
                'quantity' => round(($item['perPortion'] * 300 + $item['perCustomer'] * 200) * (self::DAYS + 10), 2),
                'date' => $startDate->copy()->subDay()->toDateString(),
                'notes' => 'Stok awal',
            ]);
        }

        for ($day = 0; $day < self::DAYS; $day++) {
            $date = $startDate->copy()->addDays($day);
            $isWeekend = $date->isWeekend();

            // Akhir pekan lebih ramai.
            $customers = mt_rand(80, 160) + ($isWeekend ? mt_rand(40, 80) : 0);
            // Satu pelanggan rata-rata memesan 1,1 - 1,6 porsi.
            $portions = (int) round($customers * mt_rand(110, 160) / 100);

            DailySale::create([
                'date' => $date->toDateString(),
                'total_portions' => $portions,
                'total_customers' => $customers,
                'total_sales' => $portions * mt_rand(24000, 26000),
            ]);

            foreach ($materials as $item) {
                $noise = (mt_rand(-1000, 1000) / 1000) * $item['noise'];
                $usage = $item['perPortion'] * $portions + $item['perCustomer'] * $customers + $noise;

                InventoryLog::create([
                    'material_id' => $item['material']->id,
                    'type' => 'out',
                    'quantity' => max(0, round($usage, 2)),
                    'date' => $date->toDateString(),
                    'notes' => 'Pemakaian harian',
                ]);
            }
        }
    }
}
