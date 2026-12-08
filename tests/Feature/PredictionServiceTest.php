<?php

use App\Models\DailySale;
use App\Models\InventoryLog;
use App\Models\Material;
use App\Models\StockPrediction;
use App\Models\User;
use App\Services\PredictionService;
use App\Services\Regression\RegressionException;
use App\Services\RegressionTrainingService;
use Carbon\Carbon;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->gepeng = Material::create(['code' => 'BHN-001', 'name' => 'Baso Gepeng', 'unit' => 'butir', 'min_stock' => 100]);
});

/**
 * Isi data historis 10 hari (2026-11-01 s.d. 2026-11-10) dan stok masuk 5000.
 * Y = 2*porsi + 0.5*pelanggan + sedikit variasi.
 */
function seedPredictionHistory(Material $material, float $stockIn = 5000): void
{
    $rows = [
        [200, 150, 476], [220, 160, 519], [180, 140, 431], [250, 170, 586], [300, 200, 701],
        [210, 155, 497], [190, 150, 457], [260, 180, 612], [240, 175, 568], [230, 160, 540],
    ];

    InventoryLog::create(['material_id' => $material->id, 'type' => 'in', 'quantity' => $stockIn, 'date' => '2026-10-31']);

    foreach ($rows as $i => [$portions, $customers, $usage]) {
        $date = Carbon::parse('2026-11-01')->addDays($i)->toDateString();
        DailySale::firstOrCreate(['date' => $date], ['total_portions' => $portions, 'total_customers' => $customers]);
        InventoryLog::create(['material_id' => $material->id, 'type' => 'out', 'quantity' => $usage, 'date' => $date]);
    }
}

it('memprediksi kebutuhan dengan persamaan model aktif dan nilai X dari pengguna', function () {
    seedPredictionHistory($this->gepeng);
    $model = app(RegressionTrainingService::class)->train($this->gepeng);

    $prediction = app(PredictionService::class)
        ->predict($this->gepeng, Carbon::parse('2026-12-01'), 400, 280, $this->user->id);

    // Total keluar 5387, masuk 5000 -> stok -387? Tidak: lihat perhitungan di bawah.
    $currentStock = 5000 - (476 + 519 + 431 + 586 + 701 + 497 + 457 + 612 + 568 + 540);
    $expected = round($model->predict([400, 280]), 2);

    expect((float) $prediction->predicted_quantity)->toBe($expected)
        ->and($expected)->toBeGreaterThan(900) // jauh di atas rata-rata (~539): X benar-benar dipakai
        ->and($prediction->input_values)->toBe([400, 280])
        ->and($prediction->regression_model_id)->toBe($model->id)
        ->and($prediction->user_id)->toBe($this->user->id)
        ->and($prediction->target_date)->toBe('2026-12-01')
        ->and((float) $prediction->current_stock)->toBe((float) $currentStock)
        ->and((float) $prediction->recommended_order)->toBe(round(max(0, $expected + 100 - $currentStock), 2));
});

it('memberi rekomendasi pesan 0 bila stok sudah mencukupi', function () {
    seedPredictionHistory($this->gepeng, stockIn: 50000);
    app(RegressionTrainingService::class)->train($this->gepeng);

    $prediction = app(PredictionService::class)->predict($this->gepeng, Carbon::parse('2026-12-01'), 220, 160);

    expect((float) $prediction->recommended_order)->toBe(0.0);
});

it('menolak prediksi bila bahan belum punya model aktif', function () {
    app(PredictionService::class)->predict($this->gepeng, Carbon::parse('2026-12-01'), 220, 160);
})->throws(RegressionException::class, 'belum memiliki model regresi aktif');

it('memprediksi semua bahan bermodel sekaligus dan melewati yang belum', function () {
    seedPredictionHistory($this->gepeng);
    app(RegressionTrainingService::class)->train($this->gepeng);
    Material::create(['name' => 'Kecap', 'unit' => 'liter']);

    $result = app(PredictionService::class)->predictAll(Carbon::parse('2026-12-01'), 220, 160);

    expect($result['predictions'])->toHaveCount(1)
        ->and($result['skipped'])->toBe(['Kecap']);
});

it('menyarankan nilai X dari rata-rata hari yang sama beberapa minggu terakhir', function () {
    // Target Selasa 2026-12-08; Selasa sebelumnya: 12-01, 11-24, 11-17, 11-10
    DailySale::create(['date' => '2026-12-01', 'total_portions' => 200, 'total_customers' => 150]);
    DailySale::create(['date' => '2026-11-24', 'total_portions' => 220, 'total_customers' => 170]);
    DailySale::create(['date' => '2026-11-30', 'total_portions' => 999, 'total_customers' => 999]); // Senin, diabaikan

    $suggestion = app(PredictionService::class)->suggestInputs(Carbon::parse('2026-12-08'));

    expect($suggestion['portions'])->toBe(210)
        ->and($suggestion['customers'])->toBe(160)
        ->and($suggestion['basis'])->toContain('Selasa')->toContain('2 hari');
});

