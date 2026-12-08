<?php

namespace App\Services;

use App\Models\DailySale;
use App\Models\InventoryLog;
use App\Models\Material;
use App\Models\RegressionModel;
use App\Models\RegressionModelDetail;
use App\Services\Regression\RegressionException;
use App\Services\Regression\RegressionResult;
use Illuminate\Support\Facades\DB;

/**
 * Proses training (pembentukan persamaan regresi) per bahan baku.
 *
 *   Y  = pemakaian bahan per hari (total inventory_logs bertipe "out")
 *   X1 = jumlah porsi terjual (daily_sales.total_portions)
 *   X2 = jumlah pelanggan     (daily_sales.total_customers)
 *
 * Hasil training disimpan ke regression_models (persamaan + metrik)
 * dan regression_model_details (aktual vs prediksi per hari).
 */
class RegressionTrainingService
{
    public const FEATURE_NAMES = ['Jumlah Porsi', 'Jumlah Pelanggan'];

    /** Di bawah jumlah ini hasil regresi diberi peringatan "kurang dapat diandalkan". */
    public const RECOMMENDED_MIN_SAMPLES = 10;

    public function __construct(
        private readonly MultipleLinearRegressionService $regression,
    ) {}

    /**
     * Latih model untuk satu bahan dan simpan hasilnya.
     *
     * @param  bool  $activate  Jadikan model ini model aktif untuk prediksi bahan tersebut
     *
     * @throws RegressionException jika data tidak cukup atau tidak dapat dihitung
     */
    public function train(
        Material $material,
        ?int $userId = null,
        ?string $startDate = null,
        ?string $endDate = null,
        bool $activate = true,
    ): RegressionModel {
        $dataset = $this->historicalData($material->id, $startDate, $endDate);

        if ($dataset === []) {
            throw new RegressionException("Belum ada data historis untuk {$material->name} pada periode yang dipilih.");
        }

        $result = $this->fit($dataset);

        return DB::transaction(function () use ($material, $userId, $dataset, $result, $activate): RegressionModel {
            if ($activate) {
                RegressionModel::where('material_id', $material->id)->update(['is_active' => false]);
            }

            $model = RegressionModel::create($result->toModelAttributes() + [
                'material_id' => $material->id,
                'user_id' => $userId,
                'data_start_date' => $dataset[0]['date'],
                'data_end_date' => $dataset[count($dataset) - 1]['date'],
                'is_active' => $activate,
            ]);

            $details = [];
            foreach ($dataset as $i => $row) {
                $actual = $result->actual[$i];
                $details[] = [
                    'regression_model_id' => $model->id,
                    'date' => $row['date'],
                    'features' => json_encode([$row['total_portions'], $row['total_customers']]),
                    'actual' => $actual,
                    'predicted' => $result->fitted[$i],
                    'residual' => $result->residuals[$i],
                    'ape' => $actual != 0.0 ? abs($result->residuals[$i] / $actual) * 100 : null,
                ];
            }

            foreach (array_chunk($details, 500) as $chunk) {
                RegressionModelDetail::insert($chunk);
            }

            return $model;
        });
    }

    /**
     * Latih semua bahan sekaligus. Bahan yang gagal dicatat pesannya, tidak menghentikan proses.
     *
     * @return array{trained: list<RegressionModel>, failed: array<string, string>}
     */
    public function trainAll(?int $userId = null, ?string $startDate = null, ?string $endDate = null): array
    {
        $trained = [];
        $failed = [];

        foreach (Material::orderBy('code')->orderBy('name')->get() as $material) {
            try {
                $trained[] = $this->train($material, $userId, $startDate, $endDate);
            } catch (RegressionException $e) {
                $failed[$material->name] = $e->getMessage();
            }
        }

        return compact('trained', 'failed');
    }

    /**
     * Jadikan model ini satu-satunya model aktif untuk bahannya.
     */
    public function activate(RegressionModel $model): void
    {
        DB::transaction(function () use ($model): void {
            RegressionModel::where('material_id', $model->material_id)->update(['is_active' => false]);
            // Query langsung: $model->update() akan dilewati Eloquent bila objek di memori
            // masih mencatat is_active = true, padahal di database sudah di-set false di atas.
            RegressionModel::whereKey($model->id)->update(['is_active' => true]);
        });

        $model->refresh();
    }

    /**
     * Hitung ulang regresi dari data detail yang tersimpan, untuk menampilkan
     * matriks X^T X, X^T Y, dan (X^T X)^-1 (perhitungan manual Bab 4).
     */
    public function recompute(RegressionModel $model): RegressionResult
    {
        $details = $model->details()->orderBy('date')->get();

        return $this->regression->fit(
            $details->map(fn (RegressionModelDetail $d) => $d->features)->all(),
            $details->map(fn (RegressionModelDetail $d) => $d->actual)->all(),
            $model->feature_names,
        );
    }

    /**
     * Gabungkan penjualan harian (X) dengan total pemakaian bahan (Y) berdasarkan tanggal.
     * Hanya tanggal yang memiliki keduanya yang dipakai.
     *
     * @return list<array{date: string, total_portions: int, total_customers: int, inventory_usage: float}>
     */
    public function historicalData(int $materialId, ?string $startDate = null, ?string $endDate = null): array
    {
        $usageByDate = InventoryLog::where('material_id', $materialId)
            ->where('type', 'out')
            ->when($startDate, fn ($q) => $q->where('date', '>=', $startDate))
            ->when($endDate, fn ($q) => $q->where('date', '<=', $endDate))
            ->selectRaw('date, SUM(quantity) as total_used')
            ->groupBy('date')
            ->pluck('total_used', 'date');

        if ($usageByDate->isEmpty()) {
            return [];
        }

        $dailySales = DailySale::whereIn('date', $usageByDate->keys())
            ->orderBy('date')
            ->get();

        $data = [];
        foreach ($dailySales as $sale) {
            $data[] = [
                'date' => (string) $sale->date,
                'total_portions' => $sale->total_portions,             // X1
                'total_customers' => $sale->total_customers,           // X2
                'inventory_usage' => (float) $usageByDate[$sale->date], // Y
            ];
        }

        return $data;
    }

    /**
     * Jumlah hari yang memiliki data X dan Y per bahan (untuk ditampilkan sebelum training).
     *
     * @return array<int, int> material_id => jumlah hari
     */
    public function sampleCounts(): array
    {
        return InventoryLog::query()
            ->join('daily_sales', 'daily_sales.date', '=', 'inventory_logs.date')
            ->where('inventory_logs.type', 'out')
            ->selectRaw('inventory_logs.material_id, COUNT(DISTINCT inventory_logs.date) as days')
            ->groupBy('inventory_logs.material_id')
            ->pluck('days', 'material_id')
            ->map(fn ($days) => (int) $days)
            ->all();
    }

    /**
     * @param  list<array{date: string, total_portions: int, total_customers: int, inventory_usage: float}>  $dataset
     */
    private function fit(array $dataset): RegressionResult
    {
        return $this->regression->fit(
            array_map(fn (array $row): array => [$row['total_portions'], $row['total_customers']], $dataset),
            array_column($dataset, 'inventory_usage'),
            self::FEATURE_NAMES,
        );
    }
}
