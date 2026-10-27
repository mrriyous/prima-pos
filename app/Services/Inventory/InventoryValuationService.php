<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryCostLayer;
use App\Models\InventoryCostReversal;
use App\Models\InventoryCostSettlement;
use App\Models\InventoryCostShortfall;
use App\Models\InventoryTransactionLine;
use App\Models\SaleItem;
use App\Support\NumberFormat;
use LogicException;

class InventoryValuationService
{
    public function __construct(private readonly LayerCostingEngine $layers, private readonly InventoryCostingPolicyService $policies) {}

    /** Initialize only explicit nonzero starting balances; normal receipts always retain their own source. */
    public function initialize(InventoryBalance $balance): void
    {
        if ($balance->cost_layers_initialized) {
            return;
        }
        $quantity = LayerCostingEngine::quantity($balance->quantity);
        $value = LayerCostingEngine::money($balance->stock_value);
        if ($quantity > 0) {
            InventoryCostLayer::create([
                'business_id' => $balance->business_id, 'inventory_balance_id' => $balance->id,
                'original_quantity' => $balance->quantity, 'remaining_quantity' => $balance->quantity,
                'original_merchandise_value' => $balance->stock_value, 'original_delivery_value' => 0,
                'merchandise_value' => $balance->stock_value, 'delivery_value' => 0,
            ]);
        } elseif ($quantity < 0) {
            throw new LogicException('A negative opening balance requires an explicit source shortfall.');
        }
        $balance->update(['cost_layers_initialized' => true, 'merchandise_value' => $value / 100, 'delivery_value' => 0]);
        $balance->forceFill(['last_merchandise_unit_cost' => $balance->average_cost, 'last_delivery_unit_cost' => 0, 'has_cost_basis' => $quantity > 0])->save();
    }

