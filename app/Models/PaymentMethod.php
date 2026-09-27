<?php

namespace App\Models;

use App\Traits\AppActivityLog;
use App\Traits\BelongsToBusiness;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property bool $is_system
 * @property bool $affects_cash_drawer
 * @property bool $is_active
 * @property int $sort_order
 * @property array<mixed>|null $fields Raw JSON; read through normalizedFields()
 */
#[Fillable([
    'code',
    'business_id',
    'name',
    'is_system',
    'affects_cash_drawer',
    'is_active',
    'sort_order',
    'fields',
])]
class PaymentMethod extends Model
{
    use AppActivityLog, BelongsToBusiness, SoftDeletes;

    public const CODE_CASH = 'cash';

    public const CODE_QRIS = 'qris';

    public const CODE_TRANSFER = 'transfer';

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'affects_cash_drawer' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'fields' => 'array',
        ];
    }

    public function isCash(): bool
    {
        return $this->code === self::CODE_CASH || $this->affects_cash_drawer;
    }

    public function isImmutable(): bool
    {
        return $this->is_system && $this->code === self::CODE_CASH;
    }

    /** @return list<array{key: string, label: string, required: bool}> */
    public function normalizedFields(): array
    {
        $fields = [];
        foreach ($this->fields ?? [] as $field) {
            if (! is_array($field)) {
                continue;
            }
            $key = trim((string) ($field['key'] ?? ''));
            $label = trim((string) ($field['label'] ?? ''));
            if ($key === '' || $label === '') {
                continue;
            }
            $fields[] = [
                'key' => $key,
                'label' => $label,
                'required' => (bool) ($field['required'] ?? false),
            ];
        }

        return $fields;
    }

    /** @param  Builder<static>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<static>  $query */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /** @return array<string, mixed> */
    public function toCheckoutArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'affects_cash_drawer' => $this->affects_cash_drawer,
            'sort_order' => $this->sort_order,
            'fields' => $this->normalizedFields(),
        ];
    }

    /** @return array<string, mixed> */
    public function toSettingsArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'is_system' => $this->is_system,
            'is_immutable' => $this->isImmutable(),
            'affects_cash_drawer' => $this->affects_cash_drawer,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'fields' => $this->normalizedFields(),
            'field_count' => count($this->normalizedFields()),
            'field_summary' => $this->field_summary,
            'status_label' => $this->status_label,
        ];
    }

    public function getStatusLabelAttribute(): string
    {
        return $this->is_active ? 'Aktif' : 'Nonaktif';
    }

    public function getFieldSummaryAttribute(): string
    {
        if ($this->affects_cash_drawer) {
            return 'Uang diterima + kembalian';
        }

        $fields = $this->normalizedFields();
        if ($fields === []) {
            return 'Tanpa field tambahan';
        }

        return collect($fields)
            ->map(fn (array $field): string => $field['label'].' ('.($field['required'] ? 'wajib' : 'opsional').')')
            ->implode(', ');
    }
}
