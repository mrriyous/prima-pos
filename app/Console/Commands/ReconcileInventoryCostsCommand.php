<?php

namespace App\Console\Commands;

use App\Models\InventoryBalance;
use App\Models\InventoryCostLayer;
use App\Models\InventoryCostShortfall;
use App\Services\Inventory\LayerCostingEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileInventoryCostsCommand extends Command
{
    protected $signature = 'inventory:reconcile-costs {business : Business id} {--location= : Store location id}';

    protected $description = 'Read-only reconciliation of receipt layers, shortfalls, and balance values';

    public function handle(): int
    {
        $failures = 0;
        $balances = InventoryBalance::withoutGlobalScopes()->where('business_id', $this->argument('business'))
            ->when($this->option('location'), fn ($query, $location) => $query->where('location_id', $location))->orderBy('id')->pluck('id');
        foreach ($balances as $id) {
            DB::transaction(function () use ($id, &$failures): void {
                $balance = InventoryBalance::withoutGlobalScopes()->whereKey($id)->lockForUpdate()->firstOrFail();
                if (! $balance->cost_layers_initialized) {
                    if ((float) $balance->quantity !== 0.0 || (float) $balance->stock_value !== 0.0) {
                        $this->error("Balance {$id}: starting stock has not been initialized into the costing ledger.");
                        $failures++;
                    }

                    return;
                }
                $layers = InventoryCostLayer::withoutGlobalScopes()->whereNull('deleted_at')->where('inventory_balance_id', $id);
                $shortfalls = InventoryCostShortfall::withoutGlobalScopes()->whereNull('deleted_at')->where('inventory_balance_id', $id);
                $quantity = LayerCostingEngine::quantity($layers->sum('remaining_quantity')) - LayerCostingEngine::quantity($shortfalls->sum('remaining_quantity'));
                $merchandise = LayerCostingEngine::money($layers->sum('merchandise_value')) - LayerCostingEngine::money($shortfalls->sum('merchandise_value'));
                $delivery = LayerCostingEngine::money($layers->sum('delivery_value')) - LayerCostingEngine::money($shortfalls->sum('delivery_value'));
                if ($quantity !== LayerCostingEngine::quantity($balance->quantity)
                    || $merchandise !== LayerCostingEngine::money($balance->merchandise_value)
                    || $delivery !== LayerCostingEngine::money($balance->delivery_value)
                    || $merchandise + $delivery !== LayerCostingEngine::money($balance->stock_value)) {
                    $this->error("Balance {$id}: quantity or cost components do not reconcile.");
                    $failures++;
                }
            });
        }
        $this->info("Checked {$balances->count()} balances; {$failures} discrepancies.");

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
