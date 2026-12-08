<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockPrediction extends Model
{
    use HasFactory;

    protected $fillable = [
        'material_id',
        'regression_model_id',
        'user_id',
        'target_date',
        'input_values',
        'predicted_quantity',
        'current_stock',
        'recommended_order',
    ];

    protected function casts(): array
    {
        return [
            'input_values' => 'array',
        ];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function regressionModel(): BelongsTo
    {
        return $this->belongsTo(RegressionModel::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
