<?php

namespace App\Http\Resources\Cashier;

use App\Models\HeldTransaction;
use Illuminate\Http\Request;

/**
 * A recalled cart, with the full cart state so the app can restore it.
 *
 * @mixin HeldTransaction
 */
class RecalledTransactionResource extends HeldTransactionResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'cart_state' => $this->cart_state,
        ];
    }
}
