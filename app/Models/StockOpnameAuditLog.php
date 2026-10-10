<?php

namespace App\Models;

use App\Traits\HasTimezoneConversion;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stock_opname_id', 'actor_id', 'action', 'entity_type', 'entity_id', 'before_json', 'after_json', 'created_at'])]
class StockOpnameAuditLog extends Model
{
    use HasTimezoneConversion;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['before_json' => 'array', 'after_json' => 'array', 'created_at' => 'datetime'];
    }

    public function stockOpname(): BelongsTo
    {
        return $this->belongsTo(StockOpname::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->withTrashed();
    }

    public function getActionLabelAttribute(): string
    {
        return match ($this->action) {
            'created' => 'Campaign dibuat',
            'updated' => 'Campaign diperbarui',
            'published' => 'Campaign dipublikasikan',
            'recount_requested' => 'Recount diminta',
            'assignment_reassigned' => 'Tugas dialihkan',
            'approved_and_posted' => 'Disetujui dan stok diposting',
            'location_cancelled' => 'Lokasi dibatalkan',
            'cancelled' => 'Campaign dibatalkan',
            default => $this->action,
        };
    }

    public function getCreatedAtLabelAttribute(): string
    {
        return (string) $this->formatLocalTime('created_at', 'd/m/Y H:i', false);
    }
}
