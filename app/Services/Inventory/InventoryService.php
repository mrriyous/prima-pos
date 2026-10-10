<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\InventoryTransactionLine;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Scopes\LocationScope;
use App\Models\User;
use App\Support\NumberFormat;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Movements post to the stock location of the document (sale, return,
 * receiving, adjustment), never the store the signed-in user is working in:
 * an Admin can open another store's document from their own store.
 */
class InventoryService
{
    /** The stock location of the store the user is working in; for new documents only. */
    public function defaultLocation(): InventoryLocation
    {
        $query = InventoryLocation::query()->where('is_active', true);
        $locationId = app(TenantContext::class)->locationId();
        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }

        return $query->orderByDesc('is_default')->firstOrFail();
    }

    /** The stock location a document recorded at [$locationId] posts to. */
    public function locationFor(?int $locationId): InventoryLocation
    {
        if ($locationId === null) {
            return $this->defaultLocation();
        }

        return InventoryLocation::withoutGlobalScope(LocationScope::class)
            ->where('location_id', $locationId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->firstOrFail();
    }

    /**
     * Base-unit cost of goods sold at [$soldAt]: the moving average at that store
     * as of that moment, so an offline sale synced after a later receiving still
     * carries the cost it had when it was rung up. Falls back to the catalog cost
     * when the product had no average yet.
     */
    public function saleCost(Product $product, ?int $locationId, CarbonInterface $soldAt): float
    {
        $location = $this->locationFor($locationId);
        $average = (float) InventoryTransactionLine::query()
            ->join('inventory_transactions', 'inventory_transactions.id', '=', 'inventory_transaction_lines.inventory_transaction_id')
            ->whereNull('inventory_transactions.deleted_at')
            ->where('inventory_transaction_lines.product_id', $product->id)
            ->where(fn ($query) => $query
                ->where('inventory_transactions.source_location_id', $location->id)
                ->orWhere('inventory_transactions.destination_location_id', $location->id))
            ->where('inventory_transactions.occurred_at', '<=', $soldAt)
            ->orderByDesc('inventory_transactions.occurred_at')
            ->orderByDesc('inventory_transaction_lines.id')
            ->value('inventory_transaction_lines.average_cost_after');

        return $average > 0 ? $average : (float) $product->cost_price;
    }

    /**
     * Receiving into negative stock first covers units already sold. Those sales
     * booked cost at the average of the time; the difference to this purchase
     * cost is posted once as a cost correction, and what remains on the shelf
     * carries this purchase cost instead of absorbing the difference.
     */
    public function receive(User $user, Product $product, InventoryLocation $location, ProductUnit $unit, float $quantity, float $unitCost, string $type = 'purchase_receipt', ?string $notes = null, ?Model $reference = null): InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $location, $unit, $quantity, $unitCost, $type, $notes, $reference) {
            $balance = $this->lockedBalance($product, $location);
            $baseQuantity = round($quantity * (float) $unit->conversion_quantity, 4);
            $baseUnitCost = round($unitCost / (float) $unit->conversion_quantity, 4);
            $oldQuantity = (float) $balance->quantity;
            $oldValue = (float) $balance->stock_value;
            $incomingValue = round($baseQuantity * $baseUnitCost, 2);
            $newQuantity = round($oldQuantity + $baseQuantity, 4);
            $covered = 0.0;
            $bookedCost = 0.0;
            if ($oldQuantity < 0) {
                $covered = min($baseQuantity, -$oldQuantity);
                $bookedCost = $oldValue / $oldQuantity;
                $newValue = round($newQuantity * ($newQuantity > 0 ? $baseUnitCost : $bookedCost), 2);
                $newAverage = $baseUnitCost;
            } else {
                $newValue = round($oldValue + $incomingValue, 2);
                $newAverage = $newQuantity > 0 ? round($newValue / $newQuantity, 4) : 0;
            }
            $balance->update(['quantity' => $newQuantity, 'average_cost' => $newAverage, 'stock_value' => $newValue]);
            $transaction = $this->transaction($user, $type, null, $location->id, $notes, $reference);
            $transaction->lines()->create(['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => $quantity, 'base_quantity' => $baseQuantity, 'unit_cost' => $baseUnitCost, 'total_cost' => $incomingValue, 'balance_quantity_after' => $newQuantity, 'average_cost_after' => $newAverage]);
            $correction = round($covered * ($baseUnitCost - $bookedCost), 2);
            if ($correction != 0.0) {
                $correctionNotes = 'Selisih HPP: '.NumberFormat::quantity($covered).' '.$product->unit.' terjual sebelum diterima'.($notes ? " ({$notes})" : '');
                $this->transaction($user, 'cost_correction', $location->id, null, $correctionNotes, $reference)->lines()->create([
                    'product_id' => $product->id,
                    'product_unit_id' => null,
                    'quantity' => 0,
                    'base_quantity' => 0,
                    'unit_cost' => round($baseUnitCost - $bookedCost, 4),
                    'total_cost' => -$correction,
                    'balance_quantity_after' => $newQuantity,
                    'average_cost_after' => $newAverage,
                ]);
            }
            $this->syncLegacy($product, $balance);

            return $transaction->load('lines');
        });
    }

    /** @return array{transaction: InventoryTransaction, unit_cost: float, total_cost: float, base_quantity: float} */
    public function issue(User $user, Product $product, InventoryLocation $location, ProductUnit $unit, float $quantity, string $type = 'sale', ?string $notes = null, ?Model $reference = null, string $quantityErrorKey = 'items', bool $allowNegative = false): array
    {
        $baseQuantity = round($quantity * (float) $unit->conversion_quantity, 4);

        return $this->issueBaseQuantity($user, $product, $location, $unit->id, $quantity, $baseQuantity, null, $type, $notes, $reference, $allowNegative ? null : $quantityErrorKey, null);
    }

    /**
     * Deducts stock for a recorded sale line at the cost the sale already
     * recorded. Uses the base quantity stored on the sale so later unit
     * conversion changes cannot alter what was sold, and the sale-time cost so
     * the resulting stock value does not depend on when the deduction runs.
     *
     * @return array{transaction: InventoryTransaction, unit_cost: float, total_cost: float, base_quantity: float}
     */
    public function issueSold(User $user, Product $product, InventoryLocation $location, ?int $productUnitId, float $quantity, float $baseQuantity, float $baseUnitCost, ?string $notes, Model $reference, CarbonInterface $occurredAt): array
    {
        return $this->issueBaseQuantity($user, $product, $location, $productUnitId, $quantity, $baseQuantity, $baseUnitCost, 'sale', $notes, $reference, null, $occurredAt);
    }

    /** @return array{transaction: InventoryTransaction, unit_cost: float, total_cost: float, base_quantity: float} */
    private function issueBaseQuantity(User $user, Product $product, InventoryLocation $location, ?int $productUnitId, float $quantity, float $baseQuantity, ?float $baseUnitCost, string $type, ?string $notes, ?Model $reference, ?string $insufficientStockKey, ?CarbonInterface $occurredAt): array
    {
        return DB::transaction(function () use ($user, $product, $location, $productUnitId, $quantity, $baseQuantity, $baseUnitCost, $type, $notes, $reference, $insufficientStockKey, $occurredAt) {
            $balance = $this->lockedBalance($product, $location);
            if ($insufficientStockKey !== null && (float) $balance->quantity < $baseQuantity) {
                throw ValidationException::withMessages([$insufficientStockKey => "Stok {$product->name} tidak mencukupi."]);
            }
            $average = (float) $balance->average_cost;
            $unitCost = $baseUnitCost ?? $average;
            $totalCost = round($baseQuantity * $unitCost, 2);
            $oldValue = (float) $balance->stock_value;
            $newQuantity = round((float) $balance->quantity - $baseQuantity, 4);
            if ($newQuantity < 0) {
                // Negative stock holds the cost already booked for units sold before they were received.
                $shortfall = min($baseQuantity, -$newQuantity);
                $newValue = round(min(0, $oldValue) - $shortfall * $unitCost, 2);
            } elseif ($newQuantity == 0.0) {
                $newValue = 0;
            } elseif (abs($unitCost - $average) > 0.0001) {
                $newValue = max(0, round($oldValue - $totalCost, 2));
                $average = round($newValue / $newQuantity, 4);
            } else {
                $newValue = round($newQuantity * $average, 2);
            }
            $balance->update(['quantity' => $newQuantity, 'average_cost' => $average, 'stock_value' => $newValue]);
            $transaction = $this->transaction($user, $type, $location->id, null, $notes, $reference, $occurredAt);
            $transaction->lines()->create(['product_id' => $product->id, 'product_unit_id' => $productUnitId, 'quantity' => -$quantity, 'base_quantity' => -$baseQuantity, 'unit_cost' => $unitCost, 'total_cost' => -$totalCost, 'balance_quantity_after' => $newQuantity, 'average_cost_after' => $average]);
            $this->syncLegacy($product, $balance);

            return ['transaction' => $transaction, 'unit_cost' => $unitCost, 'total_cost' => $totalCost, 'base_quantity' => $baseQuantity];
        });
    }

    public function restoreSoldStock(
        User $user,
        Product $product,
        InventoryLocation $location,
        ?int $productUnitId,
        float $quantity,
        float $baseQuantity,
        float $baseUnitCost,
        string $type,
        ?string $notes = null,
        ?Model $reference = null,
    ): InventoryTransaction {
        return DB::transaction(function () use ($user, $product, $location, $productUnitId, $quantity, $baseQuantity, $baseUnitCost, $type, $notes, $reference): InventoryTransaction {
            $balance = $this->lockedBalance($product, $location);
            $oldValue = (float) $balance->stock_value;
            $returnedValue = round($baseQuantity * $baseUnitCost, 2);
            $newQuantity = round((float) $balance->quantity + $baseQuantity, 4);
            $newValue = round($oldValue + $returnedValue, 2);
            $newAverage = $newQuantity > 0 ? round($newValue / $newQuantity, 4) : (float) $balance->average_cost;

            $balance->update([
                'quantity' => $newQuantity,
                'average_cost' => $newAverage,
                'stock_value' => $newValue,
            ]);

            $transaction = $this->transaction($user, $type, null, $location->id, $notes, $reference);
            $transaction->lines()->create([
                'product_id' => $product->id,
                'product_unit_id' => $productUnitId,
                'quantity' => $quantity,
                'base_quantity' => $baseQuantity,
                'unit_cost' => $baseUnitCost,
                'total_cost' => $returnedValue,
                'balance_quantity_after' => $newQuantity,
                'average_cost_after' => $newAverage,
            ]);
            $this->syncLegacy($product, $balance);

            return $transaction->load('lines');
        });
    }

    public function adjustByDelta(User $user, Product $product, InventoryLocation $location, ProductUnit $unit, float $quantity, string $reason, ?Model $reference = null): InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $location, $unit, $quantity, $reason, $reference): InventoryTransaction {
            $balance = $this->lockedBalance($product, $location);
            $baseQuantity = round($quantity * (float) $unit->conversion_quantity, 4);
            $before = (float) $balance->quantity;
            $after = round($before + $baseQuantity, 4);
            if ($after < 0) {
                throw ValidationException::withMessages(['items' => "Stok {$product->name} tidak mencukupi untuk penyesuaian ini."]);
            }

            $unitCost = (float) $balance->average_cost;
            $newValue = round($after * $unitCost, 2);
            $balance->update(['quantity' => $after, 'stock_value' => $newValue]);
            $transaction = $this->transaction(
                $user,
                'stock_adjustment',
                $baseQuantity < 0 ? $location->id : null,
                $baseQuantity > 0 ? $location->id : null,
                $reason,
                $reference,
            );
            $transaction->lines()->create([
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'quantity' => $quantity,
                'base_quantity' => $baseQuantity,
                'unit_cost' => $unitCost,
                'total_cost' => round($baseQuantity * $unitCost, 2),
                'balance_quantity_after' => $after,
                'average_cost_after' => $unitCost,
            ]);
            $this->syncLegacy($product, $balance);

            return $transaction->load('lines');
        });
    }

    /**
     * Sets stock to an absolute quantity expressed in the selected product unit.
     * Returns null when the locked balance already matches the requested amount.
     */
    public function adjustToQuantity(User $user, Product $product, InventoryLocation $location, ProductUnit $unit, float $quantity, string $reason, ?Model $reference = null): ?InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $location, $unit, $quantity, $reason, $reference): ?InventoryTransaction {
            $balance = $this->lockedBalance($product, $location);
            $before = (float) $balance->quantity;
            $after = round($quantity * (float) $unit->conversion_quantity, 4);
            $difference = round($after - $before, 4);

            if ($difference === 0.0) {
                return null;
            }

            $unitCost = (float) $balance->average_cost;
            $balance->update(['quantity' => $after, 'stock_value' => round($after * $unitCost, 2)]);
            $transaction = $this->transaction(
                $user,
                'stock_adjustment',
                $difference < 0 ? $location->id : null,
                $difference > 0 ? $location->id : null,
                $reason,
                $reference,
            );
            $transaction->lines()->create([
                'product_id' => $product->id,
                'product_unit_id' => $unit->id,
                'quantity' => round($difference / (float) $unit->conversion_quantity, 4),
                'base_quantity' => $difference,
                'unit_cost' => $unitCost,
                'total_cost' => round($difference * $unitCost, 2),
                'balance_quantity_after' => $after,
                'average_cost_after' => $unitCost,
            ]);
            $this->syncLegacy($product, $balance);

            return $transaction->load('lines');
        });
    }

    public function adjustToOpname(User $user, Product $product, InventoryLocation $location, float $countedQuantity, Model $reference): InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $location, $countedQuantity, $reference): InventoryTransaction {
            $balance = $this->lockedBalance($product, $location, true);
            $before = (float) $balance->quantity;
            $counted = round($countedQuantity, 4);
            $difference = round($counted - $before, 4);
            $unitCost = (float) $balance->average_cost;
            $balance->update(['quantity' => $counted, 'stock_value' => round($counted * $unitCost, 2)]);
            $transaction = $this->transaction(
                $user,
                'stock_opname',
                $difference < 0 ? $location->id : null,
                $difference >= 0 ? $location->id : null,
                'Persetujuan Stock Opname',
                $reference,
                null,
                "stock-opname:{$reference->getKey()}:{$product->id}",
            );
            $baseUnit = $product->units()->where('is_base_unit', true)->first();
            $transaction->lines()->create([
                'product_id' => $product->id,
                'product_unit_id' => $baseUnit?->id,
                'quantity' => $difference,
                'base_quantity' => $difference,
                'unit_cost' => $unitCost,
                'total_cost' => round($difference * $unitCost, 2),
                'balance_quantity_after' => $counted,
                'average_cost_after' => $unitCost,
            ]);
            $this->syncLegacy($product, $balance);

            return $transaction->load('lines');
        });
    }

    private function lockedBalance(Product $product, InventoryLocation $location, bool $allowOpnamePosting = false): InventoryBalance
    {
        InventoryBalance::withoutGlobalScope(LocationScope::class)->firstOrCreate(
            ['product_id' => $product->id, 'inventory_location_id' => $location->id],
            ['location_id' => $location->location_id, 'quantity' => 0, 'average_cost' => 0, 'stock_value' => 0],
        );
        $balance = InventoryBalance::withoutGlobalScope(LocationScope::class)->where('product_id', $product->id)->where('inventory_location_id', $location->id)->lockForUpdate()->firstOrFail();
        if (! $allowOpnamePosting) {
            app(StockOpnameGuard::class)->assertStockCanChange($product, $location);
        }

        return $balance;
    }

    private function transaction(User $user, string $type, ?int $source, ?int $destination, ?string $notes, ?Model $reference, ?CarbonInterface $occurredAt = null, ?string $idempotencyKey = null): InventoryTransaction
    {
        return InventoryTransaction::create(['business_id' => $user->business_id, 'transaction_number' => 'STK-'.now()->format('ymdHis').'-'.str()->upper(str()->random(5)), 'type' => $type, 'source_location_id' => $source, 'destination_location_id' => $destination, 'reference_type' => $reference?->getMorphClass(), 'reference_id' => $reference?->getKey(), 'idempotency_key' => $idempotencyKey, 'user_id' => $user->id, 'occurred_at' => $occurredAt === null ? now() : $occurredAt, 'notes' => $notes]);
    }

    private function syncLegacy(Product $product, InventoryBalance $balance): void
    {
        $product->update([
            'stock_quantity' => (int) floor((float) $balance->quantity),
            'average_cost_price' => (float) $balance->average_cost,
        ]);
    }
}
