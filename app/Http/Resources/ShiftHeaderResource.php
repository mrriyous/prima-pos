<?php

namespace App\Http\Resources;

use App\Models\CashierShift;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashierShift */
class ShiftHeaderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $request->user();
        $canSeeExpected = $user instanceof User && Access::allows($user, Access::SUPERVISE_SHIFTS);

        return [
            'id' => $this->id,
            'cashier_name' => $this->whenLoaded('cashier', fn (): ?string => $this->cashier?->name),
            'pos_machine_name' => $this->whenLoaded('posMachine', fn (): ?string => $this->posMachine?->name),
            'opened_at_short' => $this->getLocalTime('opened_at', format: 'H:i'),
            'opened_at_iso' => $this->opened_at->toIso8601String(),
            'opening_balance_formatted' => CashierShift::formatRupiah($this->opening_balance),
            'expected_balance_formatted' => $canSeeExpected ? CashierShift::formatRupiah($this->expected_balance) : null,
        ];
    }
}
