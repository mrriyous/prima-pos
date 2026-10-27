<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $merchandise_cost_total
 * @property string $delivery_cost_total
 */
#[Fillable(['business_id', 'inventory_transaction_line_id', 'inventory_cost_layer_id', 'quantity', 'merchandise_cost_total', 'delivery_cost_total', 'removed_merchandise_value', 'removed_delivery_value'])]
class InventoryCostAllocation extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'merchandise_cost_total' => 'decimal:2', 'delivery_cost_total' => 'decimal:2', 'removed_merchandise_value' => 'decimal:2', 'removed_delivery_value' => 'decimal:2'];
    }
}
