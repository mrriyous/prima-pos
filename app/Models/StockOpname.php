<?php

namespace App\Models;

use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['business_id', 'name', 'notes', 'status', 'scope_type', 'include_subcategories', 'scope_data', 'assignment_mode', 'assignment_plan', 'created_by', 'scheduled_at', 'published_at', 'completed_at', 'cancelled_at'])]
class StockOpname extends Model
{
    use BelongsToBusiness;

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
