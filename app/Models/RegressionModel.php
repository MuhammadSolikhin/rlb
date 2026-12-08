<?php

namespace App\Models;

use App\Services\Regression\RegressionResult;
use App\Services\RegressionTrainingService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Persamaan regresi hasil training untuk satu bahan baku:
 * Y = b0 + b1*X1 + b2*X2 + ... + bn*Xn
 */
class RegressionModel extends Model
{
    protected $fillable = [
        'material_id',
        'user_id',
        'feature_names',
        'intercept',
        'coefficients',
        'standard_errors',
        't_statistics',
        'f_statistic',
        'sample_size',
        'data_start_date',
        'data_end_date',
        'r_squared',
        'adjusted_r_squared',
        'mae',
        'mse',
        'rmse',
        'mape',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'feature_names' => 'array',
            'coefficients' => 'array',
            'standard_errors' => 'array',
            't_statistics' => 'array',
            'intercept' => 'float',
            'f_statistic' => 'float',
            'r_squared' => 'float',
            'adjusted_r_squared' => 'float',
            'mae' => 'float',
            'mse' => 'float',
            'rmse' => 'float',
            'mape' => 'float',
            'sample_size' => 'integer',
            'is_active' => 'boolean',
            'data_start_date' => 'date',
            'data_end_date' => 'date',
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(RegressionModelDetail::class);
    }

    public function stockPredictions(): HasMany
    {
        return $this->hasMany(StockPrediction::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Hitung Y topi = b0 + sum(bi * Xi) untuk nilai X yang diberikan.
     *
     * @param  list<float|int>  $inputs  [X1, X2, ...] sesuai urutan feature_names
     */
    public function predict(array $inputs): float
    {
        $coefficients = $this->coefficients ?? [];

        if (count($inputs) !== count($coefficients)) {
            throw new InvalidArgumentException(sprintf(
                'Jumlah nilai input (%d) harus sama dengan jumlah variabel independen (%d).',
                count($inputs),
                count($coefficients),
            ));
        }

        $y = $this->intercept;
        foreach (array_values($inputs) as $i => $x) {
            $y += $coefficients[$i] * (float) $x;
        }

        return $y;
    }

    /**
     * Kategori akurasi berdasarkan MAPE (Lewis, 1982):
     * < 10% sangat baik, 10–20% baik, 20–50% cukup (layak), > 50% buruk.
     */
    public function mapeCategory(): ?string
    {
        return match (true) {
            $this->mape === null => null,
            $this->mape < 10 => 'Sangat baik',
            $this->mape < 20 => 'Baik',
            $this->mape <= 50 => 'Cukup',
            default => 'Buruk',
        };
    }

    /**
     * Apakah jumlah data latih cukup untuk dianggap dapat diandalkan.
     */
    public function hasEnoughSamples(): bool
    {
        return $this->sample_size >= RegressionTrainingService::RECOMMENDED_MIN_SAMPLES;
    }

    /**
     * Persamaan dalam bentuk teks, contoh: "Y = 1.2345 + 0.5000X1 - 0.0100X2".
     */
    public function equation(int $decimals = 4): string
    {
        return RegressionResult::formatEquation($this->intercept, $this->coefficients ?? [], $decimals);
    }
}
