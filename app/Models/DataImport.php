<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property list<string>|null $errors */
#[Fillable([
    'business_id', 'location_id', 'created_by', 'type', 'status', 'original_filename',
    'stored_path', 'file_checksum', 'total_rows', 'processed_rows', 'success_count',
    'failed_count', 'errors', 'result_reference', 'started_at', 'completed_at', 'failed_at',
])]
class DataImport extends Model
{
    use AppActivityLog, BelongsToBusiness, HasTimezoneConversion, SoftDeletes;

    public const TYPE_PRODUCTS = 'products';

    public const TYPE_OPENING_STOCK = 'opening_stock';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    protected function casts(): array
    {
        return [
            'errors' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function getTypeLabelAttribute(): string
    {
        return $this->type === self::TYPE_PRODUCTS ? 'Produk baru' : 'Stok awal';
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_QUEUED => 'Menunggu',
            self::STATUS_PROCESSING => 'Diproses',
            self::STATUS_COMPLETED => 'Selesai',
            default => 'Gagal',
        };
    }

    public function getCreatedDateFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'd M Y', false);
    }

    public function getCreatedTimeFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'H:i', false);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class)->withTrashed();
    }
}
