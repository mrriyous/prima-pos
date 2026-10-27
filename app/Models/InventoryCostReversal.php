<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['business_id', 'sale_return_item_id', 'inventory_cost_allocation_id', 'inventory_cost_settlement_id', 'inventory_cost_shortfall_id', 'quantity', 'merchandise_value', 'delivery_value'])]
class InventoryCostReversal extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;
}
