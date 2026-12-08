<?php

namespace App\Services;

use App\Models\DailySale;
use App\Models\Material;
use App\Models\StockPrediction;
use App\Services\Regression\RegressionException;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Prediksi kebutuhan stok periode berikutnya memakai model regresi AKTIF tiap bahan.
 *
 *   Ŷ (kebutuhan)  = b0 + b1 * X1 (rencana porsi) + b2 * X2 (rencana pelanggan)
 *   Rekomendasi    = max(0, Ŷ + stok minimum - stok saat ini)
 *
 * Nilai X diisi pengguna (perkiraan porsi & pelanggan pada tanggal target).
 * Sebagai bantuan, suggestInputs() menyarankan rata-rata hari yang sama
 * pada beberapa minggu terakhir.
 */
class PredictionService
{
    /** Jumlah minggu ke belakang untuk saran nilai X. */
    public const SUGGESTION_WEEKS = 4;

    /**
     * Prediksi satu bahan dan simpan ke riwayat.
     *
     * @throws RegressionException bila bahan belum memiliki model aktif
     */
    public function predict(
        Material $material,
        CarbonInterface $targetDate,
        int $portions,
        int $customers,
        ?int $userId = null,
    ): StockPrediction {
        $model = $material->activeRegressionModel;

        if ($model === null) {
            throw new RegressionException("{$material->name} belum memiliki model regresi aktif. Lakukan training terlebih dahulu.");
        }

        $inputs = [$portions, $customers];
        $predicted = round(max(0.0, $model->predict($inputs)), 2);
        $currentStock = $material->currentStock();
        $recommended = round(max(0.0, $predicted + (float) $material->min_stock - $currentStock), 2);

        return StockPrediction::create([
            'material_id' => $material->id,
            'regression_model_id' => $model->id,
            'user_id' => $userId,
            'target_date' => $targetDate->toDateString(),
            'input_values' => $inputs,
            'predicted_quantity' => $predicted,
            'current_stock' => $currentStock,
            'recommended_order' => $recommended,
        ]);
    }

    /**
     * Prediksi semua bahan yang memiliki model aktif sekaligus (X berlaku untuk seluruh restoran).
     *
     * @return array{predictions: list<StockPrediction>, skipped: list<string>}
     */
    public function predictAll(CarbonInterface $targetDate, int $portions, int $customers, ?int $userId = null): array
    {
        $materials = Material::with('activeRegressionModel')->withStockTotals()
            ->orderBy('code')->orderBy('name')->get();

        $predictions = [];
        $skipped = [];

        DB::transaction(function () use ($materials, $targetDate, $portions, $customers, $userId, &$predictions, &$skipped) {
            foreach ($materials as $material) {
                if ($material->activeRegressionModel === null) {
                    $skipped[] = $material->name;

                    continue;
                }

                $predictions[] = $this->predict($material, $targetDate, $portions, $customers, $userId);
            }
        });

        return compact('predictions', 'skipped');
    }

    /**
     * Saran nilai X untuk tanggal target: rata-rata porsi & pelanggan pada hari yang sama
     * (mis. sama-sama Sabtu) dalam beberapa minggu terakhir. Bila tidak ada, rata-rata 30 hari terakhir.
     *
     * @return array{portions: int, customers: int, basis: string}|null
     */
    public function suggestInputs(CarbonInterface $targetDate): ?array
    {
        $sameWeekdayDates = [];
        for ($week = 1; $week <= self::SUGGESTION_WEEKS; $week++) {
            $sameWeekdayDates[] = $targetDate->copy()->subWeeks($week)->toDateString();
        }

        $sales = DailySale::whereIn('date', $sameWeekdayDates)->get();
        $basis = sprintf('rata-rata hari %s pada %d minggu terakhir', $targetDate->copy()->locale('id')->dayName, self::SUGGESTION_WEEKS);

        if ($sales->isEmpty()) {
            $latest = DailySale::max('date');
            if ($latest === null) {
                return null;
            }

            $sales = DailySale::where('date', '>', Carbon::parse($latest)->subDays(30)->toDateString())->get();
            $basis = 'rata-rata 30 hari data terakhir';
        }

        return [
            'portions' => (int) round($sales->avg('total_portions')),
            'customers' => (int) round($sales->avg('total_customers')),
            'basis' => $basis.' ('.$sales->count().' hari)',
        ];
    }
}
