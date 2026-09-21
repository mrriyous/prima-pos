<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\HeldTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin HeldTransaction */
class HeldTransactionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $state = $this->cart_state;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'held_by' => $this->whenLoaded('heldBy', fn (): ?string => $this->heldBy?->name),
            'item_count' => $this->item_count,
            'item_names' => collect($state['items'] ?? [])->pluck('name')->take(3)->values(),
            'total' => (float) $this->total,
            'total_formatted' => CashierShift::formatRupiah($this->total),
            'held_at' => $this->held_at->toIso8601String(),
            'held_at_formatted' => $this->formatLocalTime('held_at', 'd M Y, H:i'),
            'cart_state' => $this->when($request->routeIs('pos.held-transactions.recall'), $state),
        ];
    }
}
