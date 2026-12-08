<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_ROLLED_BACK = 'rolled_back';

    /** Tanggal yang sudah ada di database dilewati. */
    public const MODE_SKIP = 'skip';

    /** Tanggal yang sudah ada di database ditimpa dengan data dari file. */
    public const MODE_OVERWRITE = 'overwrite';

    protected $fillable = [
        'user_id',
        'original_filename',
        'total_rows',
        'imported_rows',
        'skipped_rows',
        'failed_rows',
        'errors',
        'status',
        'mode',
    ];

    protected function casts(): array
    {
        return [
            'errors' => 'array',
            'total_rows' => 'integer',
            'imported_rows' => 'integer',
            'skipped_rows' => 'integer',
            'failed_rows' => 'integer',
        ];
    }

    public function canBeRolledBack(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dailySales(): HasMany
    {
        return $this->hasMany(DailySale::class);
    }

    public function inventoryLogs(): HasMany
    {
        return $this->hasMany(InventoryLog::class);
    }
}
