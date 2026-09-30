<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class StaffResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $allLocations = $this->coversAllLocations();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'email' => $this->email,
            'phone' => $this->phone,
            'date_of_birth' => $this->date_of_birth?->format('Y-m-d'),
            'gender' => $this->gender,
            'address' => $this->address,
            'city' => $this->city,
            'post_code' => $this->post_code,
            'avatar_url' => $this->avatar_url,
            'initials' => $this->initials,
            'role' => $this->role,
            'role_label' => $this->role_label,
            'assigned_to_all_locations' => $allLocations,
            'location_ids' => $allLocations ? [] : $this->locations->pluck('id')->all(),
            'location_names' => $allLocations ? [] : $this->locations->pluck('name')->all(),
            'is_active' => $this->is_active,
            'status_label' => $this->status_label,
            'has_open_shift' => $this->open_shifts_count > 0,
            'joined_at' => $this->formatLocalTime('created_at', 'd M Y'),
            'is_current_user' => $this->resource->is($request->user()),
        ];
    }
}
