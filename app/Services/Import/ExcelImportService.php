<?php

namespace App\Services\Import;

use App\Models\DailySale;
use App\Models\ImportBatch;
use App\Models\InventoryLog;
use App\Models\Material;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Impor dataset historis dari Excel/CSV dalam dua tahap:
 *
 *  1. parse()  : baca file, cocokkan judul kolom, validasi setiap baris -> ImportPreview
 *  2. commit() : simpan baris yang valid ke daily_sales (X1, X2) dan inventory_logs (Y)
 *
 * Di antara kedua tahap, hasil preview disimpan sementara (storePreview/loadPreview)
 * agar pengguna dapat memeriksa data sebelum menyimpan.
 */
class ExcelImportService
{
    public const MAX_ROWS = 5000;

    private const PREVIEW_DIRECTORY = 'imports/previews';

    private const PREVIEW_TTL_HOURS = 24;

    private const DATE_FORMATS = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'Y/m/d', 'd.m.Y', 'j/n/Y', 'j-n-Y', 'd/m/y'];

    /** Saat true, angka teks memakai format Indonesia: 1.234,5 */
    private bool $decimalComma = false;

    // ---------------------------------------------------------------------
    // Tahap 1: baca & validasi
    // ---------------------------------------------------------------------

    public function parse(string $path, string $originalName): ImportPreview
    {
        try {
            $rows = $this->readRows($path, $originalName);
        } catch (Throwable $e) {
            report($e);

            return ImportPreview::failed($originalName, 'File tidak dapat dibaca. Pastikan file berformat .xlsx, .xls, atau .csv yang valid dan tidak sedang dikunci kata sandi.');
        }

        $headerIndex = null;
        foreach ($rows as $index => $row) {
            if (! $this->isBlankRow($row)) {
                $headerIndex = $index;
                break;
            }
        }

        if ($headerIndex === null) {
            return ImportPreview::failed($originalName, 'File kosong: tidak ada judul kolom maupun data.');
        }

        [$columns, $materialColumns, $warnings, $fatalErrors] = $this->mapHeader($rows[$headerIndex]);

        $materials = array_values(array_map(fn (Material $m): array => [
            'id' => $m->id,
            'name' => $m->name,
            'unit' => $m->unit,
            'header' => DatasetColumns::materialHeader($m),
        ], $materialColumns));

        if ($fatalErrors !== []) {
            return new ImportPreview($originalName, $materials, [], $fatalErrors, $warnings);
        }

        $dataRows = [];
        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $row) {
            if (! $this->isBlankRow($row)) {
                $dataRows[$index + 1] = $row; // kunci = nomor baris di Excel
            }
        }

        if ($dataRows === []) {
            return new ImportPreview($originalName, $materials, [], ['Tidak ada baris data di bawah judul kolom.'], $warnings);
        }

        if (count($dataRows) > self::MAX_ROWS) {
            return new ImportPreview($originalName, $materials, [], [sprintf(
                'Jumlah baris (%d) melebihi batas %d baris per file. Pecah file menjadi beberapa bagian.',
                count($dataRows), self::MAX_ROWS,
            )], $warnings);
        }

        $parsed = [];
        $seenDates = [];
        foreach ($dataRows as $rowNumber => $row) {
            $parsedRow = $this->parseRow($rowNumber, $row, $columns, $materialColumns);

            if ($parsedRow['date'] !== null) {
                if (isset($seenDates[$parsedRow['date']])) {
                    $parsedRow['errors'][] = sprintf('Tanggal %s sudah dipakai di baris %d.', $parsedRow['date'], $seenDates[$parsedRow['date']]);
                } else {
                    $seenDates[$parsedRow['date']] = $rowNumber;
                }
            }

            $parsed[] = $parsedRow;
        }

        $existingDates = DailySale::whereIn('date', array_keys($seenDates))->pluck('date')->flip();
        foreach ($parsed as &$row) {
            $row['exists'] = $row['date'] !== null && isset($existingDates[$row['date']]);
        }
        unset($row);

        return new ImportPreview($originalName, $materials, $parsed, [], $warnings);
    }

    // ---------------------------------------------------------------------
    // Tahap 2: simpan
    // ---------------------------------------------------------------------

    /**
     * Simpan baris valid ke database dalam satu transaksi.
     *
     * @param  string  $mode  ImportBatch::MODE_SKIP atau ImportBatch::MODE_OVERWRITE
     */
    public function commit(ImportPreview $preview, string $mode, ?int $userId): ImportBatch
    {
        if (! $preview->canImport()) {
            throw new \RuntimeException('Tidak ada baris valid yang dapat diimpor.');
        }

        return DB::transaction(function () use ($preview, $mode, $userId): ImportBatch {
            $validRows = $preview->validRows();

            $batch = ImportBatch::create([
                'user_id' => $userId,
                'original_filename' => $preview->filename,
                'total_rows' => count($preview->rows),
                'failed_rows' => count($preview->invalidRows()),
                'errors' => $this->summarizeErrors($preview),
                'status' => ImportBatch::STATUS_PENDING,
                'mode' => $mode,
            ]);

            $existingSales = DailySale::whereIn('date', array_column($validRows, 'date'))->get()->keyBy('date');
            $notes = Str::limit('Impor Excel: '.$preview->filename, 250);
            $now = now();
            $logs = [];
            $imported = $skipped = 0;

            foreach ($validRows as $row) {
                $sale = $existingSales[$row['date']] ?? null;

                if ($sale !== null && $mode !== ImportBatch::MODE_OVERWRITE) {
                    $skipped++;

                    continue;
                }

                $attributes = [
                    'total_portions' => $row['total_portions'],
                    'total_customers' => $row['total_customers'],
                    'total_sales' => $row['total_sales'],
                    'import_batch_id' => $batch->id,
                ];

                if ($sale !== null) {
                    $sale->update($attributes);
                    // Ganti pemakaian lama untuk bahan yang ada di file pada tanggal tersebut.
                    InventoryLog::where('date', $row['date'])
                        ->where('type', 'out')
                        ->whereIn('material_id', array_keys($row['usages']))
                        ->delete();
                } else {
                    DailySale::create(['date' => $row['date']] + $attributes);
                }

                foreach ($row['usages'] as $materialId => $quantity) {
                    $logs[] = [
                        'material_id' => (int) $materialId,
                        'type' => 'out',
                        'quantity' => $quantity,
                        'date' => $row['date'],
                        'notes' => $notes,
                        'import_batch_id' => $batch->id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $imported++;
            }

            foreach (array_chunk($logs, 500) as $chunk) {
                InventoryLog::insert($chunk);
            }

            $batch->update([
                'imported_rows' => $imported,
                'skipped_rows' => $skipped,
                'status' => ImportBatch::STATUS_COMPLETED,
            ]);

            return $batch;
        });
    }

    /**
     * Batalkan impor: hapus data penjualan & pemakaian yang berasal dari batch ini.
     * Catatan: data lama yang tertimpa (mode overwrite) tidak dapat dikembalikan.
     */
    public function rollback(ImportBatch $batch): void
    {
        DB::transaction(function () use ($batch): void {
            InventoryLog::where('import_batch_id', $batch->id)->delete();
            DailySale::where('import_batch_id', $batch->id)->delete();

            $batch->update(['status' => ImportBatch::STATUS_ROLLED_BACK]);
        });
    }

    // ---------------------------------------------------------------------
    // Penyimpanan sementara hasil preview
    // ---------------------------------------------------------------------

    public function storePreview(ImportPreview $preview, int $userId): string
    {
        $this->purgeExpiredPreviews();

        $token = (string) Str::uuid();
        Storage::disk('local')->put($this->previewPath($token), json_encode([
            'user_id' => $userId,
            'preview' => $preview->toArray(),
        ], JSON_THROW_ON_ERROR));

        return $token;
    }

    public function loadPreview(string $token, int $userId): ?ImportPreview
    {
        $path = $this->previewPath($token);
        if (! Str::isUuid($token) || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        $data = json_decode(Storage::disk('local')->get($path), true);
        if (! is_array($data) || ($data['user_id'] ?? null) !== $userId) {
            return null;
        }

        return ImportPreview::fromArray($data['preview']);
    }

    public function forgetPreview(string $token): void
    {
        if (Str::isUuid($token)) {
            Storage::disk('local')->delete($this->previewPath($token));
        }
    }

    private function previewPath(string $token): string
    {
        return self::PREVIEW_DIRECTORY.'/'.$token.'.json';
    }

    private function purgeExpiredPreviews(): void
    {
        $disk = Storage::disk('local');
        $limit = now()->subHours(self::PREVIEW_TTL_HOURS)->getTimestamp();

        foreach ($disk->files(self::PREVIEW_DIRECTORY) as $file) {
            if ($disk->lastModified($file) < $limit) {
                $disk->delete($file);
            }
        }
    }

    // ---------------------------------------------------------------------
    // Pembacaan file
    // ---------------------------------------------------------------------

    /**
     * @return array<int, array<int, mixed>>
     */
    private function readRows(string $path, string $originalName): array
    {
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $this->decimalComma = false;

        $reader = match ($extension) {
            'xlsx' => new Xlsx,
            'xls' => new Xls,
            'csv', 'txt' => $this->makeCsvReader($path),
            default => throw new \InvalidArgumentException("Ekstensi .{$extension} tidak didukung."),
        };

        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $spreadsheet = $reader->load($path);

        $sheet = $spreadsheet->getSheetByName(DatasetColumns::SHEET_DATA) ?? $spreadsheet->getSheet(0);

        // formatData = false: tanggal tetap berupa nomor seri Excel, angka tetap angka.
        return $sheet->toArray(null, true, false, false);
    }

    private function makeCsvReader(string $path): Csv
    {
        $reader = new Csv;
        $reader->setInputEncoding(Csv::GUESS_ENCODING);
        // Simpan semua sel CSV sebagai teks. Tanpa ini "1.200" (seribu dua ratus, format Indonesia)
        // langsung diubah oleh PhpSpreadsheet menjadi 1.2 sebelum sempat diproses parseNumber().
        $reader->setValueBinder(new StringValueBinder);

        $handle = fopen($path, 'r');
        $firstLine = $handle ? (string) fgets($handle) : '';
        if ($handle) {
            fclose($handle);
        }

        // Excel berbahasa Indonesia menyimpan CSV dengan pemisah ";" dan desimal ",".
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
        $reader->setDelimiter($delimiter);
        $this->decimalComma = $delimiter === ';';

        return $reader;
    }

    // ---------------------------------------------------------------------
    // Judul kolom
    // ---------------------------------------------------------------------

    /**
     * @param  array<int, mixed>  $header
     * @return array{0: array<string, int>, 1: array<int, Material>, 2: list<string>, 3: list<string>}
     */
    private function mapHeader(array $header): array
    {
        $materials = Material::all();
        $byName = $materials->keyBy(fn (Material $m) => DatasetColumns::normalize($m->name));
        $byCode = $materials->filter(fn (Material $m) => filled($m->code))
            ->keyBy(fn (Material $m) => DatasetColumns::normalize($m->code));

        $columns = [];
        $materialColumns = [];
        $usedMaterialIds = [];
        $warnings = [];
        $fatalErrors = [];

        foreach ($header as $index => $title) {
            if ($this->isBlank($title)) {
                continue;
            }

            $title = trim((string) $title);
            $standard = DatasetColumns::matchStandard($title);

            if ($standard !== null) {
                if (isset($columns[$standard])) {
                    $warnings[] = "Kolom \"{$title}\" muncul lebih dari sekali; hanya kolom pertama yang dipakai.";
                } else {
                    $columns[$standard] = $index;
                }

                continue;
            }

            $key = DatasetColumns::normalize($title);
            $material = $byName[$key] ?? $byCode[$key] ?? null;

            if ($material === null) {
                $warnings[] = "Kolom \"{$title}\" tidak dikenali (tidak cocok dengan bahan di sistem) dan diabaikan.";

                continue;
            }

            if (isset($usedMaterialIds[$material->id])) {
                $warnings[] = "Kolom bahan \"{$material->name}\" muncul lebih dari sekali; hanya kolom pertama yang dipakai.";

                continue;
            }

            $materialColumns[$index] = $material;
            $usedMaterialIds[$material->id] = true;
        }

        foreach (DatasetColumns::REQUIRED as $required) {
            if (! isset($columns[$required])) {
                $fatalErrors[] = 'Kolom wajib "'.DatasetColumns::HEADERS[$required].'" tidak ditemukan. Gunakan template dari sistem.';
            }
        }

        if ($materialColumns === []) {
            $fatalErrors[] = 'Tidak ada kolom bahan yang cocok dengan daftar bahan di sistem. Judul kolom bahan harus sama dengan nama bahan, contoh: "Baso Gepeng (butir)".';
        }

        return [$columns, $materialColumns, $warnings, $fatalErrors];
    }

    // ---------------------------------------------------------------------
    // Validasi baris
    // ---------------------------------------------------------------------

    /**
     * @param  array<int, mixed>  $row
     * @param  array<string, int>  $columns
     * @param  array<int, Material>  $materialColumns
     * @return array<string, mixed>
     */
    private function parseRow(int $rowNumber, array $row, array $columns, array $materialColumns): array
    {
        $errors = [];
        $warnings = [];

        // Tanggal
        $rawDate = $row[$columns[DatasetColumns::DATE]] ?? null;
        $date = null;
        if ($this->isBlank($rawDate)) {
            $errors[] = 'Tanggal kosong.';
        } else {
            $date = $this->parseDate($rawDate);
            if ($date === null) {
                $errors[] = sprintf('Tanggal "%s" tidak valid (gunakan YYYY-MM-DD atau DD/MM/YYYY).', $this->display($rawDate));
            }
        }

        // X1 dan X2
        $portions = $this->parseWholeNumber($row[$columns[DatasetColumns::PORTIONS]] ?? null, 'Jumlah porsi', $errors);
        $customers = $this->parseWholeNumber($row[$columns[DatasetColumns::CUSTOMERS]] ?? null, 'Jumlah pelanggan', $errors);

        // Total penjualan (opsional)
        $sales = null;
        if (isset($columns[DatasetColumns::SALES])) {
            $rawSales = $row[$columns[DatasetColumns::SALES]] ?? null;
            if (! $this->isBlank($rawSales)) {
                $sales = $this->parseNumber($rawSales);
                if ($sales === null || $sales < 0) {
                    $errors[] = sprintf('Total penjualan "%s" harus berupa angka >= 0.', $this->display($rawSales));
                    $sales = null;
                }
            }
        }

        // Y: pemakaian per bahan
        $usages = [];
        $emptyMaterials = [];
        foreach ($materialColumns as $index => $material) {
            $raw = $row[$index] ?? null;

            if ($this->isBlank($raw)) {
                $emptyMaterials[] = $material->name;

                continue;
            }

            $quantity = $this->parseNumber($raw);
            if ($quantity === null) {
                $errors[] = sprintf('Pemakaian %s "%s" bukan angka.', $material->name, $this->display($raw));
            } elseif ($quantity < 0) {
                $errors[] = sprintf('Pemakaian %s tidak boleh negatif.', $material->name);
            } else {
                $usages[$material->id] = round($quantity, 2);
            }
        }

        if ($usages === [] && $emptyMaterials !== [] && count($emptyMaterials) === count($materialColumns)) {
            $errors[] = 'Semua kolom pemakaian bahan kosong.';
        } elseif ($emptyMaterials !== []) {
            $warnings[] = 'Pemakaian kosong (dilewati): '.implode(', ', $emptyMaterials).'.';
        }

        return [
            'row' => $rowNumber,
            'date' => $date,
            'total_portions' => $portions,
            'total_customers' => $customers,
            'total_sales' => $sales,
            'usages' => $usages,
            'errors' => $errors,
            'warnings' => $warnings,
            'exists' => false,
        ];
    }

    /**
     * @param  list<string>  $errors
     */
    private function parseWholeNumber(mixed $value, string $label, array &$errors): ?int
    {
        if ($this->isBlank($value)) {
            $errors[] = "{$label} kosong.";

            return null;
        }

        $number = $this->parseNumber($value);

        if ($number === null) {
            $errors[] = sprintf('%s "%s" bukan angka.', $label, $this->display($value));

            return null;
        }
        if ($number < 0) {
            $errors[] = "{$label} tidak boleh negatif.";

            return null;
        }
        if (abs($number - round($number)) > 1e-9) {
            $errors[] = sprintf('%s harus bilangan bulat (tertulis %s).', $label, $this->display($value));

            return null;
        }

        return (int) round($number);
    }

    /**
     * Ubah sel menjadi tanggal "Y-m-d". Menerima nomor seri tanggal Excel maupun teks.
     */
    private function parseDate(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            // Nomor seri Excel: 1 = 1900-01-01, 2958465 = 9999-12-31
            if ($value < 1 || $value > 2958465) {
                return null;
            }

            return ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');
        }

        $text = trim((string) $value);
        if (is_numeric($text)) {
            return $this->parseDate((float) $text);
        }

        // Buang komponen jam bila ada, contoh "2026-11-01 00:00:00"
        $text = preg_replace('/\s+\d{1,2}:\d{2}(:\d{2})?$/', '', $text);

        foreach (self::DATE_FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, $text);
            $problems = DateTimeImmutable::getLastErrors();

            if ($date !== false && ($problems === false || ($problems['warning_count'] === 0 && $problems['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /**
     * Ubah sel menjadi angka. Mendukung format 1234.5, 1,234.5, 1.234,5, dan "Rp 1.000".
     */
    private function parseNumber(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value) ? (float) $value : null;
        }

        $text = preg_replace('/\s+|^rp\.?/i', '', trim((string) $value));
        if ($text === '' || $text === null) {
            return null;
        }

        $hasComma = str_contains($text, ',');
        $hasDot = str_contains($text, '.');

        if ($hasComma && $hasDot) {
            // Pemisah yang muncul terakhir adalah pemisah desimal.
            $text = strrpos($text, ',') > strrpos($text, '.')
                ? str_replace(['.', ','], ['', '.'], $text)
                : str_replace(',', '', $text);
        } elseif ($hasComma) {
            $isThousands = ! $this->decimalComma && preg_match('/^-?\d{1,3}(,\d{3})+$/', $text);
            $text = $isThousands ? str_replace(',', '', $text) : str_replace(',', '.', $text);
        } elseif ($hasDot && $this->decimalComma && preg_match('/^-?\d{1,3}(\.\d{3})+$/', $text)) {
            $text = str_replace('.', '', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    private function isBlank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim($value) === '');
    }

    /**
     * @param  array<int, mixed>  $row
     */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $cell) {
            if (! $this->isBlank($cell)) {
                return false;
            }
        }

        return true;
    }

    private function display(mixed $value): string
    {
        return Str::limit(trim((string) $value), 40);
    }

    /**
     * Ringkasan baris gagal untuk disimpan di riwayat impor (maksimal 100 baris).
     *
     * @return list<string>
     */
    private function summarizeErrors(ImportPreview $preview): array
    {
        $summary = [];
        foreach (array_slice($preview->invalidRows(), 0, 100) as $row) {
            $summary[] = 'Baris '.$row['row'].': '.implode(' ', $row['errors']);
        }

        return $summary;
    }
}
