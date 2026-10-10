<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['business_id', 'number', 'name', 'notes', 'status', 'scope_type', 'include_subcategories', 'scope_data', 'assignment_mode', 'assignment_plan', 'created_by', 'scheduled_at', 'published_at', 'completed_at', 'cancelled_at'])]
class StockOpname extends Model
{
    use BelongsToBusiness, HasTimezoneConversion;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_CANCELLED = 'cancelled';

    protected function casts(): array
    {
        return [
            'include_subcategories' => 'boolean',
            'scope_data' => 'array',
            'assignment_plan' => 'array',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Belum Dipublikasikan',
            self::STATUS_PUBLISHED => 'Dipublikasikan',
            self::STATUS_IN_PROGRESS => 'Berlangsung',
            self::STATUS_COMPLETED => 'Selesai',
            self::STATUS_CANCELLED => 'Dibatalkan',
            default => $this->status,
        };
    }

    public function getScheduledAtLabelAttribute(): ?string
    {
        return $this->formatLocalTime('scheduled_at', 'd/m/Y H:i', false);
    }

    public function getScheduledDateFormattedAttribute(): ?string
    {
        return $this->formatLocalTime('scheduled_at', 'd M Y', false);
    }

    public function getScheduledTimeFormattedAttribute(): ?string
    {
        return $this->formatLocalTime('scheduled_at', 'H:i', false);
    }

    public function getCreatedAtLabelAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'd/m/Y H:i', false);
    }

    public function getCreatedDateFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'd M Y', false);
    }

    public function getCreatedTimeFormattedAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'H:i', false);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function locations(): HasMany
    {
        return $this->hasMany(StockOpnameLocation::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(StockOpnameAuditLog::class);
    }
}
