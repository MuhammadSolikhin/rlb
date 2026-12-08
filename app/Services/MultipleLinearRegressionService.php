<?php

namespace App\Services;

use App\Services\Regression\InsufficientDataException;
use App\Services\Regression\Matrix;
use App\Services\Regression\RegressionResult;
use App\Services\Regression\SingularMatrixException;
use InvalidArgumentException;

/**
 * Regresi Linear Berganda dengan metode Ordinary Least Squares (OLS).
 *
 *   Y = b0 + b1*X1 + b2*X2 + ... + bk*Xk + e
 *
 * Koefisien dihitung dengan persamaan normal dalam bentuk matriks:
 *
 *   b = (X^T X)^-1 X^T Y
 *
 * dengan X adalah matriks desain (kolom pertama bernilai 1 untuk intersep b0).
 * Invers (X^T X)^-1 dihitung dengan eliminasi Gauss-Jordan (lihat Matrix::inverse).
 *
 * Seluruh perhitungan memakai PHP murni sehingga tidak bergantung pada Python/library luar.
 * Service ini tidak menyentuh database: input berupa array angka, output RegressionResult.
 */
class MultipleLinearRegressionService
{
    /** SSE <= toleransi x SST dianggap fit sempurna (SSE = 0). */
    private const PERFECT_FIT_TOLERANCE = 1e-12;

    /**
     * Latih model regresi.
     *
     * @param  array<int, array<int, float|int|string>>  $samples  Data X, satu baris per observasi: [[X1, X2, ...], ...]
     * @param  array<int, float|int|string>  $targets  Data Y: [Y1, Y2, ...]
     * @param  list<string>  $featureNames  Nama variabel X (opsional), default "X1", "X2", ...
     *
     * @throws InvalidArgumentException jika format data tidak valid
     * @throws InsufficientDataException jika jumlah data kurang dari k + 1
     * @throws SingularMatrixException jika terjadi multikolinearitas sempurna / variabel konstan
     */
    public function fit(array $samples, array $targets, array $featureNames = []): RegressionResult
    {
        [$x, $y, $k] = $this->normalizeInput($samples, $targets);
        $n = count($y);
        $parameterCount = $k + 1;

        if ($n < $parameterCount) {
            throw new InsufficientDataException(sprintf(
                'Data latih tidak cukup: dibutuhkan minimal %d baris data untuk %d variabel independen, tersedia %d.',
                $parameterCount, $k, $n,
            ));
        }

        $featureNames = $this->resolveFeatureNames($featureNames, $k);

        // 1. Matriks desain X: [1, X1, X2, ..., Xk]
        $design = array_map(fn (array $row): array => [1.0, ...$row], $x);

        // 2. X^T X dan X^T Y
        $designT = Matrix::transpose($design);
        $xtx = Matrix::multiply($designT, $design);
        $xty = Matrix::multiplyVector($designT, $y);

        // 3. (X^T X)^-1
        try {
            $xtxInverse = Matrix::inverse($xtx);
        } catch (SingularMatrixException $e) {
            throw new SingularMatrixException(
                'Matriks (X^T X) tidak dapat diinvers. Kemungkinan terjadi multikolinearitas sempurna '
                .'(satu variabel X merupakan kelipatan variabel lain) atau ada variabel X yang nilainya '
                .'sama di semua data.',
                previous: $e,
            );
        }

        // 4. b = (X^T X)^-1 X^T Y
        $beta = Matrix::multiplyVector($xtxInverse, $xty);

        // 5. Nilai prediksi Y topi dan residual e = Y - Y topi
        $fitted = Matrix::multiplyVector($design, $beta);
        $residuals = [];
        foreach ($y as $i => $actual) {
            $residuals[$i] = $actual - $fitted[$i];
        }

        // 6. Metrik evaluasi
        $metrics = $this->evaluate($y, $fitted, $k);

        // 7. Statistik inferensial (uji t dan uji F)
        $df = $n - $k - 1;
        [$standardErrors, $tStatistics, $fStatistic] = $this->inferentialStatistics(
            $beta, $xtxInverse, $metrics['sse'], $metrics['sst'], $metrics['ssr'], $k, $df,
        );

        return new RegressionResult(
            featureNames: $featureNames,
            intercept: $beta[0],
            coefficients: array_slice($beta, 1),
            sampleSize: $n,
            actual: $y,
            fitted: $fitted,
            residuals: $residuals,
            sse: $metrics['sse'],
            sst: $metrics['sst'],
            ssr: $metrics['ssr'],
            rSquared: $metrics['r_squared'],
            adjustedRSquared: $metrics['adjusted_r_squared'],
            mae: $metrics['mae'],
            mse: $metrics['mse'],
            rmse: $metrics['rmse'],
            mape: $metrics['mape'],
            mapeExcludedCount: $metrics['mape_excluded_count'],
            degreesOfFreedom: $df,
            standardErrors: $standardErrors,
            tStatistics: $tStatistics,
            fStatistic: $fStatistic,
            xtx: $xtx,
            xty: $xty,
            xtxInverse: $xtxInverse,
        );
    }

