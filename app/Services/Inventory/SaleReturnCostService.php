<?php

namespace App\Services\Inventory;

use App\Models\InventoryCostAllocation;
use App\Models\InventoryCostReversal;
use App\Models\InventoryCostSettlement;
use App\Models\InventoryCostShortfall;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use LogicException;

class SaleReturnCostService
{
    /**
     * Retain explicit source portions so subsequent receipts cannot reorder previous reversals.
     *
     * @return array{merchandise: float, delivery: float, total: float, uncovered_quantity: float, parts: list<array<string, int|float>>}
     */
    public function calculate(SaleItem $item, float $baseQuantity): array
    {
        $remaining = LayerCostingEngine::quantity($baseQuantity);
        $merchandise = $delivery = $uncovered = 0;
        $parts = [];
        $sources = [];
        foreach (InventoryCostAllocation::query()->where('inventory_transaction_line_id', $item->inventory_transaction_line_id)->orderBy('id')->get() as $allocation) {
            $sources[] = ['column' => 'inventory_cost_allocation_id', 'id' => $allocation->id, 'quantity' => $allocation->quantity, 'merchandise' => $allocation->merchandise_cost_total, 'delivery' => $allocation->delivery_cost_total];
        }
        foreach (InventoryCostShortfall::query()->where('sale_item_id', $item->id)->orderBy('id')->lockForUpdate()->get() as $shortfall) {
            foreach (InventoryCostSettlement::query()->where('inventory_cost_shortfall_id', $shortfall->id)->orderBy('id')->get() as $settlement) {
                $sources[] = ['column' => 'inventory_cost_settlement_id', 'id' => $settlement->id, 'quantity' => (float) $settlement->quantity - (float) $settlement->disposed_return_quantity, 'merchandise' => (float) $settlement->merchandise_value - (float) $settlement->disposed_merchandise_value, 'delivery' => (float) $settlement->delivery_value - (float) $settlement->disposed_delivery_value];
            }
            if ((float) $shortfall->remaining_quantity > 0) {
                $disposed = LayerCostingEngine::quantity(InventoryCostReversal::query()->join('sale_return_items', 'sale_return_items.id', '=', 'inventory_cost_reversals.sale_return_item_id')->where('inventory_cost_shortfall_id', $shortfall->id)->where('sale_return_items.disposition', '!=', 'sellable')->sum('inventory_cost_reversals.quantity'));
                $settledDisposed = LayerCostingEngine::quantity(InventoryCostSettlement::query()->where('inventory_cost_shortfall_id', $shortfall->id)->sum('disposed_return_quantity'));
                $quantity = LayerCostingEngine::quantity($shortfall->remaining_quantity);
                $unavailable = min($quantity, max(0, $disposed - $settledDisposed));
                $m = CostAllocation::split(LayerCostingEngine::money($shortfall->merchandise_value), [$quantity - $unavailable, $unavailable])[0];
                $d = CostAllocation::split(LayerCostingEngine::money($shortfall->delivery_value), [$quantity - $unavailable, $unavailable])[0];
                $sources[] = ['column' => 'inventory_cost_shortfall_id', 'id' => $shortfall->id, 'quantity' => ($quantity - $unavailable) / 10000, 'merchandise' => $m / 100, 'delivery' => $d / 100];
            }
        }
        foreach ($sources as $source) {
            if ($remaining === 0) {
                break;
            }
            $quantity = LayerCostingEngine::quantity($source['quantity']);
            $m = LayerCostingEngine::money($source['merchandise']);
            $d = LayerCostingEngine::money($source['delivery']);
            // Open obligations already exclude sellable-return cancellations.
            if ($source['column'] !== 'inventory_cost_shortfall_id') {
                $previous = InventoryCostReversal::query()->where($source['column'], $source['id']);
                $quantity -= LayerCostingEngine::quantity($previous->sum('quantity'));
                $m -= LayerCostingEngine::money($previous->sum('merchandise_value'));
                $d -= LayerCostingEngine::money($previous->sum('delivery_value'));
            }
            if ($quantity <= 0) {
                continue;
            }
            $take = min($remaining, $quantity);
            $partM = CostAllocation::split($m, [$take, $quantity - $take])[0];
            $partD = CostAllocation::split($d, [$take, $quantity - $take])[0];
            $parts[] = [$source['column'] => $source['id'], 'quantity' => $take / 10000, 'merchandise_value' => $partM / 100, 'delivery_value' => $partD / 100];
            $merchandise += $partM;
            $delivery += $partD;
            $remaining -= $take;
            if ($source['column'] === 'inventory_cost_shortfall_id') {
                $uncovered += $take;
            }
        }
        if ($remaining !== 0) {
            throw new LogicException('Return quantity exceeds unreversed costing source quantities.');
        }

        return ['merchandise' => $merchandise / 100, 'delivery' => $delivery / 100, 'total' => ($merchandise + $delivery) / 100, 'uncovered_quantity' => $uncovered / 10000, 'parts' => $parts];
    }

    /** @param array{parts: list<array<string, int|float>>} $cost */
    public function record(SaleReturnItem $returnItem, array $cost): void
    {
        foreach ($cost['parts'] as $part) {
            InventoryCostReversal::create(['business_id' => $returnItem->saleItem->sale->business_id, 'sale_return_item_id' => $returnItem->id, ...$part]);
        }
    }

    /** @return array{quantity: float, merchandise: float, delivery: float} */
    public function cancelShortfall(SaleItem $item, float $baseQuantity): array
    {
        $remaining = LayerCostingEngine::quantity($baseQuantity);
        $cancelled = $merchandise = $delivery = 0;
        foreach (InventoryCostShortfall::query()->where('sale_item_id', $item->id)->where('remaining_quantity', '>', 0)->orderBy('id')->lockForUpdate()->get() as $shortfall) {
            $oldQuantity = LayerCostingEngine::quantity($shortfall->remaining_quantity);
            $take = min($remaining, $oldQuantity);
            if ($take === 0) {
                break;
            }
            $m = CostAllocation::split(LayerCostingEngine::money($shortfall->merchandise_value), [$take, $oldQuantity - $take])[0];
            $d = CostAllocation::split(LayerCostingEngine::money($shortfall->delivery_value), [$take, $oldQuantity - $take])[0];
            $shortfall->update(['remaining_quantity' => ($oldQuantity - $take) / 10000, 'merchandise_value' => (LayerCostingEngine::money($shortfall->merchandise_value) - $m) / 100, 'delivery_value' => (LayerCostingEngine::money($shortfall->delivery_value) - $d) / 100]);
            $remaining -= $take;
            $cancelled += $take;
            $merchandise += $m;
            $delivery += $d;
        }
        if (! InventoryCostShortfall::query()->where('sale_item_id', $item->id)->where('remaining_quantity', '>', 0)->exists()) {
            $item->update(['costing_status' => 'final']);
        }

        return ['quantity' => $cancelled / 10000, 'merchandise' => $merchandise / 100, 'delivery' => $delivery / 100];
    }
}
