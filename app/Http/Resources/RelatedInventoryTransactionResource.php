<?php

namespace App\Http\Resources;

use App\Models\InventoryTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A stock movement listed on the document that caused it.
 *
 * @mixin InventoryTransaction
 */
class RelatedInventoryTransactionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->transaction_number,
            'type' => $this->type,
            'type_label' => $this->type_label,
            'occurred_at' => $this->occurred_at_label,
        ];
    }
}
