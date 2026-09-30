<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class CashierOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'username' => $this->username,
            'location_id' => $this->location_id,
            'avatar_url' => $this->avatar_url,
            'initials' => $this->initials,
            'is_active' => $this->is_active,
        ];
    }
}
