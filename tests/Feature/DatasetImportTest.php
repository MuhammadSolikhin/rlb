<?php

use App\Models\DailySale;
use App\Models\ImportBatch;
use App\Models\InventoryLog;
use App\Models\Material;
use App\Models\User;
use App\Services\Import\ExcelImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    Storage::fake('local');

    $this->user = User::factory()->create();
    $this->gepeng = Material::create(['code' => 'BHN-001', 'name' => 'Baso Gepeng', 'unit' => 'butir', 'min_stock' => 0]);
    $this->tetelan = Material::create(['code' => 'BHN-004', 'name' => 'Tetelan', 'unit' => 'kg', 'min_stock' => 0]);
});

/**
 * Buat file .xlsx sementara dari array baris.
 */
function makeXlsx(array $rows, string $name = 'data.xlsx'): UploadedFile
{
    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->setTitle('Data Historis')->fromArray($rows, null, 'A1', true);

    $path = tempnam(sys_get_temp_dir(), 'xlsx');
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile($path, $name, null, null, true);
}

function makeCsv(string $content, string $name = 'data.csv'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, 'text/csv', null, true);
}

function standardHeader(): array
{
    return ['Tanggal', 'Jumlah Porsi (X1)', 'Jumlah Pelanggan (X2)', 'Total Penjualan (Rp)', 'Baso Gepeng (butir)', 'Tetelan (kg)'];
}

/** Unggah file lalu kembalikan token preview dari URL redirect. */
function uploadAndGetToken($test, UploadedFile $file): string
{
    $response = $test->actingAs($test->user)->post(route('imports.upload'), ['file' => $file]);
    $response->assertRedirect();

    preg_match('~/imports/preview/([0-9a-f-]{36})~', $response->headers->get('Location'), $match);

    return $match[1];
}

it('menyediakan template excel dengan kolom standar dan kolom bahan', function () {
    $response = $this->actingAs($this->user)->get(route('imports.template'));

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('spreadsheetml');

    $path = tempnam(sys_get_temp_dir(), 'tpl');
    file_put_contents($path, $response->streamedContent());
    $spreadsheet = IOFactory::load($path);

    expect($spreadsheet->getSheetNames())->toBe(['Data Historis', 'Petunjuk', 'Daftar Bahan'])
        ->and($spreadsheet->getSheetByName('Data Historis')->rangeToArray('A1:F1')[0])->toBe(standardHeader());
});

it('mengimpor file xlsx valid melalui preview lalu menyimpan ke database', function () {
    $file = makeXlsx([
        standardHeader(),
        ['2026-11-01', 220, 160, 5500000, 488, 7.4],
        ['2026-11-02', 180, 130, null, 402, 6.1],
    ]);

    $token = uploadAndGetToken($this, $file);

    $this->get(route('imports.preview', $token))
        ->assertOk()
        ->assertSee('Simpan 2 Baris Valid')
        ->assertSee('2026-11-01');

    $this->post(route('imports.store', $token), ['mode' => 'skip'])
        ->assertRedirect(route('imports.index'))
        ->assertSessionHas('success');

    expect(DailySale::count())->toBe(2)
        ->and(DailySale::where('date', '2026-11-01')->first())
        ->total_portions->toBe(220)
        ->total_customers->toBe(160)
        ->and(InventoryLog::where('type', 'out')->count())->toBe(4)
        ->and((float) InventoryLog::where('material_id', $this->tetelan->id)->where('date', '2026-11-02')->value('quantity'))->toBe(6.1);

    $batch = ImportBatch::sole();
    expect($batch->status)->toBe('completed')
        ->and($batch->imported_rows)->toBe(2)
        ->and($batch->user_id)->toBe($this->user->id)
        ->and(DailySale::where('import_batch_id', $batch->id)->count())->toBe(2);

    // File preview sementara dihapus setelah disimpan
    expect(Storage::disk('local')->files('imports/previews'))->toBeEmpty();
});

it('membaca tanggal berupa nomor seri excel dan format DD/MM/YYYY', function () {
    $serial = ExcelDate::PHPToExcel(new DateTime('2026-11-05'));

    $preview = app(ExcelImportService::class)->parse(makeXlsx([
        standardHeader(),
        [$serial, 200, 150, null, 450, 6],
        ['06/11/2026', 210, 155, null, 470, 6.3],
        ['2026-11-07 00:00:00', 190, 140, null, 420, 5.8],
    ])->getRealPath(), 'data.xlsx');

    expect(array_column($preview->rows, 'date'))->toBe(['2026-11-05', '2026-11-06', '2026-11-07'])
        ->and($preview->invalidRows())->toBeEmpty();
});

