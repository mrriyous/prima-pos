<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $business_id
 * @property string $remaining_quantity
 * @property string $merchandise_value
 * @property string $delivery_value
 */
#[Fillable(['business_id', 'inventory_balance_id', 'source_transaction_line_id', 'original_quantity', 'remaining_quantity', 'original_merchandise_value', 'original_delivery_value', 'merchandise_value', 'delivery_value'])]
class InventoryCostLayer extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    protected function casts(): array
    {
        return ['original_quantity' => 'decimal:4', 'remaining_quantity' => 'decimal:4', 'original_merchandise_value' => 'decimal:2', 'original_delivery_value' => 'decimal:2', 'merchandise_value' => 'decimal:2', 'delivery_value' => 'decimal:2'];
    }
}
