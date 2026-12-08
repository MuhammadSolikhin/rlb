<?php

use App\Models\DailySale;
use App\Models\InventoryLog;
use App\Models\Material;
use App\Models\RegressionModel;
use App\Models\RegressionModelDetail;
use App\Models\StockPrediction;
use App\Models\User;
use App\Services\Regression\RegressionException;
use App\Services\RegressionTrainingService;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->material = Material::create(['code' => 'BHN-001', 'name' => 'Baso Gepeng', 'unit' => 'butir', 'min_stock' => 0]);
});

/**
 * Dataset yang sama dengan unit test (nilai pembanding dari numpy).
 * Hari ke-i = 2026-11-01 + i.
 */
function seedTrainingData(Material $material): void
{
    $x1 = [180, 210, 165, 240, 300, 320, 190, 205, 175, 260];
    $x2 = [130, 150, 120, 170, 210, 230, 140, 145, 125, 185];
    $y = [410, 470, 372, 535, 668, 712, 430, 455, 392, 581];

    foreach ($x1 as $i => $portions) {
        $date = Carbon::parse('2026-11-01')->addDays($i)->toDateString();
        DailySale::firstOrCreate(['date' => $date], ['total_portions' => $portions, 'total_customers' => $x2[$i]]);
        InventoryLog::create(['material_id' => $material->id, 'type' => 'out', 'quantity' => $y[$i], 'date' => $date]);
    }
}

it('menyimpan persamaan, metrik, dan tabel aktual vs prediksi hasil training', function () {
    seedTrainingData($this->material);

    $model = app(RegressionTrainingService::class)->train($this->material, $this->user->id);

    expect($model->intercept)->toEqualWithDelta(7.948900549724895, 1e-8)
        ->and($model->coefficients[0])->toEqualWithDelta(1.7037231384307874, 1e-10)
        ->and($model->coefficients[1])->toEqualWithDelta(0.698225887056472, 1e-10)
        ->and($model->r_squared)->toEqualWithDelta(0.9996328994142895, 1e-12)
        ->and($model->mape)->toEqualWithDelta(0.3547487513481895, 1e-8)
        ->and($model->sample_size)->toBe(10)
        ->and($model->feature_names)->toBe(['Jumlah Porsi', 'Jumlah Pelanggan'])
        ->and($model->data_start_date->toDateString())->toBe('2026-11-01')
        ->and($model->data_end_date->toDateString())->toBe('2026-11-10')
        ->and($model->is_active)->toBeTrue()
        ->and($model->mapeCategory())->toBe('Sangat baik');

    $first = $model->details()->orderBy('date')->first();
    expect($model->details()->count())->toBe(10)
        ->and($first->features)->toBe([180, 130])
        ->and($first->actual)->toBe(410.0)
        ->and($first->predicted)->toEqualWithDelta(405.388430784608, 1e-8)
        ->and($first->ape)->toEqualWithDelta(abs(410 - 405.388430784608) / 410 * 100, 1e-8);

    // predict() pada model tersimpan konsisten dengan persamaan
    expect($model->predict([250, 180]))->toEqualWithDelta(559.5603448275867, 1e-8);
});

it('hanya menyisakan satu model aktif per bahan', function () {
    seedTrainingData($this->material);
    $service = app(RegressionTrainingService::class);

    $old = $service->train($this->material);
    $new = $service->train($this->material);

    expect($old->fresh()->is_active)->toBeFalse()
        ->and($new->fresh()->is_active)->toBeTrue()
        ->and($this->material->activeRegressionModel->id)->toBe($new->id);

    $service->activate($old);

    expect($old->fresh()->is_active)->toBeTrue()
        ->and($new->fresh()->is_active)->toBeFalse()
        ->and($this->material->fresh()->activeRegressionModel->id)->toBe($old->id);
});

it('memakai hanya data pada periode yang dipilih', function () {
    seedTrainingData($this->material);

    $model = app(RegressionTrainingService::class)->train($this->material, null, '2026-11-03', '2026-11-08');

    expect($model->sample_size)->toBe(6)
        ->and($model->data_start_date->toDateString())->toBe('2026-11-03')
        ->and($model->data_end_date->toDateString())->toBe('2026-11-08');
});

it('memberi pesan jelas bila bahan belum punya data', function () {
    app(RegressionTrainingService::class)->train($this->material);
})->throws(RegressionException::class, 'Belum ada data historis untuk Baso Gepeng');

