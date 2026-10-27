<?php

namespace App\Http\Resources;

use App\Models\InventoryCostingPolicy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InventoryCostingPolicy */
class InventoryCostingPolicyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'method' => $this->method, 'method_label' => $this->method_label, 'effective_at_label' => $this->effective_at_label];
    }
}
