<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public function defaultLocation(): InventoryLocation
    {
        $query = InventoryLocation::query()->where('is_active', true);
        $locationId = app(TenantContext::class)->locationId();
        if ($locationId !== null) {
            $query->where('location_id', $locationId);
        }

        return $query->orderByDesc('is_default')->firstOrFail();
    }

    public function receive(User $user, Product $product, ProductUnit $unit, float $quantity, float $unitCost, string $type = 'purchase_receipt', ?string $notes = null, ?Model $reference = null): InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $unit, $quantity, $unitCost, $type, $notes, $reference) {
            $location = $this->defaultLocation();
            $balance = $this->lockedBalance($product, $location);
            $baseQuantity = round($quantity * (float) $unit->conversion_quantity, 4);
            $baseUnitCost = round($unitCost / (float) $unit->conversion_quantity, 4);
            $oldQuantity = (float) $balance->quantity;
            $oldValue = (float) $balance->stock_value;
            $incomingValue = round($baseQuantity * $baseUnitCost, 2);
            $newQuantity = round($oldQuantity + $baseQuantity, 4);
            $newValue = round($oldValue + $incomingValue, 2);
            $newAverage = $newQuantity > 0 ? round($newValue / $newQuantity, 4) : 0;
            $balance->update(['quantity' => $newQuantity, 'average_cost' => $newAverage, 'stock_value' => $newValue]);
            $transaction = $this->transaction($user, $type, null, $location->id, $notes, $reference);
            $transaction->lines()->create(['product_id' => $product->id, 'product_unit_id' => $unit->id, 'quantity' => $quantity, 'base_quantity' => $baseQuantity, 'unit_cost' => $baseUnitCost, 'total_cost' => $incomingValue, 'balance_quantity_after' => $newQuantity, 'average_cost_after' => $newAverage]);
            $this->syncLegacy($product, $balance);

            return $transaction->load('lines');
        });
    }

    /** @return array{transaction: InventoryTransaction, unit_cost: float, total_cost: float, base_quantity: float} */
    public function issue(User $user, Product $product, ProductUnit $unit, float $quantity, string $type = 'sale', ?string $notes = null, ?Model $reference = null, string $quantityErrorKey = 'items', bool $allowNegative = false): array
    {
        $baseQuantity = round($quantity * (float) $unit->conversion_quantity, 4);

        return $this->issueBaseQuantity($user, $product, $unit->id, $quantity, $baseQuantity, $type, $notes, $reference, $allowNegative ? null : $quantityErrorKey, null);
    }

    /**
     * Deducts stock for a recorded sale line. Uses the base quantity stored on the
     * sale so later unit conversion changes cannot alter what was sold.
     *
     * @return array{transaction: InventoryTransaction, unit_cost: float, total_cost: float, base_quantity: float}
     */
    public function issueSold(User $user, Product $product, ?int $productUnitId, float $quantity, float $baseQuantity, ?string $notes, Model $reference, CarbonInterface $occurredAt): array
    {
        return $this->issueBaseQuantity($user, $product, $productUnitId, $quantity, $baseQuantity, 'sale', $notes, $reference, null, $occurredAt);
    }

    /** @return array{transaction: InventoryTransaction, unit_cost: float, total_cost: float, base_quantity: float} */
    private function issueBaseQuantity(User $user, Product $product, ?int $productUnitId, float $quantity, float $baseQuantity, string $type, ?string $notes, ?Model $reference, ?string $insufficientStockKey, ?CarbonInterface $occurredAt): array
    {
        return DB::transaction(function () use ($user, $product, $productUnitId, $quantity, $baseQuantity, $type, $notes, $reference, $insufficientStockKey, $occurredAt) {
            $location = $this->defaultLocation();
            $balance = $this->lockedBalance($product, $location);
            if ($insufficientStockKey !== null && (float) $balance->quantity < $baseQuantity) {
                throw ValidationException::withMessages([$insufficientStockKey => "Stok {$product->name} tidak mencukupi."]);
            }
            $unitCost = (float) $balance->average_cost;
            $totalCost = round($baseQuantity * $unitCost, 2);
            $newQuantity = round((float) $balance->quantity - $baseQuantity, 4);
            $newValue = round($newQuantity * $unitCost, 2);
            $balance->update(['quantity' => $newQuantity, 'stock_value' => $newValue]);
            $transaction = $this->transaction($user, $type, $location->id, null, $notes, $reference, $occurredAt);
            $transaction->lines()->create(['product_id' => $product->id, 'product_unit_id' => $productUnitId, 'quantity' => -$quantity, 'base_quantity' => -$baseQuantity, 'unit_cost' => $unitCost, 'total_cost' => -$totalCost, 'balance_quantity_after' => $newQuantity, 'average_cost_after' => $unitCost]);
            $this->syncLegacy($product, $balance);

            return ['transaction' => $transaction, 'unit_cost' => $unitCost, 'total_cost' => $totalCost, 'base_quantity' => $baseQuantity];
        });
    }

    public function restoreSoldStock(
        User $user,
        Product $product,
        ?int $productUnitId,
        float $quantity,
        float $baseQuantity,
        float $baseUnitCost,
        string $type,
        ?string $notes = null,
        ?Model $reference = null,
    ): InventoryTransaction {
        return DB::transaction(function () use ($user, $product, $productUnitId, $quantity, $baseQuantity, $baseUnitCost, $type, $notes, $reference): InventoryTransaction {
            $location = $this->defaultLocation();
            $balance = $this->lockedBalance($product, $location);
            $oldValue = (float) $balance->stock_value;
            $returnedValue = round($baseQuantity * $baseUnitCost, 2);
            $newQuantity = round((float) $balance->quantity + $baseQuantity, 4);
            $newValue = round($oldValue + $returnedValue, 2);
            $newAverage = $newQuantity > 0 ? round($newValue / $newQuantity, 4) : 0;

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

    public function adjustToCount(User $user, Product $product, float $countedQuantity, string $reason): InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $countedQuantity, $reason): InventoryTransaction {
            $location = $this->defaultLocation();
            $balance = $this->lockedBalance($product, $location);
            $before = (float) $balance->quantity;
            $counted = round($countedQuantity, 4);
            $difference = round($counted - $before, 4);
            $unitCost = (float) $balance->average_cost;
            $newValue = round($counted * $unitCost, 2);
            $balance->update(['quantity' => $counted, 'stock_value' => $newValue]);

            $transaction = $this->transaction(
                $user,
                'stock_count',
                $difference < 0 ? $location->id : null,
                $difference >= 0 ? $location->id : null,
                $reason,
                null,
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

            activity()->performedOn($transaction)->causedBy($user)->withProperties([
                'product_id' => $product->id,
                'quantity_before' => $before,
                'quantity_counted' => $counted,
                'difference' => $difference,
                'reason' => $reason,
            ])->log('Stok disesuaikan berdasarkan hitung fisik');

            return $transaction->load('lines');
        });
    }

    private function lockedBalance(Product $product, InventoryLocation $location): InventoryBalance
    {
        InventoryBalance::query()->firstOrCreate(['product_id' => $product->id, 'inventory_location_id' => $location->id], ['quantity' => 0, 'average_cost' => 0, 'stock_value' => 0]);

        return InventoryBalance::query()->where('product_id', $product->id)->where('inventory_location_id', $location->id)->lockForUpdate()->firstOrFail();
    }

    private function transaction(User $user, string $type, ?int $source, ?int $destination, ?string $notes, ?Model $reference, ?CarbonInterface $occurredAt = null): InventoryTransaction
    {
        return InventoryTransaction::create(['business_id' => $user->business_id, 'transaction_number' => 'STK-'.now()->format('ymdHis').'-'.str()->upper(str()->random(5)), 'type' => $type, 'source_location_id' => $source, 'destination_location_id' => $destination, 'reference_type' => $reference?->getMorphClass(), 'reference_id' => $reference?->getKey(), 'user_id' => $user->id, 'occurred_at' => $occurredAt === null ? now() : $occurredAt, 'notes' => $notes]);
    }

    private function syncLegacy(Product $product, InventoryBalance $balance): void
    {
        $product->update([
            'stock_quantity' => (int) floor((float) $balance->quantity),
            'average_cost_price' => (float) $balance->average_cost,
        ]);
    }
}
