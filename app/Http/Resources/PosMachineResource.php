<?php

namespace App\Http\Resources;

use App\Models\PosMachine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PosMachine */
class PosMachineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'location_id' => $this->location_id,
            'location_name' => $this->location?->name,
            'assigned_users_only' => $this->assigned_users_only,
            'user_ids' => $this->assigned_users_only ? $this->users->pluck('id')->all() : [],
            'access_summary' => $this->access_summary,
            'has_open_shift' => $this->openShift !== null,
            'open_shift_operator' => $this->openShift?->cashier?->name,
            'has_supervisor_pin' => $this->has_supervisor_pin,
            'supervisor_pin_changed_label' => $this->formatLocalTime('supervisor_pin_changed_at', 'd M Y, H:i'),
            'has_device_token' => $this->has_device_token,
            'device_token_label' => $this->device_token_label,
            'device_connection_label' => $this->device_connection_label,
            'device_validity_label' => $this->device_validity_label,
        ];
    }
}