it('menandai baris kosong dan tipe data tidak valid tanpa menggagalkan seluruh file', function () {
    $preview = app(ExcelImportService::class)->parse(makeXlsx([
        standardHeader(),
        ['2026-11-01', 220, 160, null, 488, 7.4],   // valid
        [null, 200, 150, null, 450, 6],             // tanggal kosong
        ['31/02/2026', 200, 150, null, 450, 6],     // tanggal tidak ada
        ['2026-11-03', 'dua ratus', 150, null, 450, 6], // porsi bukan angka
        ['2026-11-04', 200.5, 150, null, 450, 6],   // porsi pecahan
        ['2026-11-05', 200, 150, null, -3, 6],      // pemakaian negatif
        ['2026-11-01', 200, 150, null, 450, 6],     // tanggal duplikat
        ['2026-11-06', 200, 150, null, null, null], // semua bahan kosong
        [null, null, null, null, null, null],       // baris kosong total -> dilewati
        ['2026-11-07', 200, 150, null, 450, null],  // valid, Tetelan kosong -> peringatan
    ])->getRealPath(), 'data.xlsx');

    $errors = collect($preview->rows)->mapWithKeys(fn ($row) => [$row['row'] => implode(' ', $row['errors'])]);

    expect($preview->rows)->toHaveCount(9)
        ->and($preview->validRows())->toHaveCount(2)
        ->and($errors[3])->toContain('Tanggal kosong')
        ->and($errors[4])->toContain('tidak valid')
        ->and($errors[5])->toContain('bukan angka')
        ->and($errors[6])->toContain('bilangan bulat')
        ->and($errors[7])->toContain('tidak boleh negatif')
        ->and($errors[8])->toContain('sudah dipakai di baris 2')
        ->and($errors[9])->toContain('Semua kolom pemakaian bahan kosong')
        ->and($preview->rows[8]['warnings'][0])->toContain('Tetelan')
        ->and($preview->rows[8]['usages'])->toBe([$this->gepeng->id => 450.0]);
});

it('hanya menyimpan baris valid dan mencatat baris gagal di riwayat', function () {
    $token = uploadAndGetToken($this, makeXlsx([
        standardHeader(),
        ['2026-11-01', 220, 160, null, 488, 7.4],
        ['2026-11-02', 'abc', 160, null, 488, 7.4],
    ]));

    $this->post(route('imports.store', $token), ['mode' => 'skip']);

    $batch = ImportBatch::sole();
    expect(DailySale::count())->toBe(1)
        ->and($batch->failed_rows)->toBe(1)
        ->and($batch->errors[0])->toStartWith('Baris 3:');
});

it('menolak file tanpa kolom wajib', function () {
    $preview = app(ExcelImportService::class)->parse(makeXlsx([
        ['Tanggal', 'Baso Gepeng (butir)'],
        ['2026-11-01', 488],
    ])->getRealPath(), 'data.xlsx');

    expect($preview->canImport())->toBeFalse()
        ->and(implode(' ', $preview->fatalErrors))
        ->toContain('Jumlah Porsi (X1)')
        ->toContain('Jumlah Pelanggan (X2)');
});

it('menolak file tanpa kolom bahan yang dikenali dan memberi peringatan kolom asing', function () {
    $preview = app(ExcelImportService::class)->parse(makeXlsx([
        ['Tanggal', 'Jumlah Porsi', 'Jumlah Pelanggan', 'Mie Ayam (kg)'],
        ['2026-11-01', 220, 160, 5],
    ])->getRealPath(), 'data.xlsx');

    expect($preview->canImport())->toBeFalse()
        ->and($preview->warnings[0])->toContain('Mie Ayam')
        ->and($preview->fatalErrors[0])->toContain('Tidak ada kolom bahan');
});

it('mencocokkan kolom bahan berdasarkan kode bahan', function () {
    $preview = app(ExcelImportService::class)->parse(makeXlsx([
        ['tanggal', 'porsi', 'pelanggan', 'BHN-001'],
        ['2026-11-01', 220, 160, 488],
    ])->getRealPath(), 'data.xlsx');

    expect($preview->canImport())->toBeTrue()
        ->and($preview->rows[0]['usages'])->toBe([$this->gepeng->id => 488.0]);
});

it('mengimpor CSV dengan pemisah titik koma dan desimal koma (format Excel Indonesia)', function () {
    $csv = "\u{FEFF}Tanggal;Jumlah Porsi (X1);Jumlah Pelanggan (X2);Total Penjualan (Rp);Baso Gepeng (butir);Tetelan (kg)\n"
        ."01/11/2026;220;160;5.500.000;488;7,4\n"
        ."02/11/2026;1.200;900;;2.400;36,25\n";

    $preview = app(ExcelImportService::class)->parse(makeCsv($csv)->getRealPath(), 'data.csv');

    expect($preview->invalidRows())->toBeEmpty()
        ->and($preview->rows[0]['total_sales'])->toBe(5500000.0)
        ->and($preview->rows[0]['usages'][$this->tetelan->id])->toBe(7.4)
        ->and($preview->rows[1]['total_portions'])->toBe(1200)
        ->and($preview->rows[1]['usages'][$this->gepeng->id])->toBe(2400.0)
        ->and($preview->rows[1]['usages'][$this->tetelan->id])->toBe(36.25);
});