    /**
     * Hitung metrik akurasi dari nilai aktual dan prediksi.
     * Dapat dipakai ulang untuk data uji (testing) di luar data latih.
     *
     *  SSE  = sum (Y - Y topi)^2                 (Sum of Squared Errors)
     *  SST  = sum (Y - rata2 Y)^2                (Total Sum of Squares)
     *  SSR  = sum (Y topi - rata2 Y)^2           (Regression Sum of Squares)
     *  R^2  = 1 - SSE / SST
     *  Adj. R^2 = 1 - (1 - R^2) (n - 1) / (n - k - 1)
     *  MAE  = (1/n) sum |Y - Y topi|
     *  MSE  = SSE / n,  RMSE = akar(MSE)
     *  MAPE = (100% / m) sum |(Y - Y topi) / Y|  untuk m baris dengan Y != 0
     *
     * @param  array<int, float|int>  $actual
     * @param  array<int, float|int>  $predicted
     * @param  int  $featureCount  k, dipakai untuk Adjusted R^2
     * @return array{sse: float, sst: float, ssr: float, r_squared: ?float, adjusted_r_squared: ?float, mae: float, mse: float, rmse: float, mape: ?float, mape_excluded_count: int}
     */
    public function evaluate(array $actual, array $predicted, int $featureCount = 0): array
    {
        $actual = array_map('floatval', array_values($actual));
        $predicted = array_map('floatval', array_values($predicted));
        $n = count($actual);

        if ($n === 0 || $n !== count($predicted)) {
            throw new InvalidArgumentException('Jumlah nilai aktual dan prediksi harus sama dan tidak boleh kosong.');
        }

        $mean = array_sum($actual) / $n;
        $sse = $sst = $ssr = $absoluteErrorSum = $apeSum = 0.0;
        $apeCount = 0;

        for ($i = 0; $i < $n; $i++) {
            $error = $actual[$i] - $predicted[$i];
            $sse += $error ** 2;
            $sst += ($actual[$i] - $mean) ** 2;
            $ssr += ($predicted[$i] - $mean) ** 2;
            $absoluteErrorSum += abs($error);

            // MAPE tidak terdefinisi untuk Y = 0, baris tersebut dilewati.
            if ($actual[$i] != 0.0) {
                $apeSum += abs($error / $actual[$i]);
                $apeCount++;
            }
        }

        $rSquared = $sst > 0.0 ? 1 - ($sse / $sst) : null;

        $df = $n - $featureCount - 1;
        $adjustedRSquared = ($rSquared !== null && $df > 0)
            ? 1 - (1 - $rSquared) * ($n - 1) / $df
            : null;

        $mse = $sse / $n;

        return [
            'sse' => $sse,
            'sst' => $sst,
            'ssr' => $ssr,
            'r_squared' => $rSquared,
            'adjusted_r_squared' => $adjustedRSquared,
            'mae' => $absoluteErrorSum / $n,
            'mse' => $mse,
            'rmse' => sqrt($mse),
            'mape' => $apeCount > 0 ? ($apeSum / $apeCount) * 100 : null,
            'mape_excluded_count' => $n - $apeCount,
        ];
    }

