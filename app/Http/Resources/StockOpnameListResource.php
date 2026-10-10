<?php

namespace App\Http\Resources;

use App\Models\Location;
use App\Models\StockOpname;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * A campaign row in the Stock Opname list. The controller sets the
 * `listedLocations` relation to the locations the viewer may see.
 *
 * @mixin StockOpname
 */
class StockOpnameListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Collection<int, Location> $locations */
        $locations = $this->listedLocations;
        $items = $this->locations->flatMap->items;
        $single = $locations->count() === 1 ? $locations->first() : null;

        return [
            'id' => $this->id,
            'number' => $this->number,
            'name' => $this->name,
            'scheduled_date_formatted' => $this->scheduled_date_formatted,
            'scheduled_time_formatted' => $this->scheduled_time_formatted,
            'location_name' => $single?->name ?? ($locations->isEmpty() ? null : $locations->count().' lokasi'),
            'location_code' => $single?->code ?? ($locations->isEmpty() ? null : $locations->pluck('name')->join(', ')),
            'product_count' => $items->count(),
            'counted_label' => $this->locations->isEmpty()
                ? null
                : $items->where('status', '!=', 'pending')->count().' dihitung',
            'status' => $this->status,
            'status_label' => $this->status_label,
            'created_by' => $this->creator?->name,
            'created_date_formatted' => $this->created_date_formatted,
            'created_time_formatted' => $this->created_time_formatted,
        ];
    }
}
