<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Log stok masuk/keluar. Total stok keluar (type = out) per hari
 * menjadi variabel dependen Y (pemakaian bahan) pada regresi.
 */
class InventoryLog extends Model
{
    use HasFactory;

    protected $fillable = ['material_id', 'type', 'quantity', 'date', 'notes', 'import_batch_id'];

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class);
    }

    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }
}
