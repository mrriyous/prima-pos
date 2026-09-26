<?php

namespace App\Traits;

use App\Models\Location;
use App\Models\Scopes\LocationScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToLocation
{
    public static function bootBelongsToLocation(): void
    {
        static::addGlobalScope(new LocationScope);
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }
}
