<?php

namespace App\Services\Sales;

use App\Models\Business;
use App\Models\InventoryCostShortfall;
use App\Models\Location;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Inventory\InventoryCostingPolicyService;
use App\Services\Inventory\InventoryService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Checkout only records sales; this deducts their stock afterwards so syncing
 * stays fast. Runs every minute and before any return touches a sale.
 */
class SaleStockProcessor
{
    public function __construct(private readonly InventoryService $inventory) {}

    /** @return array{sales: int, items: int, failed: int} */
    public function processPending(int $batchSize = 100, float $maxSeconds = 50): array
    {
        $startedAt = microtime(true);
        $result = ['sales' => 0, 'items' => 0, 'failed' => 0];
        $failedSaleIds = [];

        do {
            $saleIds = SaleItem::query()
                ->where('stock_processed', false)
                ->whereNotIn('sale_id', $failedSaleIds)
                ->distinct()
                ->orderBy('sale_id')
                ->limit($batchSize)
                ->pluck('sale_id');

            foreach ($saleIds as $saleId) {
                $sale = Sale::withoutGlobalScopes()->find($saleId);
                if (! $sale instanceof Sale) {
                    $failedSaleIds[] = $saleId;
                    $result['failed']++;

                    continue;
                }
                try {
                    $result['items'] += $this->process($sale);
                    $result['sales']++;
                } catch (Throwable $exception) {
                    report($exception);
                    $failedSaleIds[] = $saleId;
                    $result['failed']++;
                }
            }
        } while ($saleIds->isNotEmpty() && microtime(true) - $startedAt < $maxSeconds);

        return $result;
    }

    /** Deducts stock for every unprocessed item of the sale and returns how many were processed. */
    public function process(Sale $sale): int
    {
        return DB::transaction(function () use ($sale): int {
            app(InventoryCostingPolicyService::class)->lockedCurrent($sale->business_id);
            $items = SaleItem::query()
                ->where('sale_id', $sale->id)
                ->where('stock_processed', false)
                ->lockForUpdate()
                ->get();
            if ($items->isEmpty()) {
                return 0;
            }

            $cashier = User::withoutGlobalScopes()->findOrFail($sale->user_id);
            $deduct = function () use ($items, $sale, $cashier): void {
                $location = $this->inventory->locationFor($sale->location_id);
                foreach ($items as $item) {
                    $product = Product::withoutGlobalScopes()->findOrFail($item->product_id);
                    $issued = $this->inventory->issueSold(
                        $cashier,
                        $product,
                        $location,
                        $item->product_unit_id,
                        (float) $item->quantity,
                        (float) $item->quantity_in_base_unit,
                        0,
                        'Penjualan '.$sale->invoice_number,
                        $sale,
                        $sale->completed_at,
                    );
                    $shortfalls = InventoryCostShortfall::query()->where('inventory_transaction_line_id', $issued['transaction']->lines->first()->id);
                    foreach ($shortfalls->get() as $shortfall) {
                        $shortfall->update(['sale_item_id' => $item->id]);
                    }
                    $item->update([
                        'unit_cost' => $issued['unit_cost'],
                        'cost_total' => $issued['total_cost'],
                        'gross_profit' => round((float) $item->net_subtotal - $issued['total_cost'], 2),
                        'merchandise_cost_total' => $issued['merchandise_cost_total'],
                        'delivery_cost_total' => $issued['delivery_cost_total'],
                        'costing_method' => $issued['costing_method'],
                        'inventory_costing_policy_id' => $issued['inventory_costing_policy_id'],
                        'costing_status' => $shortfalls->where('remaining_quantity', '>', 0)->exists() ? 'provisional' : 'final',
                        'costed_at' => now(),
                        'stock_processed' => true,
                        'stock_processed_at' => now(),
                    ]);
                    $item->forceFill(['inventory_transaction_line_id' => $issued['transaction']->lines->first()->id])->save();
                }
            };

            $business = $sale->business_id === null ? null : Business::query()->find($sale->business_id);
            $previousUser = Auth::user();
            Auth::setUser($cashier);
            try {
                if ($business instanceof Business) {
                    $location = $sale->location_id === null ? null : Location::withoutGlobalScopes()->find($sale->location_id);
                    app(TenantContext::class)->runAs($business, $location, $deduct);
                } else {
                    $deduct();
                }
            } finally {
                if ($previousUser !== null) {
                    Auth::setUser($previousUser);
                } else {
                    Auth::forgetUser();
                }
            }

            return $items->count();
        });
    }
}