    /**
     * Galat baku, t hitung tiap koefisien, dan F hitung.
     *
     *  s^2     = SSE / (n - k - 1)
     *  SE(bj)  = akar( s^2 * [(X^T X)^-1]jj )
     *  t(bj)   = bj / SE(bj)
     *  F       = (SSR / k) / (SSE / (n - k - 1))
     *
     * Nilai null bila derajat bebas = 0 atau model fit sempurna (SSE = 0).
     * SSE dianggap 0 bila sangat kecil dibanding SST, karena pembulatan floating-point
     * hampir tidak pernah menghasilkan 0 persis (tanpa ini F hitung bisa bernilai 1e+28).
     *
     * @param  list<float>  $beta
     * @param  list<list<float>>  $xtxInverse
     * @return array{0: list<float|null>, 1: list<float|null>, 2: float|null}
     */
    private function inferentialStatistics(array $beta, array $xtxInverse, float $sse, float $sst, float $ssr, int $k, int $df): array
    {
        $parameterCount = count($beta);
        $isPerfectFit = $sse <= self::PERFECT_FIT_TOLERANCE * $sst;

        if ($df <= 0) {
            $nulls = array_fill(0, $parameterCount, null);

            return [$nulls, $nulls, null];
        }

        if ($isPerfectFit) {
            return [array_fill(0, $parameterCount, 0.0), array_fill(0, $parameterCount, null), null];
        }

        $variance = $sse / $df;
        $standardErrors = [];
        $tStatistics = [];

        for ($j = 0; $j < $parameterCount; $j++) {
            $se = sqrt(max(0.0, $variance * $xtxInverse[$j][$j]));
            $standardErrors[$j] = $se;
            $tStatistics[$j] = $se > 0.0 ? $beta[$j] / $se : null;
        }

        $fStatistic = ($sse > 0.0 && $k > 0) ? ($ssr / $k) / ($sse / $df) : null;

        return [$standardErrors, $tStatistics, $fStatistic];
    }

    /**
     * Validasi dan ubah input menjadi array float berindeks 0.
     *
     * @return array{0: list<list<float>>, 1: list<float>, 2: int}
     */
    private function normalizeInput(array $samples, array $targets): array
    {
        if ($samples === [] || $targets === []) {
            throw new InsufficientDataException('Data latih kosong.');
        }

        $samples = array_values($samples);
        $targets = array_values($targets);

        if (count($samples) !== count($targets)) {
            throw new InvalidArgumentException(sprintf(
                'Jumlah baris X (%d) dan Y (%d) harus sama.',
                count($samples), count($targets),
            ));
        }

        $k = null;
        $x = [];
        $y = [];

        foreach ($samples as $i => $row) {
            $rowNumber = $i + 1;

            if (! is_array($row) || $row === []) {
                throw new InvalidArgumentException("Baris ke-{$rowNumber}: data X harus berupa array berisi minimal satu nilai.");
            }

            $row = array_values($row);
            $k ??= count($row);

            if (count($row) !== $k) {
                throw new InvalidArgumentException(sprintf(
                    'Baris ke-%d: jumlah variabel X (%d) berbeda dengan baris pertama (%d).',
                    $rowNumber, count($row), $k,
                ));
            }

            foreach ($row as $j => $value) {
                $x[$i][$j] = $this->toFiniteFloat($value, sprintf('Baris ke-%d, X%d', $rowNumber, $j + 1));
            }

            $y[$i] = $this->toFiniteFloat($targets[$i], "Baris ke-{$rowNumber}, Y");
        }

        return [$x, $y, $k];
    }

    private function toFiniteFloat(mixed $value, string $label): float
    {
        if (! is_numeric($value) || ! is_finite((float) $value)) {
            throw new InvalidArgumentException("{$label}: nilai harus berupa angka.");
        }

        return (float) $value;
    }

    /**
     * @param  list<string>  $featureNames
     * @return list<string>
     */
    private function resolveFeatureNames(array $featureNames, int $k): array
    {
        if ($featureNames === []) {
            return array_map(fn (int $i): string => 'X'.($i + 1), range(0, $k - 1));
        }

        $featureNames = array_values($featureNames);
        if (count($featureNames) !== $k) {
            throw new InvalidArgumentException(sprintf(
                'Jumlah nama variabel (%d) harus sama dengan jumlah variabel X (%d).',
                count($featureNames), $k,
            ));
        }

        return $featureNames;
    }
}
