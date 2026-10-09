<?php

namespace App\Services\Inventory;

use App\Models\ProductUnit;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockAdjustmentService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Saves and applies in one step.
     *
     * @param  array{reason: string, notes?: string|null, items: list<array{product_id: int, product_unit_id: int, quantity: float|int|string}>}  $data
     */
    public function create(User $user, array $data): StockAdjustment
    {
        return DB::transaction(fn (): StockAdjustment => $this->complete($user, $this->saveDraft($user, $data)));
    }

    /**
     * Creates a draft, or replaces the lines of [$draft]. Stock does not move,
     * and a line may still have a zero quantity.
     *
     * @param  array{reason: string, notes?: string|null, items: list<array{product_id: int, product_unit_id: int, quantity: float|int|string}>}  $data
     */
    public function saveDraft(User $user, array $data, ?StockAdjustment $draft = null): StockAdjustment
    {
        if ($draft !== null) {
            $this->assertDraft($draft);
        }

        return DB::transaction(function () use ($user, $data, $draft): StockAdjustment {
            $items = $this->validateItems($data['items'], allowZero: true);
            if ($draft === null) {
                $draft = StockAdjustment::create([
                    'business_id' => $user->business_id,
                    'location_id' => $this->inventory->defaultLocation()->location_id,
                    'number' => 'ADJ-'.now()->format('YmdHis').'-'.str()->upper(str()->random(4)),
                    'reason' => $data['reason'],
                    'status' => StockAdjustment::STATUS_DRAFT,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $user->id,
                    'completed_at' => null,
                ]);
            } else {
                $draft->update(['reason' => $data['reason'], 'notes' => $data['notes'] ?? null]);
                $draft->items()->delete();
            }

            foreach ($items as $item) {
                $unit = $item['unit'];
                $draft->items()->create([
                    'product_id' => $unit->product_id,
                    'product_unit_id' => $unit->id,
                    'quantity' => $item['quantity'],
                    'base_quantity' => round($item['quantity'] * (float) $unit->conversion_quantity, 4),
                    'old_stock' => null,
                    'new_stock' => null,
                ]);
            }

            return $draft->fresh(['items.product', 'items.unit', 'creator']);
        });
    }

    public function complete(User $user, StockAdjustment $adjustment): StockAdjustment
    {
        return DB::transaction(function () use ($user, $adjustment): StockAdjustment {
            $locked = StockAdjustment::query()->lockForUpdate()->findOrFail($adjustment->id);
            $this->assertDraft($locked);
            $rows = $locked->items()->orderBy('id')->get();
            $items = $this->validateItems($rows->map(fn (StockAdjustmentItem $row): array => [
                'product_id' => $row->product_id,
                'product_unit_id' => $row->product_unit_id,
                'quantity' => $row->quantity,
            ])->all(), allowZero: false);
            $notes = StockAdjustment::reasonLabel($locked->reason).($locked->notes ? ': '.$locked->notes : '');
            $location = $this->inventory->locationFor($locked->location_id);

            foreach ($items as $index => $item) {
                $unit = $item['unit'];
                $transaction = $this->inventory->adjustByDelta($user, $unit->product, $location, $unit, $item['quantity'], $notes, $locked);
                $line = $transaction->lines->firstOrFail();
                $rows[$index]->update([
                    'base_quantity' => $line->base_quantity,
                    'old_stock' => round((float) $line->balance_quantity_after - (float) $line->base_quantity, 4),
                    'new_stock' => $line->balance_quantity_after,
                ]);
            }

            $locked->update(['status' => StockAdjustment::STATUS_COMPLETED, 'completed_at' => now()]);

            return $locked->fresh(['items.product', 'items.unit', 'creator']);
        });
    }

    public function deleteDraft(StockAdjustment $adjustment): void
    {
        $this->assertDraft($adjustment);

        DB::transaction(function () use ($adjustment): void {
            $adjustment->items()->delete();
            $adjustment->delete();
        });
    }

    private function assertDraft(StockAdjustment $adjustment): void
    {
        if (! $adjustment->isDraft()) {
            throw ValidationException::withMessages(['adjustment' => 'Penyesuaian ini sudah selesai dan tidak dapat diubah.']);
        }
    }

    /** @param list<array{product_id: int, product_unit_id: int, quantity: float|int|string}> $items
     * @return list<array{unit: ProductUnit, quantity: float}>
     */
    private function validateItems(array $items, bool $allowZero): array
    {
        $normalized = [];
        $seen = [];
        foreach ($items as $index => $item) {
            $unit = ProductUnit::query()->with('product')->available()->find($item['product_unit_id']);
            $quantity = round((float) $item['quantity'], 4);
            if (! $unit || $unit->product_id !== (int) $item['product_id']) {
                throw ValidationException::withMessages(["items.$index.product_unit_id" => 'Satuan produk tidak tersedia.']);
            }
            if (! $allowZero && $quantity === 0.0) {
                throw ValidationException::withMessages(["items.$index.quantity" => 'Jumlah penyesuaian tidak boleh nol.']);
            }
            if (isset($seen[$unit->product_id])) {
                throw ValidationException::withMessages(["items.$index.product_unit_id" => 'Produk yang sama tidak boleh dicantumkan dua kali.']);
            }
            $seen[$unit->product_id] = true;
            $normalized[] = ['unit' => $unit, 'quantity' => $quantity];
        }
        if ($normalized === []) {
            throw ValidationException::withMessages(['items' => 'Tambahkan minimal satu produk.']);
        }

        return $normalized;
    }
}
