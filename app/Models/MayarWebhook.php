<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string|null $event
 * @property string|null $mayar_product_id
 * @property string|null $mayar_transaction_id
 * @property array<string, mixed>|null $payload
 * @property string $status
 * @property Carbon|null $processed_at
 * @property string|null $error_message
 */
class MayarWebhook extends Model
{
    use SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSED = 'processed';

    public const STATUS_IGNORED = 'ignored';

    public const STATUS_FAILED = 'failed';

    public const EVENT_PAYMENT_RECEIVED = 'payment.received';

    protected $fillable = [
        'event', 'mayar_product_id', 'mayar_transaction_id', 'payload',
        'status', 'processed_at', 'error_message',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    /** @param  Builder<MayarWebhook>  $query */
    public function scopePending(Builder $query): void
    {
        $query->where('status', self::STATUS_PENDING);
    }

    public function markProcessed(): void
    {
        $this->update([
            'status' => self::STATUS_PROCESSED,
            'processed_at' => now(),
            'error_message' => null,
        ]);
    }

    public function markIgnored(?string $reason = null): void
    {
        $this->update([
            'status' => self::STATUS_IGNORED,
            'processed_at' => now(),
            'error_message' => $reason,
        ]);
    }

    public function markFailed(string $message): void
    {
        $this->update([
            'status' => self::STATUS_FAILED,
            'processed_at' => now(),
            'error_message' => $message,
        ]);
    }
}
