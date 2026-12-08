<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\StockPrediction;
use App\Services\PredictionService;
use App\Services\Regression\RegressionException;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Simulasi/prediksi kebutuhan stok periode berikutnya dan riwayat hasil prediksi.
 */
class PredictionController extends Controller
{
    public function __construct(
        private readonly PredictionService $predictions,
    ) {}

    public function index(Request $request): View
    {
        $materials = Material::with('activeRegressionModel')->orderBy('code')->orderBy('name')->get();

        $targetDate = $this->parseDate($request->query('target_date')) ?? Carbon::tomorrow();
        $suggestion = $this->predictions->suggestInputs($targetDate);
        $selectedMaterial = $request->query('material_id', 'all');

        // Hasil dari submit terakhir, ditampilkan paling atas.
        $latestIds = session('prediction_ids', []);
        $latest = $latestIds === []
            ? collect()
            : StockPrediction::with('material', 'regressionModel')->whereKey($latestIds)->get()
                ->sortBy(fn ($p) => array_search($p->id, $latestIds))->values();

        $filterMaterial = $request->query('filter_material');
        $history = StockPrediction::with('material', 'regressionModel', 'user')
            ->when($filterMaterial, fn ($q) => $q->where('material_id', $filterMaterial))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('predictions.index', compact(
            'materials', 'targetDate', 'suggestion', 'selectedMaterial', 'latest', 'history', 'filterMaterial',
        ));
    }

    /**
     * Saran nilai X (porsi & pelanggan) untuk tanggal tertentu, dipanggil saat tanggal diganti.
     */
    public function suggest(Request $request): JsonResponse
    {
        $date = $this->parseDate($request->query('date'));

        return response()->json($date ? $this->predictions->suggestInputs($date) : null);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'material_id' => ['required', function ($attribute, $value, $fail) {
                if ($value !== 'all' && ! Material::whereKey($value)->exists()) {
                    $fail('Bahan baku tidak ditemukan.');
                }
            }],
            'target_date' => ['required', 'date'],
            'total_portions' => ['required', 'integer', 'min:0', 'max:100000'],
            'total_customers' => ['required', 'integer', 'min:0', 'max:100000'],
        ], [], [
            'target_date' => 'tanggal target',
            'total_portions' => 'rencana jumlah porsi',
            'total_customers' => 'rencana jumlah pelanggan',
        ]);

        $targetDate = Carbon::parse($validated['target_date']);
        $portions = (int) $validated['total_portions'];
        $customers = (int) $validated['total_customers'];
        $userId = $request->user()->id;

        if ($validated['material_id'] === 'all') {
            ['predictions' => $results, 'skipped' => $skipped] = $this->predictions->predictAll($targetDate, $portions, $customers, $userId);

            if ($results === []) {
                return back()->withInput()->with('error', 'Belum ada bahan yang memiliki model regresi aktif. Lakukan training di menu Model Regresi.');
            }

            $redirect = redirect()->route('predictions.index')
                ->with('prediction_ids', collect($results)->pluck('id')->all())
                ->with('success', count($results).' bahan berhasil diprediksi untuk '.$targetDate->format('Y-m-d').'.');

            if ($skipped !== []) {
                $redirect->with('warning', 'Dilewati karena belum ada model aktif: '.implode(', ', $skipped).'.');
            }

            return $redirect;
        }

        $material = Material::findOrFail($validated['material_id']);

        try {
            $prediction = $this->predictions->predict($material, $targetDate, $portions, $customers, $userId);
        } catch (RegressionException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('predictions.index', ['material_id' => $material->id])
            ->with('prediction_ids', [$prediction->id])
            ->with('success', "Prediksi {$material->name} untuk {$targetDate->format('Y-m-d')} berhasil dibuat.");
    }

    public function destroy(StockPrediction $stockPrediction): RedirectResponse
    {
        $stockPrediction->delete();

        return back()->with('success', 'Riwayat prediksi dihapus.');
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