it('mengimpor CSV dengan pemisah koma', function () {
    $csv = "Tanggal,Jumlah Porsi (X1),Jumlah Pelanggan (X2),Baso Gepeng (butir),Tetelan (kg)\n"
        ."2026-11-01,220,160,488,7.4\n";

    $preview = app(ExcelImportService::class)->parse(makeCsv($csv)->getRealPath(), 'data.csv');

    expect($preview->validRows())->toHaveCount(1)
        ->and($preview->rows[0]['usages'][$this->tetelan->id])->toBe(7.4);
});

it('melewati tanggal yang sudah ada pada mode skip', function () {
    DailySale::create(['date' => '2026-11-01', 'total_portions' => 100, 'total_customers' => 80]);

    $token = uploadAndGetToken($this, makeXlsx([
        standardHeader(),
        ['2026-11-01', 220, 160, null, 488, 7.4],
        ['2026-11-02', 180, 130, null, 402, 6.1],
    ]));

    $this->get(route('imports.preview', $token))->assertSee('1 tanggal di file sudah ada');
    $this->post(route('imports.store', $token), ['mode' => 'skip']);

    expect(DailySale::where('date', '2026-11-01')->value('total_portions'))->toBe(100)
        ->and(ImportBatch::sole())->imported_rows->toBe(1)->skipped_rows->toBe(1);
});

it('menimpa tanggal yang sudah ada pada mode overwrite', function () {
    DailySale::create(['date' => '2026-11-01', 'total_portions' => 100, 'total_customers' => 80]);
    InventoryLog::create(['material_id' => $this->gepeng->id, 'type' => 'out', 'quantity' => 999, 'date' => '2026-11-01']);
    InventoryLog::create(['material_id' => $this->gepeng->id, 'type' => 'in', 'quantity' => 5000, 'date' => '2026-11-01']);

    $token = uploadAndGetToken($this, makeXlsx([
        standardHeader(),
        ['2026-11-01', 220, 160, null, 488, 7.4],
    ]));

    $this->post(route('imports.store', $token), ['mode' => 'overwrite']);

    $outQuantities = InventoryLog::where('material_id', $this->gepeng->id)->where('type', 'out')->pluck('quantity')->map(fn ($q) => (float) $q);

    expect(DailySale::sole()->total_portions)->toBe(220)
        ->and($outQuantities->all())->toBe([488.0])
        // stok masuk tidak ikut terhapus
        ->and(InventoryLog::where('type', 'in')->count())->toBe(1);
});

it('membatalkan impor dengan menghapus data dari batch tersebut', function () {
    DailySale::create(['date' => '2026-10-31', 'total_portions' => 100, 'total_customers' => 80]);

    $token = uploadAndGetToken($this, makeXlsx([
        standardHeader(),
        ['2026-11-01', 220, 160, null, 488, 7.4],
    ]));
    $this->post(route('imports.store', $token), ['mode' => 'skip']);
    $batch = ImportBatch::sole();

    $this->delete(route('imports.destroy', $batch))->assertSessionHas('success');

    expect(DailySale::pluck('date')->all())->toBe(['2026-10-31'])
        ->and(InventoryLog::count())->toBe(0)
        ->and($batch->fresh()->status)->toBe('rolled_back');

    // Tidak dapat dibatalkan dua kali
    $this->delete(route('imports.destroy', $batch))->assertSessionHas('error');
});

it('menolak file dengan ekstensi yang tidak didukung', function () {
    $file = UploadedFile::fake()->create('data.pdf', 10, 'application/pdf');

    $this->actingAs($this->user)
        ->post(route('imports.upload'), ['file' => $file])
        ->assertSessionHasErrors('file');
});

it('tidak menampilkan preview milik pengguna lain', function () {
    $token = uploadAndGetToken($this, makeXlsx([
        standardHeader(),
        ['2026-11-01', 220, 160, null, 488, 7.4],
    ]));

    $this->actingAs(User::factory()->create())
        ->get(route('imports.preview', $token))
        ->assertRedirect(route('imports.index'));

    $this->actingAs(User::factory()->create())
        ->post(route('imports.store', $token), ['mode' => 'skip'])
        ->assertRedirect(route('imports.index'));

    expect(DailySale::count())->toBe(0);
});

it('menampilkan halaman impor', function () {
    $this->actingAs($this->user)->get(route('imports.index'))
        ->assertOk()
        ->assertSee('Unduh Template (.xlsx)')
        ->assertSee('Riwayat Impor');
});