it('memakai rata-rata 30 hari terakhir bila tidak ada data hari yang sama', function () {
    DailySale::create(['date' => '2026-11-03', 'total_portions' => 100, 'total_customers' => 80]);
    DailySale::create(['date' => '2026-11-04', 'total_portions' => 300, 'total_customers' => 120]);

    $suggestion = app(PredictionService::class)->suggestInputs(Carbon::parse('2027-03-01'));

    expect($suggestion)->toMatchArray(['portions' => 200, 'customers' => 100])
        ->and($suggestion['basis'])->toContain('30 hari');
});

it('tidak memberi saran bila belum ada data penjualan', function () {
    expect(app(PredictionService::class)->suggestInputs(Carbon::parse('2026-12-08')))->toBeNull();
});

it('menjalankan prediksi semua bahan dari halaman dan menampilkan hasilnya', function () {
    seedPredictionHistory($this->gepeng);
    app(RegressionTrainingService::class)->train($this->gepeng);

    $this->actingAs($this->user)
        ->post(route('predictions.store'), [
            'material_id' => 'all', 'target_date' => '2026-12-01', 'total_portions' => 400, 'total_customers' => 280,
        ])
        ->assertRedirect(route('predictions.index'))
        ->assertSessionHas('prediction_ids');

    $prediction = StockPrediction::sole();

    $this->get(route('predictions.index'))
        ->assertOk()
        ->assertSee('Hasil Prediksi')
        ->assertSee('×400', false)
        ->assertSee('×280', false)
        ->assertSee('Riwayat Prediksi')
        ->assertSee('#'.$prediction->regression_model_id);
});

it('menampilkan pesan bila semua bahan belum punya model', function () {
    $this->actingAs($this->user)
        ->from(route('predictions.index'))
        ->post(route('predictions.store'), [
            'material_id' => 'all', 'target_date' => '2026-12-01', 'total_portions' => 220, 'total_customers' => 160,
        ])
        ->assertRedirect(route('predictions.index'))
        ->assertSessionHas('error');

    expect(StockPrediction::count())->toBe(0);
});

it('memvalidasi input prediksi', function () {
    $this->actingAs($this->user)
        ->post(route('predictions.store'), [
            'material_id' => 999, 'target_date' => 'bukan-tanggal', 'total_portions' => -1, 'total_customers' => 'abc',
        ])
        ->assertSessionHasErrors(['material_id', 'target_date', 'total_portions', 'total_customers']);
});

it('mengembalikan saran nilai X dalam JSON', function () {
    DailySale::create(['date' => '2026-12-01', 'total_portions' => 200, 'total_customers' => 150]);

    $this->actingAs($this->user)
        ->getJson(route('predictions.suggest', ['date' => '2026-12-08']))
        ->assertOk()
        ->assertJson(['portions' => 200, 'customers' => 150]);
});

it('menghapus riwayat prediksi', function () {
    $prediction = StockPrediction::create([
        'material_id' => $this->gepeng->id, 'target_date' => '2026-12-01', 'predicted_quantity' => 10,
    ]);

    $this->actingAs($this->user)->delete(route('predictions.destroy', $prediction))->assertRedirect();

    expect(StockPrediction::count())->toBe(0);
});

it('menampilkan dashboard dengan grafik dari model aktif dan peringatan stok minimum', function () {
    seedPredictionHistory($this->gepeng, stockIn: 5000); // stok akhir negatif < min 100 -> peringatan
    app(RegressionTrainingService::class)->train($this->gepeng);

    $response = $this->actingAs($this->user)->get(route('dashboard'));

    $response->assertOk()
        ->assertSee('Pemakaian Aktual vs Prediksi Model')
        ->assertSee('predictionChart');

    expect($response->viewData('chartData')['labels'])->toHaveCount(10)
        ->and($response->viewData('criticalStockCount'))->toBe(1);
});

it('menampilkan dashboard tanpa model regresi', function () {
    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Belum ada model regresi aktif');
});

it('tidak lagi menyediakan route halaman detail (show) yang view-nya tidak ada', function () {
    expect(Route::has('materials.show'))->toBeFalse()
        ->and(Route::has('daily-sales.show'))->toBeFalse()
        ->and(Route::has('inventory-logs.show'))->toBeFalse();
});

it('menolak dua data penjualan pada tanggal yang sama', function () {
    $this->actingAs($this->user)->post(route('daily-sales.store'), [
        'date' => '2026-11-01', 'total_portions' => 200, 'total_customers' => 150,
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->user)->post(route('daily-sales.store'), [
        'date' => '2026-11-01', 'total_portions' => 210, 'total_customers' => 155,
    ])->assertSessionHasErrors('date');

    expect(DailySale::count())->toBe(1);
});
