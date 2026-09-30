<?php

namespace App\Http\Resources;

use App\Models\Location;
use App\Support\LocationOpeningHours;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Location */
class BusinessLocationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'address' => $this->address,
            'city' => $this->city,
            'zip_code' => $this->zip_code,
            'country' => $this->country,
            'phone' => $this->phone,
            'email' => $this->email,
            'timezone' => $this->timezone,
            'opening_hours' => LocationOpeningHours::normalize($this->opening_hours),
            'is_active' => $this->is_active,
            'status_label' => $this->status_label,
            'address_line' => $this->address_line,
            'initial' => $this->initial,
            'users_count' => $this->users_count,
            'pos_machines_count' => $this->pos_machines_count,
        ];
    }
}
