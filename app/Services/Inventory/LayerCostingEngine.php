<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryCostAllocation;
use App\Models\InventoryCostingPolicy;
use App\Models\InventoryCostLayer;
use App\Models\InventoryLayerValueAdjustment;
use App\Models\InventoryTransactionLine;
use Illuminate\Support\Facades\DB;
use LogicException;

/** Layer operations run under the caller's business and balance locks. */
class LayerCostingEngine
{
    public function receive(InventoryBalance $balance, InventoryTransactionLine $line, int $quantity, int $merchandise, int $delivery): InventoryCostLayer
    {
        $this->assertTransaction();
        if ($quantity <= 0 || $merchandise < 0 || $delivery < 0) {
            throw new LogicException('Invalid acquisition layer values.');
        }

        return InventoryCostLayer::create([
            'business_id' => $balance->business_id,
            'inventory_balance_id' => $balance->id,
            'source_transaction_line_id' => $line->id,
            'original_quantity' => self::decimal($quantity, 4),
            'remaining_quantity' => self::decimal($quantity, 4),
            'original_merchandise_value' => self::decimal($merchandise),
            'original_delivery_value' => self::decimal($delivery),
            'merchandise_value' => self::decimal($merchandise),
            'delivery_value' => self::decimal($delivery),
        ]);
    }

