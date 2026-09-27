<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $subscription_purchase_id
 * @property string $provider
 * @property string $status
 * @property int $amount
 * @property string $currency
 * @property string|null $mayar_product_id
 * @property string|null $mayar_link
 * @property string|null $mayar_transaction_id
 * @property Carbon|null $expired_at
 * @property Carbon|null $paid_at
 */
class SubscriptionPurchasePayment extends Model
{
    use SoftDeletes;

    public const PROVIDER_MAYAR = 'mayar';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    protected $fillable = [
        'subscription_purchase_id', 'provider', 'status', 'amount', 'currency',
        'mayar_product_id', 'mayar_link', 'mayar_transaction_id', 'expired_at', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'expired_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SubscriptionPurchase, $this> */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPurchase::class, 'subscription_purchase_id');
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }
}
