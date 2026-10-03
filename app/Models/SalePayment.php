<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $sale_id
 * @property int|null $payment_method_id
 * @property string $method_code
 * @property string $method_name
 * @property bool $affects_cash_drawer
 * @property string $amount
 * @property string $amount_received
 * @property string $change_amount
 * @property string|null $reference
 * @property list<array{key: string, label: string, value: string}>|null $fields
 */
#[Fillable([
    'sale_id', 'payment_method_id', 'method_code', 'method_name', 'affects_cash_drawer',
    'amount', 'amount_received', 'change_amount', 'reference', 'fields',
])]
class SalePayment extends Model
{
    use AppActivityLog, SoftDeletes;

    protected function casts(): array
    {
        return [
            'affects_cash_drawer' => 'boolean',
            'amount' => 'decimal:2',
            'amount_received' => 'decimal:2',
            'change_amount' => 'decimal:2',
            'fields' => 'array',
        ];
    }

    /** @return BelongsTo<Sale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /**
     * Captured payment field values, filtered to non-empty entries.
     *
     * @return list<array{key: string, label: string, value: string}>
     */
    public function fieldEntries(): array
    {
        $entries = [];
        foreach ($this->fields ?? [] as $field) {
            if (! is_array($field)) {
                continue;
            }
            $value = trim((string) ($field['value'] ?? ''));
            if ($value === '') {
                continue;
            }
            $entries[] = [
                'key' => (string) ($field['key'] ?? ''),
                'label' => (string) ($field['label'] ?? ''),
                'value' => $value,
            ];
        }

        return $entries;
    }
}
