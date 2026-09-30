<?php

namespace App\Http\Resources\Cashier;

use App\Models\PosMachine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Which machine, business and store a cashier device is assigned to.
 *
 * @mixin PosMachine
 */
class DeviceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'pos_machine' => ['id' => $this->id, 'name' => $this->name, 'code' => $this->code],
            'business' => BusinessResource::make($this->business)->resolve($request),
            'location' => LocationResource::make($this->assignedLocation())->resolve($request),
            'assigned_at' => $this->device_assigned_at?->toIso8601String(),
        ];
    }
}
