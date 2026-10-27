<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\SaleItem;
use App\Models\Scopes\LocationScope;
use App\Models\User;
use App\Support\TenantContext;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** @phpstan-type IssueResult array{transaction: InventoryTransaction, unit_cost: float, total_cost: float, base_quantity: float, costing_method: string, inventory_costing_policy_id: int, merchandise_cost_total: float, delivery_cost_total: float} */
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

    public function locationFor(?int $locationId): InventoryLocation
    {
        return $locationId === null ? $this->defaultLocation() : InventoryLocation::withoutGlobalScope(LocationScope::class)
            ->where('location_id', $locationId)->where('is_active', true)->orderByDesc('is_default')->firstOrFail();
    }

    /** Informational estimate; authoritative sale COGS is assigned by posting. */
    public function saleCost(Product $product, ?int $locationId, CarbonInterface $soldAt): float
    {
        return (float) (InventoryBalance::withoutGlobalScopes()->where('product_id', $product->id)
            ->where('inventory_location_id', $this->locationFor($locationId)->id)->value('average_cost') ?? $product->cost_price);
    }

    public function receive(User $user, Product $product, InventoryLocation $location, ProductUnit $unit, float $quantity, float $unitCost, string $type = 'purchase_receipt', ?string $notes = null, ?Model $reference = null, float $deliveryCost = 0): InventoryTransaction
    {
        return $this->post($user, $product, $location, $unit->id, $quantity, round($quantity * (float) $unit->conversion_quantity, 4), round($quantity * $unitCost, 2), $type, $notes, $reference, deliveryCost: $deliveryCost);
    }

    /** @return IssueResult */
    public function issue(User $user, Product $product, InventoryLocation $location, ProductUnit $unit, float $quantity, string $type = 'sale', ?string $notes = null, ?Model $reference = null, string $quantityErrorKey = 'items', bool $allowNegative = false): array
    {
        return $this->issued($this->post($user, $product, $location, $unit->id, -$quantity, -round($quantity * (float) $unit->conversion_quantity, 4), 0, $type, $notes, $reference, insufficientKey: $allowNegative ? null : $quantityErrorKey));
    }

    /**
     * Historical baseUnitCost is retained for caller compatibility; posting owns valuation.
     *
     * @return IssueResult
     */
    public function issueSold(User $user, Product $product, InventoryLocation $location, ?int $productUnitId, float $quantity, float $baseQuantity, float $baseUnitCost, ?string $notes, Model $reference, CarbonInterface $occurredAt): array
    {
        return $this->issued($this->post($user, $product, $location, $productUnitId, -$quantity, -$baseQuantity, 0, 'sale', $notes, $reference, $occurredAt));
    }

    public function restoreSoldStock(User $user, Product $product, InventoryLocation $location, ?int $productUnitId, float $quantity, float $baseQuantity, float $baseUnitCost, string $type, ?string $notes = null, ?Model $reference = null, float $deliveryCost = 0, ?SaleItem $returnItem = null, float $uncoveredQuantity = 0): InventoryTransaction
    {
        return $this->post($user, $product, $location, $productUnitId, $quantity, $baseQuantity, round($baseQuantity * $baseUnitCost - $deliveryCost, 2), $type, $notes, $reference, deliveryCost: $deliveryCost, returnItem: $returnItem, uncoveredQuantity: $uncoveredQuantity);
    }

    public function adjustByDelta(User $user, Product $product, InventoryLocation $location, ProductUnit $unit, float $quantity, string $reason, ?Model $reference = null): InventoryTransaction
    {
        return $this->post($user, $product, $location, $unit->id, $quantity, round($quantity * (float) $unit->conversion_quantity, 4), null, 'stock_adjustment', $reason, $reference, insufficientKey: 'items');
    }

    public function adjustToQuantity(User $user, Product $product, InventoryLocation $location, ProductUnit $unit, float $quantity, string $reason, ?Model $reference = null): ?InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $location, $unit, $quantity, $reason, $reference) {
            $balance = $this->lockedBalance($product, $location);
            $delta = round($quantity * (float) $unit->conversion_quantity - (float) $balance->quantity, 4);

            return $delta == 0 ? null : $this->post($user, $product, $location, $unit->id, $delta / (float) $unit->conversion_quantity, $delta, null, 'stock_adjustment', $reason, $reference);
        });
    }

    public function adjustToOpname(User $user, Product $product, InventoryLocation $location, float $countedQuantity, Model $reference): InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $location, $countedQuantity, $reference) {
            $balance = $this->lockedBalance($product, $location, true);
            $delta = round($countedQuantity - (float) $balance->quantity, 4);
            $unit = $product->units()->where('is_base_unit', true)->first();

            return $this->post($user, $product, $location, $unit?->id, $delta, $delta, null, 'stock_opname', 'Persetujuan Stock Opname', $reference, allowOpname: true, idempotencyKey: "stock-opname:{$reference->getKey()}:{$product->id}");
        });
    }

    private function post(User $user, Product $product, InventoryLocation $location, ?int $unitId, float $quantity, float $baseQuantity, ?float $merchandiseValue, string $type, ?string $notes, ?Model $reference, ?CarbonInterface $occurredAt = null, float $deliveryCost = 0, ?string $insufficientKey = null, bool $allowOpname = false, ?string $idempotencyKey = null, ?SaleItem $returnItem = null, float $uncoveredQuantity = 0): InventoryTransaction
    {
        return DB::transaction(function () use ($user, $product, $location, $unitId, $quantity, $baseQuantity, $merchandiseValue, $type, $notes, $reference, $occurredAt, $deliveryCost, $insufficientKey, $allowOpname, $idempotencyKey, $returnItem, $uncoveredQuantity) {
            if ((int) $product->business_id !== (int) $user->business_id || (int) $location->business_id !== (int) $user->business_id) {
                throw ValidationException::withMessages(['items' => 'Produk dan lokasi harus berasal dari bisnis yang sama.']);
            }
            $balance = $this->lockedBalance($product, $location, $allowOpname);
            if ($insufficientKey !== null && (float) $balance->quantity + $baseQuantity < 0) {
                throw ValidationException::withMessages([$insufficientKey => "Stok {$product->name} tidak mencukupi."]);
            }
            $transaction = InventoryTransaction::create([
                'business_id' => $user->business_id, 'transaction_number' => 'STK-'.str()->uuid(), 'type' => $type,
                'source_location_id' => $baseQuantity < 0 ? $location->id : null,
                'destination_location_id' => $baseQuantity >= 0 ? $location->id : null,
                'reference_type' => $reference?->getMorphClass(), 'reference_id' => $reference?->getKey(),
                'user_id' => $user->id, 'occurred_at' => $occurredAt ?? now(), 'notes' => $notes, 'idempotency_key' => $idempotencyKey,
            ]);
            $line = $transaction->lines()->create([
                'product_id' => $product->id, 'product_unit_id' => $unitId, 'quantity' => $quantity, 'base_quantity' => $baseQuantity,
                'unit_cost' => 0, 'total_cost' => $merchandiseValue ?? round(max(0, $baseQuantity) * ((float) $balance->quantity > 0 ? (float) $balance->merchandise_value / (float) $balance->quantity : (float) $product->cost_price), 2),
                'balance_quantity_after' => $balance->quantity, 'average_cost_after' => $balance->average_cost,
            ]);
            app(InventoryValuationService::class)->post($balance, $line, LayerCostingEngine::money($deliveryCost), $returnItem, $uncoveredQuantity);
            $product->update(['stock_quantity' => (int) floor((float) $balance->quantity), 'average_cost_price' => $balance->average_cost]);

            return $transaction->load('lines');
        });
    }

    private function lockedBalance(Product $product, InventoryLocation $location, bool $allowOpname = false): InventoryBalance
    {
        app(InventoryCostingPolicyService::class)->lockedCurrent($product->business_id);
        InventoryBalance::withoutGlobalScope(LocationScope::class)->firstOrCreate(
            ['product_id' => $product->id, 'inventory_location_id' => $location->id],
            ['business_id' => $product->business_id, 'location_id' => $location->location_id, 'quantity' => 0, 'average_cost' => 0, 'stock_value' => 0],
        );
        $balance = InventoryBalance::withoutGlobalScope(LocationScope::class)->where('product_id', $product->id)->where('inventory_location_id', $location->id)->lockForUpdate()->firstOrFail();
        if (! $allowOpname) {
            app(StockOpnameGuard::class)->assertStockCanChange($product, $location);
        }
        app(InventoryValuationService::class)->initialize($balance);

        return $balance;
    }

    /** @return IssueResult */
    private function issued(InventoryTransaction $transaction): array
    {
        $line = $transaction->lines->firstOrFail();

        return ['transaction' => $transaction, 'unit_cost' => (float) $line->unit_cost, 'total_cost' => -(float) $line->total_cost, 'base_quantity' => -(float) $line->base_quantity, 'costing_method' => $line->costing_method, 'inventory_costing_policy_id' => $line->inventory_costing_policy_id, 'merchandise_cost_total' => -(float) $line->merchandise_cost_total, 'delivery_cost_total' => -(float) $line->delivery_cost_total];
    }
}
