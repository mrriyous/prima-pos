<?php

namespace App\Services\Sales;

use App\Models\Business;
use App\Models\Location;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Support\TenantContext;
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
                    // Sales recorded before checkout captured the cost still carry zero.
                    $unitCost = (float) $item->unit_cost > 0
                        ? (float) $item->unit_cost
                        : $this->inventory->saleCost($product, $sale->location_id, $sale->completed_at);
                    $issued = $this->inventory->issueSold(
                        $cashier,
                        $product,
                        $location,
                        $item->product_unit_id,
                        (float) $item->quantity,
                        (float) $item->quantity_in_base_unit,
                        $unitCost,
                        'Penjualan '.$sale->invoice_number,
                        $sale,
                        $sale->completed_at,
                    );
                    $item->update([
                        ...SaleItem::costSnapshot((float) $item->quantity_in_base_unit, $issued['unit_cost'], (float) $item->net_subtotal),
                        'stock_processed' => true,
                        'stock_processed_at' => now(),
                    ]);
                }
            };

            $business = $sale->business_id === null ? null : Business::query()->find($sale->business_id);
            if ($business instanceof Business) {
                $location = $sale->location_id === null ? null : Location::withoutGlobalScopes()->find($sale->location_id);
                app(TenantContext::class)->runAs($business, $location, $deduct);
            } else {
                $deduct();
            }

            return $items->count();
        });
    }
}