it('melatih semua bahan dan melaporkan bahan yang gagal tanpa menghentikan proses', function () {
    seedTrainingData($this->material);
    Material::create(['name' => 'Kecap', 'unit' => 'liter']);

    $this->actingAs($this->user)
        ->post(route('regression.store'), ['material_id' => 'all'])
        ->assertRedirect(route('regression.index'))
        ->assertSessionHas('success', '1 model regresi berhasil dibentuk.')
        ->assertSessionHas('training_errors', fn ($errors) => isset($errors['Kecap']));

    expect(RegressionModel::count())->toBe(1);
});

it('melatih satu bahan dari halaman lalu membuka halaman detail', function () {
    seedTrainingData($this->material);

    $response = $this->actingAs($this->user)->post(route('regression.store'), ['material_id' => $this->material->id]);

    $model = RegressionModel::sole();
    $response->assertRedirect(route('regression.show', $model));

    $this->get(route('regression.show', $model))
        ->assertOk()
        ->assertSee('Ŷ = 7,9489', false)
        ->assertSee('+ 1,7037X1', false)
        ->assertSee('Sangat baik')
        ->assertSee('Perhitungan Matriks')
        ->assertSee('Tabel Aktual vs Prediksi (10 hari)');

    $this->get(route('regression.index'))
        ->assertOk()
        ->assertSee('Y = 7.9489 + 1.7037X1 + 0.6982X2');
});

it('mengembalikan pesan error bila training satu bahan gagal', function () {
    $this->actingAs($this->user)
        ->from(route('regression.index'))
        ->post(route('regression.store'), ['material_id' => $this->material->id])
        ->assertRedirect(route('regression.index'))
        ->assertSessionHas('error');
});

it('memvalidasi input training', function () {
    $this->actingAs($this->user)
        ->post(route('regression.store'), ['material_id' => 999, 'start_date' => '2026-11-10', 'end_date' => '2026-11-01'])
        ->assertSessionHasErrors(['material_id', 'end_date']);
});

it('mengekspor hasil ke Excel dengan rumus yang hasilnya sama dengan sistem', function () {
    seedTrainingData($this->material);
    $model = app(RegressionTrainingService::class)->train($this->material);

    $response = $this->actingAs($this->user)->get(route('regression.export', $model));
    $response->assertOk();

    $path = tempnam(sys_get_temp_dir(), 'reg');
    file_put_contents($path, $response->streamedContent());
    $spreadsheet = IOFactory::load($path);

    expect($spreadsheet->getSheetNames())->toBe(['Ringkasan', 'Aktual vs Prediksi', 'Perhitungan Matriks']);

    // Baris rumus berada 2 baris di bawah data terakhir (data di baris 2..11).
    $sheet = $spreadsheet->getSheetByName('Aktual vs Prediksi');
    $value = fn (int $row) => $sheet->getCell([3, $row])->getCalculatedValue();

    expect($sheet->getCell([1, 13])->getValue())->toBe('MAE')
        ->and($value(13))->toEqualWithDelta($model->mae, 1e-8)
        ->and($value(14))->toEqualWithDelta($model->mse, 1e-8)
        ->and($value(15))->toEqualWithDelta($model->rmse, 1e-8)
        ->and($value(16))->toEqualWithDelta($model->mape, 1e-8)
        ->and($value(17))->toEqualWithDelta($model->r_squared, 1e-9)
        // Baris 18 berisi LINEST multi-variabel: dihitung oleh Excel, tetapi tidak didukung
        // mesin kalkulasi PhpSpreadsheet, jadi di sini hanya dicek rumusnya.
        ->and($sheet->getCell([3, 18])->getValue())->toBe('=INDEX(LINEST(E2:E11,C2:D11),1,3)'); // E = Y aktual, C:D = X1, X2
});

it('menghapus model beserta detailnya tanpa menghapus riwayat prediksi', function () {
    seedTrainingData($this->material);
    $model = app(RegressionTrainingService::class)->train($this->material);
    $prediction = StockPrediction::create([
        'material_id' => $this->material->id,
        'regression_model_id' => $model->id,
        'target_date' => '2026-12-01',
        'predicted_quantity' => 500,
    ]);

    $this->actingAs($this->user)
        ->delete(route('regression.destroy', $model))
        ->assertRedirect(route('regression.index'));

    expect(RegressionModel::count())->toBe(0)
        ->and(RegressionModelDetail::count())->toBe(0)
        ->and($prediction->fresh()->regression_model_id)->toBeNull();
});
