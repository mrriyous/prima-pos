<?php

namespace App\Http\Resources\Cashier;

use App\Models\CashierShift;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashierShift */
class ShiftResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'opened_at' => $this->opened_at->toIso8601String(),
            'opening_balance' => (float) $this->opening_balance,
            'status' => $this->status,
        ];
    }
}
