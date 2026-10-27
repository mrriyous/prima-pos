<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** @property int|null $sale_item_id */
#[Fillable(['business_id', 'inventory_balance_id', 'inventory_transaction_line_id', 'sale_item_id', 'remaining_quantity', 'merchandise_value', 'delivery_value'])]
class InventoryCostShortfall extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return ['remaining_quantity' => 'decimal:4', 'merchandise_value' => 'decimal:2', 'delivery_value' => 'decimal:2'];
    }
}
