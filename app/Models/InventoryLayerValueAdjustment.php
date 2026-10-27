<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['business_id', 'inventory_cost_layer_id', 'inventory_transaction_line_id', 'inventory_costing_policy_id', 'merchandise_delta', 'delivery_delta', 'reason'])]
class InventoryLayerValueAdjustment extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return ['merchandise_delta' => 'decimal:2', 'delivery_delta' => 'decimal:2'];
    }
}
