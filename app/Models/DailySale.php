<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Data penjualan harian = variabel independen regresi.
 *  X1 = total_portions  (jumlah porsi terjual)
 *  X2 = total_customers (jumlah pelanggan)
 */
class DailySale extends Model
{
    use HasFactory;

    protected $fillable = ['date', 'total_portions', 'total_sales', 'total_customers', 'import_batch_id'];

    protected function casts(): array
    {
        return [
            'total_portions' => 'integer',
            'total_customers' => 'integer',
            'total_sales' => 'decimal:2',
        ];
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }
}
