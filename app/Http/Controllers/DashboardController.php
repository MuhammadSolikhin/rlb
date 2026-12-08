<?php

namespace App\Http\Controllers;

use App\Models\DailySale;
use App\Models\InventoryLog;
use App\Models\Material;
use App\Services\RegressionTrainingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Jumlah hari terakhir yang ditampilkan pada grafik aktual vs prediksi. */
    private const CHART_DAYS = 14;

    public function index(Request $request, RegressionTrainingService $training): View
    {
        $today = Carbon::today()->format('Y-m-d');

        // 1. SUMMARY CARDS
        $todaySaleRecord = DailySale::whereDate('date', $today)->first();
        // total_sales kini opsional (nullable), jadi jatuh ke 0 bila kosong.
        $todaySales = (float) ($todaySaleRecord?->total_sales ?? 0);
        $todayCustomers = $todaySaleRecord ? $todaySaleRecord->total_customers : 0;
        $todayTransactions = InventoryLog::whereDate('date', $today)->count();

        // Stok saat ini = total masuk - total keluar; peringatan bila di bawah stok minimum bahan.
        $materials = Material::with('activeRegressionModel')->withStockTotals()
            ->orderBy('code')->orderBy('name')->get();
        $lowStockAlerts = $materials->filter(fn (Material $m) => $m->isBelowMinimumStock())->values();
        $criticalStockCount = $lowStockAlerts->count();

        // 2. RECENT INVENTORY ACTIVITY
        $recentActivities = InventoryLog::with('material')->latest()->take(5)->get();

        // 3. GRAFIK: pemakaian aktual vs Ŷ dari model aktif, untuk satu bahan
        $chartMaterials = $materials->filter(fn (Material $m) => $m->activeRegressionModel !== null)->values();
        $chartMaterial = $chartMaterials->firstWhere('id', (int) $request->query('chart_material'))
            ?? $chartMaterials->first();
        $chartData = $chartMaterial ? $this->chartData($chartMaterial, $training) : null;

        return view('dashboard', compact(
            'todaySales',
            'todayCustomers',
            'criticalStockCount',
            'todayTransactions',
            'lowStockAlerts',
            'recentActivities',
            'chartMaterials',
            'chartMaterial',
            'chartData',
        ));
    }

    /**
     * @return array{labels: list<string>, actual: list<float>, predicted: list<float>, unit: string}
     */
    private function chartData(Material $material, RegressionTrainingService $training): array
    {
        $model = $material->activeRegressionModel;
        $rows = array_slice($training->historicalData($material->id), -self::CHART_DAYS);

        $chart = ['labels' => [], 'actual' => [], 'predicted' => [], 'unit' => $material->unit];
        foreach ($rows as $row) {
            $chart['labels'][] = Carbon::parse($row['date'])->format('d M');
            $chart['actual'][] = round($row['inventory_usage'], 2);
            $chart['predicted'][] = round(max(0, $model->predict([$row['total_portions'], $row['total_customers']])), 2);
        }

        return $chart;
    }
}
