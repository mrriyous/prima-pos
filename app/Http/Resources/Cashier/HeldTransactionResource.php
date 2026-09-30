<?php

namespace App\Http\Resources\Cashier;

use App\Models\HeldTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HeldTransaction */
class HeldTransactionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'held_by' => $this->relationLoaded('heldBy') ? $this->heldBy?->name : null,
            'item_count' => $this->item_count,
            'item_names' => $this->item_names,
            'total' => (float) $this->total,
            'held_at' => $this->held_at?->toIso8601String(),
        ];
    }
}
