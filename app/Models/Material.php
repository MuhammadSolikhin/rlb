<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Material extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'name', 'unit', 'min_stock'];

    protected function casts(): array
    {
        return [
            'min_stock' => 'decimal:2',
        ];
    }

    /**
     * Tambahkan kolom total_in dan total_out (jumlah stok masuk/keluar) ke query.
     */
    public function scopeWithStockTotals(Builder $query): Builder
    {
        return $query
            ->withSum(['inventoryLogs as total_in' => fn ($q) => $q->where('type', 'in')], 'quantity')
            ->withSum(['inventoryLogs as total_out' => fn ($q) => $q->where('type', 'out')], 'quantity');
    }

    /**
     * Stok saat ini = total masuk - total keluar.
     * Memakai hasil withStockTotals() bila sudah dimuat, selain itu dihitung langsung.
     */
    public function currentStock(): float
    {
        if (array_key_exists('total_in', $this->attributes)) {
            $in = (float) ($this->attributes['total_in'] ?? 0);
            $out = (float) ($this->attributes['total_out'] ?? 0);
        } else {
            $in = (float) $this->inventoryLogs()->where('type', 'in')->sum('quantity');
            $out = (float) $this->inventoryLogs()->where('type', 'out')->sum('quantity');
        }

        return round($in - $out, 2);
    }

    public function isBelowMinimumStock(): bool
    {
        return $this->currentStock() < (float) $this->min_stock;
    }

    public function inventoryLogs(): HasMany
    {
        return $this->hasMany(InventoryLog::class);
    }

    public function stockPredictions(): HasMany
    {
        return $this->hasMany(StockPrediction::class);
    }

    public function regressionModels(): HasMany
    {
        return $this->hasMany(RegressionModel::class);
    }

    /**
     * Model regresi yang sedang dipakai untuk prediksi bahan ini.
     */
    public function activeRegressionModel(): HasOne
    {
        return $this->hasOne(RegressionModel::class)
            ->ofMany(['id' => 'max'], fn ($query) => $query->where('is_active', true));
    }
}
