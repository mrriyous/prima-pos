<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One SQL export of the database. A row without `completed_at` is a download
 * that is still streaming or was cut off before the file was complete.
 *
 * @property int $id
 * @property int $created_by
 * @property string $file_name
 * @property int|null $table_count
 * @property int|null $row_count
 * @property int|null $size_bytes
 * @property Carbon|null $completed_at
 * @property Carbon $created_at
 * @property User $creator
 * @property-read string $status
 * @property-read string $status_label
 * @property-read string|null $size_label
 * @property-read string|null $row_count_label
 * @property-read string $created_date_formatted
 * @property-read string $created_time_formatted
 */
#[Fillable(['business_id', 'created_by', 'file_name', 'table_count', 'row_count', 'size_bytes', 'completed_at'])]
class DatabaseBackup extends Model
{
    use AppActivityLog, BelongsToBusiness, HasTimezoneConversion, SoftDeletes;

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_INCOMPLETE = 'incomplete';

    /** How long an unfinished export is still treated as streaming. */
    private const PROCESSING_MINUTES = 15;

    protected function casts(): array
    {
        return ['completed_at' => 'datetime'];
    }

    public function getStatusAttribute(): string
    {
        if ($this->completed_at !== null) {
            return self::STATUS_COMPLETED;
        }

        return $this->created_at->gt(now()->subMinutes(self::PROCESSING_MINUTES))
            ? self::STATUS_PROCESSING
            : self::STATUS_INCOMPLETE;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_PROCESSING => 'Diproses',
            default => 'Tidak selesai',
        };
    }

    public function getSizeLabelAttribute(): ?string
    {
        if ($this->size_bytes === null) {
            return null;
        }

        $units = ['B', 'KB', 'MB', 'GB'];
        $size = (float) $this->size_bytes;
        $unit = 0;
        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return number_format($size, $unit === 0 ? 0 : 1, ',', '.').' '.$units[$unit];
    }

    public function getRowCountLabelAttribute(): ?string
    {
        return $this->row_count === null ? null : number_format($this->row_count, 0, ',', '.');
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
}
