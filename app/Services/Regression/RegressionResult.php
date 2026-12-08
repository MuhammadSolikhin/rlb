<?php

namespace App\Services\Regression;

use InvalidArgumentException;

/**
 * Hasil perhitungan Regresi Linear Berganda (immutable).
 *
 * Persamaan: Y = b0 + b1*X1 + b2*X2 + ... + bk*Xk
 */
final readonly class RegressionResult
{
    /**
     * @param  list<string>  $featureNames  Nama variabel independen [X1, X2, ...]
     * @param  float  $intercept  b0
     * @param  list<float>  $coefficients  [b1, b2, ..., bk]
     * @param  list<float>  $actual  Nilai Y aktual
     * @param  list<float>  $fitted  Nilai Y topi (prediksi) untuk data latih
     * @param  list<float>  $residuals  Y - Y topi
     * @param  list<float|null>  $standardErrors  Galat baku [SE(b0), SE(b1), ...]
     * @param  list<float|null>  $tStatistics  t hitung [t(b0), t(b1), ...]
     * @param  list<list<float>>  $xtx  Matriks X^T X
     * @param  list<float>  $xty  Vektor X^T Y
     * @param  list<list<float>>  $xtxInverse  Matriks (X^T X)^-1
     */
    public function __construct(
        public array $featureNames,
        public float $intercept,
        public array $coefficients,
        public int $sampleSize,
        public array $actual,
        public array $fitted,
        public array $residuals,
        public float $sse,
        public float $sst,
        public float $ssr,
        public ?float $rSquared,
        public ?float $adjustedRSquared,
        public float $mae,
        public float $mse,
        public float $rmse,
        public ?float $mape,
        public int $mapeExcludedCount,
        public int $degreesOfFreedom,
        public array $standardErrors,
        public array $tStatistics,
        public ?float $fStatistic,
        public array $xtx,
        public array $xty,
        public array $xtxInverse,
    ) {}

    /** Jumlah variabel independen (k). */
    public function featureCount(): int
    {
        return count($this->coefficients);
    }

    /**
     * Semua parameter [b0, b1, ..., bk].
     *
     * @return list<float>
     */
    public function parameters(): array
    {
        return [$this->intercept, ...$this->coefficients];
    }

    /**
     * Prediksi Y topi = b0 + b1*X1 + ... + bk*Xk.
     *
     * @param  list<float|int>  $inputs  [X1, X2, ..., Xk]
     */
    public function predict(array $inputs): float
    {
        $inputs = array_values($inputs);

        if (count($inputs) !== $this->featureCount()) {
            throw new InvalidArgumentException(sprintf(
                'Jumlah nilai input (%d) harus sama dengan jumlah variabel independen (%d).',
                count($inputs),
                $this->featureCount(),
            ));
        }

        $y = $this->intercept;
        foreach ($inputs as $i => $x) {
            if (! is_numeric($x)) {
                throw new InvalidArgumentException(sprintf('Input X%d harus berupa angka.', $i + 1));
            }
            $y += $this->coefficients[$i] * (float) $x;
        }

        return $y;
    }

    /**
     * Persamaan regresi dalam bentuk teks, contoh: "Y = 1.2345 + 2.0000X1 - 0.0500X2".
     */
    public function equation(int $decimals = 4): string
    {
        return self::formatEquation($this->intercept, $this->coefficients, $decimals);
    }

    /**
     * @param  list<float>  $coefficients
     */
    public static function formatEquation(float $intercept, array $coefficients, int $decimals = 4): string
    {
        $format = fn (float $value): string => number_format($value, $decimals, '.', '');

        $equation = 'Y = '.$format($intercept);
        foreach (array_values($coefficients) as $i => $b) {
            $sign = $b < 0 ? ' - ' : ' + ';
            $equation .= $sign.$format(abs($b)).'X'.($i + 1);
        }

        return $equation;
    }

    /**
     * Data siap simpan ke tabel regression_models.
     *
     * @return array<string, mixed>
     */
    public function toModelAttributes(): array
    {
        return [
            'feature_names' => $this->featureNames,
            'intercept' => $this->intercept,
            'coefficients' => $this->coefficients,
            'standard_errors' => $this->standardErrors,
            't_statistics' => $this->tStatistics,
            'f_statistic' => $this->fStatistic,
            'sample_size' => $this->sampleSize,
            'r_squared' => $this->rSquared,
            'adjusted_r_squared' => $this->adjustedRSquared,
            'mae' => $this->mae,
            'mse' => $this->mse,
            'rmse' => $this->rmse,
            'mape' => $this->mape,
        ];
    }
}
