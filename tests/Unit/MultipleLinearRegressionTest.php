<?php

use App\Services\MultipleLinearRegressionService;
use App\Services\Regression\InsufficientDataException;
use App\Services\Regression\SingularMatrixException;

beforeEach(function () {
    $this->mlr = new MultipleLinearRegressionService;
});

/*
 * Dataset contoh (10 hari): X1 = porsi, X2 = pelanggan, Y = pemakaian bahan.
 * Nilai pembanding dihitung secara independen dengan numpy (np.linalg.lstsq),
 * dan dapat dicek ulang dengan Excel (=LINEST) atau SPSS untuk lampiran skripsi.
 */
function sampleDataset(): array
{
    $x1 = [180, 210, 165, 240, 300, 320, 190, 205, 175, 260];
    $x2 = [130, 150, 120, 170, 210, 230, 140, 145, 125, 185];
    $y = [410, 470, 372, 535, 668, 712, 430, 455, 392, 581];

    return [array_map(null, $x1, $x2), $y];
}

it('menghitung koefisien dan metrik yang sama dengan numpy', function () {
    [$x, $y] = sampleDataset();

    $result = $this->mlr->fit($x, $y, ['Jumlah Porsi', 'Jumlah Pelanggan']);

    expect($result->intercept)->toEqualWithDelta(7.948900549724895, 1e-8)
        ->and($result->coefficients[0])->toEqualWithDelta(1.7037231384307874, 1e-10)
        ->and($result->coefficients[1])->toEqualWithDelta(0.698225887056472, 1e-10)
        ->and($result->rSquared)->toEqualWithDelta(0.9996328994142895, 1e-12)
        ->and($result->adjustedRSquared)->toEqualWithDelta(0.9995280135326579, 1e-12)
        ->and($result->mae)->toEqualWithDelta(1.6843328335832723, 1e-8)
        ->and($result->mse)->toEqualWithDelta(4.5837831084457905, 1e-8)
        ->and($result->rmse)->toEqualWithDelta(2.140977138702277, 1e-8)
        ->and($result->mape)->toEqualWithDelta(0.3547487513481895, 1e-8)
        ->and($result->sse)->toEqualWithDelta(45.8378310844579, 1e-7)
        ->and($result->sst)->toEqualWithDelta(124864.5, 1e-6)
        ->and($result->fStatistic)->toEqualWithDelta(9530.671658226258, 1e-4)
        ->and($result->sampleSize)->toBe(10)
        ->and($result->degreesOfFreedom)->toBe(7)
        ->and($result->featureNames)->toBe(['Jumlah Porsi', 'Jumlah Pelanggan']);

    $expectedSe = [4.160954391646723, 0.2868568899658059, 0.41309106504705867];
    $expectedT = [1.9103551256612232, 5.9392791249806685, 1.6902468877581056];
    foreach ([0, 1, 2] as $j) {
        expect($result->standardErrors[$j])->toEqualWithDelta($expectedSe[$j], 1e-8)
            ->and($result->tStatistics[$j])->toEqualWithDelta($expectedT[$j], 1e-7);
    }

    expect($result->fitted[0])->toEqualWithDelta(405.388430784608, 1e-8)
        ->and($result->residuals[0])->toEqualWithDelta(410 - 405.388430784608, 1e-8)
        ->and($result->predict([250, 180]))->toEqualWithDelta(559.5603448275867, 1e-8);
});

it('menemukan kembali koefisien persis dari data tanpa noise', function () {
    // Y = 5 + 2*X1 + 3*X2
    $x = [[1, 4], [2, 1], [3, 7], [4, 2], [5, 9], [6, 3]];
    $y = array_map(fn ($row) => 5 + 2 * $row[0] + 3 * $row[1], $x);

    $result = $this->mlr->fit($x, $y);

    expect($result->intercept)->toEqualWithDelta(5.0, 1e-9)
        ->and($result->coefficients[0])->toEqualWithDelta(2.0, 1e-9)
        ->and($result->coefficients[1])->toEqualWithDelta(3.0, 1e-9)
        ->and($result->rSquared)->toEqualWithDelta(1.0, 1e-12)
        ->and($result->mae)->toEqualWithDelta(0.0, 1e-9)
        ->and($result->mape)->toEqualWithDelta(0.0, 1e-9)
        ->and($result->featureNames)->toBe(['X1', 'X2'])
        // SSE = 0 sehingga F tidak terdefinisi
        ->and($result->fStatistic)->toBeNull();
});

