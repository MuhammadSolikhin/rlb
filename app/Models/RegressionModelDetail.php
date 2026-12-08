<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris data latih: nilai aktual Y vs prediksi Y topi.
 */
class RegressionModelDetail extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'regression_model_id',
        'date',
        'features',
        'actual',
        'predicted',
        'residual',
        'ape',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'features' => 'array',
            'actual' => 'float',
            'predicted' => 'float',
            'residual' => 'float',
            'ape' => 'float',
        ];
    }

    public function regressionModel(): BelongsTo
    {
        return $this->belongsTo(RegressionModel::class);
    }
}
