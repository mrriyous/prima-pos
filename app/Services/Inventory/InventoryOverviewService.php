<?php

namespace App\Services\Inventory;

use App\Models\CashierShift;
use App\Models\InventoryBalance;

class InventoryOverviewService
{
    /**
     * Store-wide stock health for the active location, independent of table filters.
     *
     * @return array{product_count: int, total_value_label: string, low_stock_count: int, out_of_stock_count: int}
     */
    public function stats(): array
    {
        return [
            'product_count' => InventoryBalance::query()->forProducts()->count(),
            'total_value_label' => CashierShift::formatRupiah(InventoryBalance::query()->forProducts()->sum('stock_value')),
            'low_stock_count' => InventoryBalance::query()->forProducts()->lowStock()->count(),
            'out_of_stock_count' => InventoryBalance::query()->forProducts()->outOfStock()->count(),
        ];
    }

    /**
     * Status tabs with counts that follow the current search and category.
     *
     * @return list<array{value: string, label: string, count: int}>
     */
    public function statusTabs(?string $search, ?string $category): array
    {
        $tabs = [];
        foreach (InventoryBalance::STATUSES as $value => $label) {
            $tabs[] = [
                'value' => $value,
                'label' => $label,
                'count' => InventoryBalance::query()->forProducts($search, $category)->withStockStatus($value)->count(),
            ];
        }

        return $tabs;
    }
}
