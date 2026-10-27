<?php

namespace App\Services\Inventory;

use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Scopes\LocationScope;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockReceivingService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly DocumentNumberService $numbers,
    ) {}

    /**
     * @param  array{
     *     received_at: string,
     *     reason: string,
     *     notes?: string|null,
     *     items: list<array{product_id: int, unit_id: int, quantity: float|int|string, unit_cost?: float|int|string|null, notes?: string|null}>
     * }  $data
     */
    public function createDraft(User $user, array $data): StockReceiving
    {
        return DB::transaction(function () use ($user, $data): StockReceiving {
            $items = $this->validatedItems($data['items']);
            $receiving = StockReceiving::create([
                'business_id' => $user->business_id,
                'location_id' => $this->inventory->defaultLocation()->location_id,
                'number' => $this->temporaryNumber(),
                'received_at' => $data['received_at'],
                'reason' => $data['reason'],
                'supplier_name' => $data['supplier_name'] ?? null,
                'delivery_cost' => $data['delivery_cost'] ?? 0,
                'notes' => $data['notes'] ?? null,
                'status' => StockReceiving::STATUS_DRAFT,
                'created_by' => $user->id,
            ]);
            $this->assignNumber($receiving);
            $this->syncItems($receiving, $items);

            return $receiving->fresh(['items.product', 'items.unit', 'creator']);
        });
    }

    /**
     * @param  array{
     *     received_at: string,
     *     reason: string,
     *     notes?: string|null,
     *     items: list<array{product_id: int, unit_id: int, quantity: float|int|string, unit_cost?: float|int|string|null, notes?: string|null}>
     * }  $data
     */
    public function updateDraft(StockReceiving $receiving, array $data): StockReceiving
    {
        $this->assertDraft($receiving);

        return DB::transaction(function () use ($receiving, $data): StockReceiving {
            $items = $this->validatedItems($data['items']);
            $receiving->update([
                'received_at' => $data['received_at'],
                'reason' => $data['reason'],
                'supplier_name' => $data['supplier_name'] ?? null,
                'delivery_cost' => $data['delivery_cost'] ?? $receiving->delivery_cost,
                'notes' => $data['notes'] ?? null,
            ]);
            $this->syncItems($receiving, $items);

            return $receiving->fresh(['items.product', 'items.unit', 'creator']);
        });
    }

    public function complete(User $user, StockReceiving $receiving): StockReceiving
    {
        return DB::transaction(function () use ($user, $receiving): StockReceiving {
            app(InventoryCostingPolicyService::class)->lockedCurrent($user->business_id, $user->id);
            $locked = StockReceiving::query()->whereKey($receiving->id)->lockForUpdate()->firstOrFail();
            if ($locked->isCompleted()) {
                return $locked->load(['items.product', 'items.unit', 'creator', 'completedBy', 'inventoryTransactions.lines']);
            }
            if (! $locked->isDraft()) {
                throw ValidationException::withMessages([
                    'receiving' => 'Penerimaan ini sudah diselesaikan.',
                ]);
            }

            $items = $locked->items()->with(['product', 'unit'])->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Penerimaan harus memiliki minimal satu produk.',
                ]);
            }

            $movementType = $this->movementType($locked->reason);
            $location = $this->inventory->locationFor($locked->location_id);

            $costs = $items->map(fn ($item): float => $item->unit_cost !== null ? (float) $item->unit_cost : $this->suggestedUnitCost($item->product, $item->unit, (float) InventoryBalance::withoutGlobalScope(LocationScope::class)->where('product_id', $item->product_id)->where('inventory_location_id', $location->id)->value('average_cost')));
            try {
                $deliveryAllocations = CostAllocation::split(LayerCostingEngine::money($locked->delivery_cost), $items->map(fn ($item, $index): int => LayerCostingEngine::money(round((float) $item->quantity * $costs[$index], 2)))->all());
            } catch (\InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['delivery_cost' => 'Biaya pengiriman membutuhkan total harga barang lebih dari nol.']);
            }

            foreach ($items as $index => $item) {
                if ($item->product->trashed()) {
                    throw ValidationException::withMessages([
                        'items' => $item->product->name.' sudah dihapus. Hapus dari daftar penerimaan.',
                    ]);
                }
                $unit = $item->unit;
                if ($unit->trashed() || ! $unit->is_active) {
                    throw ValidationException::withMessages([
                        'items' => 'Salah satu satuan produk tidak tersedia.',
                    ]);
                }

                $unitCost = $item->unit_cost !== null
                    ? (float) $item->unit_cost
                    : $this->suggestedUnitCost($item->product, $unit, (float) InventoryBalance::withoutGlobalScope(LocationScope::class)
                        ->where('product_id', $item->product_id)
                        ->where('inventory_location_id', $location->id)
                        ->value('average_cost'));

                $transaction = $this->inventory->receive(
                    $user,
                    $item->product,
                    $location,
                    $unit,
                    (float) $item->quantity,
                    $unitCost,
                    $movementType,
                    $locked->number,
                    $locked,
                    $deliveryAllocations[$index] / 100,
                );

                $line = $transaction->lines->firstOrFail();
                $baseQuantity = (float) $line->base_quantity;
                $newStock = (float) $line->balance_quantity_after;

                $item->update([
                    'base_quantity' => $baseQuantity,
                    'old_stock' => round($newStock - $baseQuantity, 4),
                    'new_stock' => $newStock,
                    'unit_cost' => $unitCost,
                    'allocated_delivery_cost' => $deliveryAllocations[$index] / 100,
                ]);
            }

            $locked->update([
                'status' => StockReceiving::STATUS_COMPLETED,
                'completed_at' => now(),
                'completed_by' => $user->id,
            ]);

            return $locked->fresh(['items.product', 'items.unit', 'creator', 'completedBy', 'inventoryTransactions.lines']);
        });
    }

    private function suggestedUnitCost(Product $product, ProductUnit $unit, float $averageBaseCost): float
    {
        $base = (float) $product->cost_price;
        if ($base <= 0) {
            $base = $averageBaseCost;
        }
        $conversion = (float) $unit->conversion_quantity;

        return round($base * ($conversion > 0 ? $conversion : 1), 4);
    }

    public function deleteDraft(StockReceiving $receiving): void
    {
        $this->assertDraft($receiving);

        DB::transaction(function () use ($receiving): void {
            $receiving->items()->each(fn (StockReceivingItem $item) => $item->delete());
            $receiving->delete();
        });
    }

    /**
     * @param  list<array{product_id: int, unit_id: int, quantity: float|int|string, unit_cost?: float|int|string|null, notes?: string|null}>  $items
     * @return list<array{product_id: int, unit_id: int, quantity: float, unit_cost: float|null, notes: string|null, base_quantity: float}>
     */
    private function validatedItems(array $items): array
    {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Penerimaan harus memiliki minimal satu produk.',
            ]);
        }

        $unitIds = collect($items)->pluck('unit_id')->map(fn ($id) => (int) $id)->all();
        $units = ProductUnit::query()
            ->with('product')
            ->whereIn('id', $unitIds)
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->get()
            ->keyBy('id');

        $seen = [];
        $normalized = [];

        foreach ($items as $index => $item) {
            $unitId = (int) $item['unit_id'];
            $productId = (int) $item['product_id'];
            $quantity = (float) $item['quantity'];
            $key = $productId.'-'.$unitId;

            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_id" => 'Produk dan satuan yang sama tidak boleh dicantumkan dua kali.',
                ]);
            }
            $seen[$key] = true;

            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => 'Jumlah diterima harus lebih dari nol.',
                ]);
            }

            $unit = $units->get($unitId);
            if (! $unit instanceof ProductUnit || $unit->product_id !== $productId) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_id" => 'Satuan produk tidak tersedia.',
                ]);
            }

            $unitCost = array_key_exists('unit_cost', $item) && $item['unit_cost'] !== null && $item['unit_cost'] !== ''
                ? (float) $item['unit_cost']
                : null;

            if ($unitCost !== null && $unitCost < 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_cost" => 'Harga modal tidak boleh negatif.',
                ]);
            }

            $normalized[] = [
                'product_id' => $productId,
                'unit_id' => $unitId,
                'quantity' => round($quantity, 4),
                'unit_cost' => $unitCost,
                'notes' => isset($item['notes']) ? (string) $item['notes'] : null,
                'base_quantity' => round($quantity * (float) $unit->conversion_quantity, 4),
            ];
        }

        return $normalized;
    }

    /**
     * @param  list<array{product_id: int, unit_id: int, quantity: float, unit_cost: float|null, notes: string|null, base_quantity: float}>  $items
     */
    private function syncItems(StockReceiving $receiving, array $items): void
    {
        $receiving->items()->each(fn (StockReceivingItem $item) => $item->delete());

        foreach ($items as $item) {
            $receiving->items()->create([
                'product_id' => $item['product_id'],
                'unit_id' => $item['unit_id'],
                'quantity' => $item['quantity'],
                'base_quantity' => $item['base_quantity'],
                'old_stock' => null,
                'new_stock' => null,
                'unit_cost' => $item['unit_cost'],
                'notes' => $item['notes'],
            ]);
        }
    }

    private function assertDraft(StockReceiving $receiving): void
    {
        if (! $receiving->isDraft()) {
            throw ValidationException::withMessages([
                'receiving' => 'Penerimaan yang sudah selesai tidak dapat diubah.',
            ]);
        }
    }

    private function assignNumber(StockReceiving $receiving): void
    {
        $receiving->update(['number' => $this->numbers->next(StockReceiving::withTrashed(), 'SR')]);
    }

    private function temporaryNumber(): string
    {
        return 'TMP-'.now()->format('YmdHis').'-'.str()->upper(str()->random(4));
    }

    private function movementType(string $reason): string
    {
        return match ($reason) {
            StockReceiving::REASON_SUPPLIER_PURCHASE => 'purchase_receipt',
            StockReceiving::REASON_OPENING_STOCK => 'opening_balance',
            default => 'stock_receipt',
        };
    }
}
