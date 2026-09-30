<?php

namespace App\Http\Resources;

use App\Models\PosMachine;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PosMachine */
class PosMachineOptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'location_id' => $this->location_id,
            'option_label' => $this->option_label,
        ];
    }
}
