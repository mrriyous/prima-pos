<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\CashMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashMovement */
class CashMovementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'amount' => (float) $this->amount,
            'amount_formatted' => CashierShift::formatRupiah($this->amount),
            'reason' => $this->reason,
            'occurred_at_formatted' => $this->occurred_at_formatted,
            'user_name' => $this->whenLoaded('user', fn (): ?string => $this->user?->name),
        ];
    }
}