it('sama dengan rumus regresi linear sederhana bila hanya satu variabel X', function () {
    $xs = [2, 4, 6, 8, 10, 12];
    $ys = [3.1, 4.9, 7.2, 8.8, 11.1, 13.0];

    $n = count($xs);
    $meanX = array_sum($xs) / $n;
    $meanY = array_sum($ys) / $n;
    $sxy = $sxx = 0.0;
    foreach ($xs as $i => $x) {
        $sxy += ($x - $meanX) * ($ys[$i] - $meanY);
        $sxx += ($x - $meanX) ** 2;
    }
    $b1 = $sxy / $sxx;
    $b0 = $meanY - $b1 * $meanX;

    $result = $this->mlr->fit(array_map(fn ($x) => [$x], $xs), $ys);

    expect($result->intercept)->toEqualWithDelta($b0, 1e-10)
        ->and($result->coefficients[0])->toEqualWithDelta($b1, 1e-10);
});

it('menolak data dengan multikolinearitas sempurna', function () {
    // X2 selalu 2 * X1
    $x = [[1, 2], [2, 4], [3, 6], [4, 8], [5, 10]];
    $y = [3, 5, 7, 9, 11];

    $this->mlr->fit($x, $y);
})->throws(SingularMatrixException::class, 'multikolinearitas');

it('menolak variabel X yang nilainya konstan', function () {
    $x = [[10, 5], [20, 5], [30, 5], [40, 5]];
    $y = [1, 2, 3, 4];

    $this->mlr->fit($x, $y);
})->throws(SingularMatrixException::class);

it('menolak data latih yang kurang dari k + 1 baris', function () {
    $this->mlr->fit([[1, 2], [3, 5]], [4, 6]);
})->throws(InsufficientDataException::class, 'minimal 3 baris');

it('menolak data latih kosong', function () {
    $this->mlr->fit([], []);
})->throws(InsufficientDataException::class);

it('menolak jumlah baris X dan Y yang berbeda', function () {
    $this->mlr->fit([[1, 2], [3, 4], [5, 7]], [1, 2]);
})->throws(InvalidArgumentException::class, 'harus sama');

it('menolak baris dengan jumlah variabel berbeda', function () {
    $this->mlr->fit([[1, 2], [3], [5, 7]], [1, 2, 3]);
})->throws(InvalidArgumentException::class, 'Baris ke-2');

it('menolak nilai yang bukan angka', function () {
    $this->mlr->fit([[1, 2], [3, 'abc'], [5, 7], [6, 1]], [1, 2, 3, 4]);
})->throws(InvalidArgumentException::class, 'Baris ke-2, X2');

it('menerima angka dalam bentuk string numerik', function () {
    $result = $this->mlr->fit([['1', '4'], ['2', '1'], ['3', '7'], ['4', '2']], ['15', '12', '32', '19']);

    expect($result->sampleSize)->toBe(4);
});

it('melewati nilai Y = 0 saat menghitung MAPE', function () {
    $metrics = $this->mlr->evaluate([0, 100, 200], [5, 110, 180], 1);

    // Hanya baris 2 dan 3: (10% + 10%) / 2 = 10%
    expect($metrics['mape'])->toEqualWithDelta(10.0, 1e-9)
        ->and($metrics['mape_excluded_count'])->toBe(1)
        ->and($metrics['mae'])->toEqualWithDelta((5 + 10 + 20) / 3, 1e-9);
});

it('mengembalikan MAPE null bila semua Y bernilai 0', function () {
    $metrics = $this->mlr->evaluate([0, 0], [1, 2]);

    expect($metrics['mape'])->toBeNull()
        ->and($metrics['r_squared'])->toBeNull();
});

it('menolak jumlah input prediksi yang tidak sesuai', function () {
    [$x, $y] = sampleDataset();

    $this->mlr->fit($x, $y)->predict([250]);
})->throws(InvalidArgumentException::class);

it('menampilkan persamaan regresi dengan tanda yang benar', function () {
    $x = [[1, 4], [2, 1], [3, 7], [4, 2], [5, 9], [6, 3]];
    $y = array_map(fn ($row) => 10 + 1.5 * $row[0] - 0.25 * $row[1], $x);

    expect($this->mlr->fit($x, $y)->equation(2))->toBe('Y = 10.00 + 1.50X1 - 0.25X2');
});

it('menyiapkan atribut untuk disimpan ke tabel regression_models', function () {
    [$x, $y] = sampleDataset();

    $attributes = $this->mlr->fit($x, $y)->toModelAttributes();

    expect($attributes)->toHaveKeys([
        'feature_names', 'intercept', 'coefficients', 'standard_errors', 't_statistics',
        'f_statistic', 'sample_size', 'r_squared', 'adjusted_r_squared', 'mae', 'mse', 'rmse', 'mape',
    ])->and($attributes['coefficients'])->toHaveCount(2);
});
