<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportDatasetRequest;
use App\Models\ImportBatch;
use App\Models\Material;
use App\Services\Import\DatasetColumns;
use App\Services\Import\ExcelImportService;
use App\Services\Import\ExcelTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Impor dataset historis (Excel/CSV):
 * template -> upload -> preview & validasi -> simpan -> (opsional) batalkan.
 */
class DatasetImportController extends Controller
{
    public function __construct(
        private readonly ExcelImportService $importer,
    ) {}

    public function index(): View
    {
        $batches = ImportBatch::with('user')->latest()->paginate(10);
        $materials = Material::orderBy('code')->orderBy('name')->get();
        $standardHeaders = DatasetColumns::HEADERS;

        return view('imports.index', compact('batches', 'materials', 'standardHeaders'));
    }

    public function template(ExcelTemplateService $templates): StreamedResponse
    {
        $spreadsheet = $templates->build();

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $templates->filename(), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function upload(ImportDatasetRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $preview = $this->importer->parse($file->getRealPath(), $file->getClientOriginalName());
        $token = $this->importer->storePreview($preview, $request->user()->id);

        return redirect()->route('imports.preview', $token);
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        $preview = $this->importer->loadPreview($token, $request->user()->id);

        if ($preview === null) {
            return redirect()->route('imports.index')
                ->with('error', 'Data preview tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang file.');
        }

        return view('imports.preview', compact('preview', 'token'));
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in([ImportBatch::MODE_SKIP, ImportBatch::MODE_OVERWRITE])],
        ]);

        $preview = $this->importer->loadPreview($token, $request->user()->id);

        if ($preview === null) {
            return redirect()->route('imports.index')
                ->with('error', 'Data preview tidak ditemukan atau sudah kedaluwarsa. Silakan unggah ulang file.');
        }

        if (! $preview->canImport()) {
            return redirect()->route('imports.preview', $token)
                ->with('error', 'Tidak ada baris valid yang dapat disimpan.');
        }

        $batch = $this->importer->commit($preview, $validated['mode'], $request->user()->id);
        $this->importer->forgetPreview($token);

        $message = "Impor selesai: {$batch->imported_rows} hari data disimpan";
        if ($batch->skipped_rows > 0) {
            $message .= ", {$batch->skipped_rows} hari dilewati karena tanggalnya sudah ada";
        }
        if ($batch->failed_rows > 0) {
            $message .= ", {$batch->failed_rows} baris tidak valid diabaikan";
        }

        return redirect()->route('imports.index')->with('success', $message.'.');
    }

    public function cancel(Request $request, string $token): RedirectResponse
    {
        if ($this->importer->loadPreview($token, $request->user()->id) !== null) {
            $this->importer->forgetPreview($token);
        }

        return redirect()->route('imports.index')->with('success', 'Impor dibatalkan, tidak ada data yang disimpan.');
    }

    public function destroy(ImportBatch $importBatch): RedirectResponse
    {
        if (! $importBatch->canBeRolledBack()) {
            return redirect()->route('imports.index')->with('error', 'Impor ini sudah dibatalkan sebelumnya.');
        }

        $this->importer->rollback($importBatch);

        return redirect()->route('imports.index')
            ->with('success', "Impor \"{$importBatch->original_filename}\" dibatalkan. Data dari file tersebut telah dihapus.");
    }
}
