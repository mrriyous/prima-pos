<?php

namespace App\Traits;

use App\Models\Business;
use App\Models\Location;
use App\Models\Scopes\BusinessScope;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

trait BelongsToBusiness
{
    public static function bootBelongsToBusiness(): void
    {
        static::addGlobalScope(new BusinessScope);
        static::creating(function ($model): void {
            if ($model->business_id === null) {
                $model->business_id = app(TenantContext::class)->businessId()
                    ?? Business::query()->orderBy('id')->value('id');
            }
            if (Schema::hasColumn($model->getTable(), 'location_id') && $model->location_id === null && $model->business_id !== null) {
                $model->location_id = app(TenantContext::class)->locationId()
                    ?? Location::withoutGlobalScopes()
                        ->where('business_id', $model->business_id)
                        ->where('is_active', true)
                        ->orderBy('id')
                        ->value('id');
            }
        });
    }

    /** @return BelongsTo<Business, $this> */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
