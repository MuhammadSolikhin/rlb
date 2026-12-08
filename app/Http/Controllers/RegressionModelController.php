<?php

namespace App\Http\Controllers;

use App\Models\Material;
use App\Models\RegressionModel;
use App\Services\Regression\RegressionException;
use App\Services\Regression\RegressionExportService;
use App\Services\RegressionTrainingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Proses training: pembentukan persamaan regresi per bahan beserta evaluasi akurasinya.
 */
class RegressionModelController extends Controller
{
    public function __construct(
        private readonly RegressionTrainingService $training,
    ) {}

    public function index(): View
    {
        $materials = Material::with('activeRegressionModel')->orderBy('code')->orderBy('name')->get();
        $sampleCounts = $this->training->sampleCounts();
        $models = RegressionModel::with('material', 'user')->latest()->paginate(15);

        return view('regression.index', compact('materials', 'sampleCounts', 'models'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'material_id' => ['required', function ($attribute, $value, $fail) {
                if ($value !== 'all' && ! Material::whereKey($value)->exists()) {
                    $fail('Bahan baku tidak ditemukan.');
                }
            }],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ], [
            'end_date.after_or_equal' => 'Tanggal akhir harus sama dengan atau setelah tanggal awal.',
        ]);

        $userId = $request->user()->id;
        $start = $validated['start_date'] ?? null;
        $end = $validated['end_date'] ?? null;

        if ($validated['material_id'] === 'all') {
            ['trained' => $trained, 'failed' => $failed] = $this->training->trainAll($userId, $start, $end);

            $redirect = redirect()->route('regression.index')
                ->with('success', count($trained).' model regresi berhasil dibentuk.');

            if ($failed !== []) {
                $redirect->with('training_errors', $failed);
            }

            return $redirect;
        }

        $material = Material::findOrFail($validated['material_id']);

        try {
            $model = $this->training->train($material, $userId, $start, $end);
        } catch (RegressionException $e) {
            return back()->withInput()->with('error', "Training {$material->name} gagal: {$e->getMessage()}");
        }

        return redirect()->route('regression.show', $model)
            ->with('success', "Model regresi {$material->name} berhasil dibentuk.");
    }

    public function show(RegressionModel $regressionModel): View
    {
        $model = $regressionModel->load('material', 'user', 'details');
        $details = $model->details->sortBy('date')->values();

        // Matriks untuk penjelasan perhitungan manual; dihitung ulang dari data detail.
        $matrices = null;
        try {
            $matrices = $this->training->recompute($model);
        } catch (RegressionException) {
            // Data detail rusak/terhapus: bagian matriks tidak ditampilkan.
        }

        $chart = [
            'labels' => $details->map(fn ($d) => $d->date->format('d/m'))->all(),
            'actual' => $details->map(fn ($d) => round($d->actual, 4))->all(),
            'predicted' => $details->map(fn ($d) => round($d->predicted, 4))->all(),
        ];

        return view('regression.show', compact('model', 'details', 'matrices', 'chart'));
    }

    public function activate(RegressionModel $regressionModel): RedirectResponse
    {
        $this->training->activate($regressionModel);

        return back()->with('success', 'Model #'.$regressionModel->id.' kini menjadi model aktif untuk '.$regressionModel->material->name.'.');
    }

    public function export(RegressionModel $regressionModel, RegressionExportService $exporter): StreamedResponse
    {
        $spreadsheet = $exporter->build($regressionModel);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $exporter->filename($regressionModel), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function destroy(RegressionModel $regressionModel): RedirectResponse
    {
        $name = $regressionModel->material->name;
        $regressionModel->delete();

        return redirect()->route('regression.index')->with('success', "Model regresi {$name} dihapus.");
    }
}