    /** @return array{merchandise: int, delivery: int, quantity: int} */
    public function issue(InventoryBalance $balance, InventoryTransactionLine $line, InventoryCostingPolicy $policy, int $quantity): array
    {
        $this->assertTransaction();
        if ($quantity <= 0 || (int) $policy->business_id !== (int) $balance->business_id) {
            throw new LogicException('Invalid issue or costing policy ownership.');
        }
        $layers = InventoryCostLayer::withoutGlobalScopes()->whereNull('deleted_at')
            ->where('business_id', $balance->business_id)->where('inventory_balance_id', $balance->id)
            ->where('remaining_quantity', '>', 0)->orderBy('id')->lockForUpdate()->get();
        $available = $layers->sum(fn ($layer): int => self::quantity($layer->remaining_quantity));
        if ($quantity > $available) {
            throw new LogicException('Issue exceeds available receipt layers; settle the uncovered portion through shortfalls.');
        }
        $beforeMerchandise = $layers->sum(fn ($layer): int => self::money($layer->merchandise_value));
        $beforeDelivery = $layers->sum(fn ($layer): int => self::money($layer->delivery_value));
        $remaining = $quantity;
        $allocations = [];
        foreach ($layers as $layer) {
            if ($remaining === 0) {
                break;
            }
            $oldQuantity = self::quantity($layer->remaining_quantity);
            $take = min($remaining, $oldQuantity);
            $merchandise = CostAllocation::split(self::money($layer->merchandise_value), [$take, $oldQuantity - $take])[0];
            $delivery = CostAllocation::split(self::money($layer->delivery_value), [$take, $oldQuantity - $take])[0];
            $layer->update([
                'remaining_quantity' => self::decimal($oldQuantity - $take, 4),
                'merchandise_value' => self::decimal(self::money($layer->merchandise_value) - $merchandise),
                'delivery_value' => self::decimal(self::money($layer->delivery_value) - $delivery),
            ]);
            $allocations[] = ['layer' => $layer, 'quantity' => $take, 'merchandise' => $merchandise, 'delivery' => $delivery];
            $remaining -= $take;
        }
        $isMav = $policy->method === 'mav';
        $merchandiseCost = $isMav ? CostAllocation::split($beforeMerchandise, [$quantity, $available - $quantity])[0] : array_sum(array_column($allocations, 'merchandise'));
        $deliveryCost = $isMav ? CostAllocation::split($beforeDelivery, [$quantity, $available - $quantity])[0] : array_sum(array_column($allocations, 'delivery'));
        $weights = array_column($allocations, 'quantity');
        $recognizedMerchandise = $isMav ? CostAllocation::split($merchandiseCost, $weights) : array_column($allocations, 'merchandise');
        $recognizedDelivery = $isMav ? CostAllocation::split($deliveryCost, $weights) : array_column($allocations, 'delivery');
        foreach ($allocations as $index => $allocation) {
            InventoryCostAllocation::create([
                'business_id' => $balance->business_id,
                'inventory_transaction_line_id' => $line->id,
                'inventory_cost_layer_id' => $allocation['layer']->id,
                'quantity' => self::decimal($allocation['quantity'], 4),
                'merchandise_cost_total' => self::decimal($recognizedMerchandise[$index]),
                'delivery_cost_total' => self::decimal($recognizedDelivery[$index]),
                'removed_merchandise_value' => self::decimal($allocation['merchandise']),
                'removed_delivery_value' => self::decimal($allocation['delivery']),
            ]);
        }
        if ($isMav && $available > $quantity) {
            $survivors = $layers->filter(fn ($layer): bool => self::quantity($layer->remaining_quantity) > 0)->values();
            $quantities = array_values($survivors->map(fn ($layer): int => self::quantity($layer->remaining_quantity))->all());
            $merchandiseWeights = array_values($survivors->map(fn ($layer): int => self::money($layer->merchandise_value))->all());
            $deliveryWeights = array_values($survivors->map(fn ($layer): int => self::money($layer->delivery_value))->all());
            $newMerchandise = CostAllocation::split($beforeMerchandise - $merchandiseCost, array_sum($merchandiseWeights) > 0 ? $merchandiseWeights : $quantities);
            $newDelivery = CostAllocation::split($beforeDelivery - $deliveryCost, array_sum($deliveryWeights) > 0 ? $deliveryWeights : $quantities);
            foreach ($survivors as $index => $layer) {
                $merchandiseDelta = $newMerchandise[$index] - self::money($layer->merchandise_value);
                $deliveryDelta = $newDelivery[$index] - self::money($layer->delivery_value);
                if ($merchandiseDelta === 0 && $deliveryDelta === 0) {
                    continue;
                }
                InventoryLayerValueAdjustment::create([
                    'business_id' => $balance->business_id,
                    'inventory_cost_layer_id' => $layer->id,
                    'inventory_transaction_line_id' => $line->id,
                    'inventory_costing_policy_id' => $policy->id,
                    'merchandise_delta' => self::decimal($merchandiseDelta),
                    'delivery_delta' => self::decimal($deliveryDelta),
                    'reason' => 'mav_carrying_value',
                ]);
                $layer->update(['merchandise_value' => self::decimal($newMerchandise[$index]), 'delivery_value' => self::decimal($newDelivery[$index])]);
            }
        }

        return ['merchandise' => $merchandiseCost, 'delivery' => $deliveryCost, 'quantity' => $quantity];
    }

    public static function money(float|int|string $value): int
    {
        return self::scaled($value, 2);
    }

    public static function decimal(int $value, int $places = 2): string
    {
        $absolute = abs($value);
        $factor = 10 ** $places;

        return ($value < 0 ? '-' : '').intdiv($absolute, $factor).'.'.str_pad((string) ($absolute % $factor), $places, '0', STR_PAD_LEFT);
    }

    public static function quantity(float|int|string $value): int
    {
        return self::scaled($value, 4);
    }

    private static function scaled(float|int|string $value, int $places): int
    {
        $text = is_float($value) ? number_format($value, $places, '.', '') : (string) $value;
        $negative = str_starts_with($text, '-');
        $parts = explode('.', ltrim($text, '+-'), 2);
        $fraction = substr(str_pad($parts[1] ?? '', $places, '0'), 0, $places);

        return ((int) $parts[0] * (10 ** $places) + (int) $fraction) * ($negative ? -1 : 1);
    }

    private function assertTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Costing requires a database transaction and parent-row locks.');
        }
    }
}