    /** Post the signed movement; caller holds the policy/balance locks. */
    public function post(InventoryBalance $balance, InventoryTransactionLine $line, int $delivery = 0, ?SaleItem $returnItem = null, float $uncoveredQuantity = 0): void
    {
        $policy = $this->policies->lockedCurrent($balance->business_id);
        $quantity = LayerCostingEngine::quantity($line->base_quantity);
        $merchandise = 0;
        $deliveryCost = 0;
        $correctionLines = [];
        if ($quantity > 0) {
            $merchandise = LayerCostingEngine::money($line->total_cost);
            $deliveryCost = $delivery;
            $remaining = $quantity;
            $shortfalls = InventoryCostShortfall::query()->where('inventory_balance_id', $balance->id)->where('remaining_quantity', '>', 0)->orderBy('id')->lockForUpdate()->get();
            $remainingMerchandise = $merchandise;
            $remainingDelivery = $deliveryCost;
            if ($returnItem !== null && $uncoveredQuantity > 0) {
                $cancelled = app(SaleReturnCostService::class)->cancelShortfall($returnItem, $uncoveredQuantity);
                $remaining -= LayerCostingEngine::quantity($cancelled['quantity']);
                $remainingMerchandise -= LayerCostingEngine::money($cancelled['merchandise']);
                $remainingDelivery -= LayerCostingEngine::money($cancelled['delivery']);
                $shortfalls = collect();
            }
            foreach ($shortfalls as $shortfall) {
                if ($remaining === 0) {
                    break;
                }
                $oldQuantity = LayerCostingEngine::quantity($shortfall->remaining_quantity);
                $take = min($remaining, $oldQuantity);
                $actualMerchandise = CostAllocation::split($remainingMerchandise, [$take, $remaining - $take])[0];
                $actualDelivery = CostAllocation::split($remainingDelivery, [$take, $remaining - $take])[0];
                $bookedMerchandise = CostAllocation::split(LayerCostingEngine::money($shortfall->merchandise_value), [$take, $oldQuantity - $take])[0];
                $bookedDelivery = CostAllocation::split(LayerCostingEngine::money($shortfall->delivery_value), [$take, $oldQuantity - $take])[0];
                // The correction belongs to this receipt posting date and original issue provenance.
                $correction = $line->transaction->replicate();
                $correction->fill(['transaction_number' => 'COST-'.str()->uuid(), 'type' => 'cost_correction', 'reference_type' => InventoryCostShortfall::class, 'reference_id' => $shortfall->id, 'source_location_id' => $balance->inventory_location_id, 'destination_location_id' => null, 'idempotency_key' => null, 'occurred_at' => now(), 'notes' => 'Selisih HPP: '.NumberFormat::quantity($take / 10000).' '.$balance->product->unit.' terjual sebelum diterima'.($line->transaction->notes ? ' ('.$line->transaction->notes.')' : '')]);
                $correction->save();
                $correctionLine = $correction->lines()->create([
                    'product_id' => $balance->product_id, 'quantity' => 0, 'base_quantity' => 0,
                    'unit_cost' => round((($actualMerchandise - $bookedMerchandise) + ($actualDelivery - $bookedDelivery)) / 100 / ($take / 10000), 4), 'total_cost' => -(($actualMerchandise - $bookedMerchandise) + ($actualDelivery - $bookedDelivery)) / 100,
                    'merchandise_cost_total' => -($actualMerchandise - $bookedMerchandise) / 100,
                    'delivery_cost_total' => -($actualDelivery - $bookedDelivery) / 100,
                    'inventory_costing_policy_id' => $policy->id, 'costing_method' => $policy->method,
                    'balance_quantity_after' => $balance->quantity, 'average_cost_after' => $balance->average_cost,
                ]);
                $correctionLines[] = $correctionLine;
                $disposedQuantity = LayerCostingEngine::quantity(InventoryCostReversal::query()
                    ->join('sale_return_items', 'sale_return_items.id', '=', 'inventory_cost_reversals.sale_return_item_id')
                    ->where('inventory_cost_shortfall_id', $shortfall->id)->where('sale_return_items.disposition', '!=', 'sellable')
                    ->sum('inventory_cost_reversals.quantity'));
                $alreadyDisposed = LayerCostingEngine::quantity(InventoryCostSettlement::query()->where('inventory_cost_shortfall_id', $shortfall->id)->sum('disposed_return_quantity'));
                $disposed = min($take, max(0, $disposedQuantity - $alreadyDisposed));
                InventoryCostSettlement::create([
                    'business_id' => $balance->business_id, 'inventory_cost_shortfall_id' => $shortfall->id,
                    'receipt_transaction_line_id' => $line->id, 'correction_transaction_line_id' => $correctionLine->id,
                    'quantity' => $take / 10000, 'merchandise_value' => $actualMerchandise / 100, 'delivery_value' => $actualDelivery / 100,
                    'booked_merchandise_value' => $bookedMerchandise / 100, 'booked_delivery_value' => $bookedDelivery / 100,
                    'disposed_return_quantity' => $disposed / 10000,
                    'disposed_merchandise_value' => CostAllocation::split($actualMerchandise, [$disposed, $take - $disposed])[0] / 100,
                    'disposed_delivery_value' => CostAllocation::split($actualDelivery, [$disposed, $take - $disposed])[0] / 100,
                ]);
                $shortfall->update([
                    'remaining_quantity' => ($oldQuantity - $take) / 10000,
                    'merchandise_value' => (LayerCostingEngine::money($shortfall->merchandise_value) - $bookedMerchandise) / 100,
                    'delivery_value' => (LayerCostingEngine::money($shortfall->delivery_value) - $bookedDelivery) / 100,
                ]);
                if ($shortfall->sale_item_id !== null && ! InventoryCostShortfall::query()->where('sale_item_id', $shortfall->sale_item_id)->where('remaining_quantity', '>', 0)->exists()) {
                    SaleItem::query()->whereKey($shortfall->sale_item_id)->firstOrFail()->update(['costing_status' => 'final']);
                }
                $remaining -= $take;
                $remainingMerchandise -= $actualMerchandise;
                $remainingDelivery -= $actualDelivery;
            }
            if ($remaining > 0) {
                $this->layers->receive($balance, $line, $remaining, $remainingMerchandise, $remainingDelivery);
            }
        } elseif ($quantity < 0) {
            $required = -$quantity;
            $available = LayerCostingEngine::quantity(InventoryCostLayer::query()->where('inventory_balance_id', $balance->id)->sum('remaining_quantity'));
            $covered = min($required, $available);
            if ($covered > 0) {
                $cost = $this->layers->issue($balance, $line, $policy, $covered);
                $merchandise = $cost['merchandise'];
                $deliveryCost = $cost['delivery'];
            }
            if ($covered < $required) {
                $missing = $required - $covered;
                $provisionalMerchandise = $covered > 0 ? CostAllocation::proportion($merchandise, $missing, $covered) : LayerCostingEngine::money(($missing / 10000) * ($balance->has_cost_basis ? (float) $balance->last_merchandise_unit_cost : (float) $balance->product->cost_price));
                $provisionalDelivery = $covered > 0 ? CostAllocation::proportion($deliveryCost, $missing, $covered) : LayerCostingEngine::money(($missing / 10000) * (float) $balance->last_delivery_unit_cost);
                InventoryCostShortfall::create([
                    'business_id' => $balance->business_id, 'inventory_balance_id' => $balance->id,
                    'inventory_transaction_line_id' => $line->id, 'remaining_quantity' => $missing / 10000,
                    'merchandise_value' => $provisionalMerchandise / 100, 'delivery_value' => $provisionalDelivery / 100,
                ]);
                $merchandise += $provisionalMerchandise;
                $deliveryCost += $provisionalDelivery;
            }
            $merchandise = -$merchandise;
            $deliveryCost = -$deliveryCost;
        }
        $open = InventoryCostLayer::query()->where('inventory_balance_id', $balance->id);
        $short = InventoryCostShortfall::query()->where('inventory_balance_id', $balance->id);
        $newQuantity = (LayerCostingEngine::quantity($open->sum('remaining_quantity')) - LayerCostingEngine::quantity($short->sum('remaining_quantity'))) / 10000;
        $newMerchandiseMinor = LayerCostingEngine::money($open->sum('merchandise_value')) - LayerCostingEngine::money($short->sum('merchandise_value'));
        $newDeliveryMinor = LayerCostingEngine::money($open->sum('delivery_value')) - LayerCostingEngine::money($short->sum('delivery_value'));
        $newMerchandise = $newMerchandiseMinor / 100;
        $newDelivery = $newDeliveryMinor / 100;
        $value = round($newMerchandise + $newDelivery, 2);
        $average = $newQuantity != 0 ? round($value / $newQuantity, 4) : (float) $balance->average_cost;
        $balance->update(['quantity' => $newQuantity, 'merchandise_value' => LayerCostingEngine::decimal($newMerchandiseMinor), 'delivery_value' => LayerCostingEngine::decimal($newDeliveryMinor), 'stock_value' => LayerCostingEngine::decimal($newMerchandiseMinor + $newDeliveryMinor), 'average_cost' => $average]);
        if ($newQuantity > 0) {
            $balance->forceFill(['last_merchandise_unit_cost' => round($newMerchandise / $newQuantity, 4), 'last_delivery_unit_cost' => round($newDelivery / $newQuantity, 4), 'has_cost_basis' => true])->save();
        } elseif ($quantity > 0) {
            $balance->forceFill(['last_merchandise_unit_cost' => round(($merchandise / 100) / ($quantity / 10000), 4), 'last_delivery_unit_cost' => round(($deliveryCost / 100) / ($quantity / 10000), 4), 'has_cost_basis' => true])->save();
        }
        $total = ($merchandise + $deliveryCost) / 100;
        $line->update([
            'inventory_costing_policy_id' => $policy->id, 'costing_method' => $policy->method,
            'merchandise_cost_total' => LayerCostingEngine::decimal($merchandise), 'delivery_cost_total' => LayerCostingEngine::decimal($deliveryCost),
            'total_cost' => LayerCostingEngine::decimal($merchandise + $deliveryCost), 'unit_cost' => $quantity != 0 ? round($total / ($quantity / 10000), 4) : 0,
            'balance_quantity_after' => $newQuantity, 'average_cost_after' => $average,
        ]);
        foreach ($correctionLines as $correctionLine) {
            $correctionLine->update(['balance_quantity_after' => $newQuantity, 'average_cost_after' => $average]);
        }
    }
}
