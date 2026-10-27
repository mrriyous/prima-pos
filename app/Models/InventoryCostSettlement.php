<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property string $merchandise_value
 * @property string $delivery_value
 */
#[Fillable(['business_id', 'inventory_cost_shortfall_id', 'receipt_transaction_line_id', 'correction_transaction_line_id', 'quantity', 'merchandise_value', 'delivery_value', 'booked_merchandise_value', 'booked_delivery_value', 'disposed_return_quantity', 'disposed_merchandise_value', 'disposed_delivery_value'])]
class InventoryCostSettlement extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;
}
