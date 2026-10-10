<?php

namespace App\Services\Inventory;

use App\Models\ProductUnit;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Each line carries either `new_quantity`, the counted stock in the picked
 * unit, or `quantity`, a signed change sent by cashier app builds that
 * predate counted stock. A counted line is compared with the locked balance
 * when the adjustment completes, so a stale form never applies an outdated
 * difference.
 *
 * @phpstan-type AdjustmentLine array{product_id: int, product_unit_id: int, quantity?: float|int|string, new_quantity?: float|int|string}
 * @phpstan-type AdjustmentData array{adjusted_at?: string, location_id?: int, reason: string, notes?: string|null, items: list<AdjustmentLine>}
 */
class StockAdjustmentService
{
    public function __construct(private readonly InventoryService $inventory) {}

    /**
     * Saves and applies in one step.
     *
     * @param  AdjustmentData  $data
     */
    public function create(User $user, array $data): StockAdjustment
    {
        return DB::transaction(fn (): StockAdjustment => $this->complete($user, $this->saveDraft($user, $data)));
    }

    /**
     * Creates a draft, or replaces the lines of [$draft]. Stock does not move,
     * and a change line may still be zero.
     *
     * @param  AdjustmentData  $data
     */
    public function saveDraft(User $user, array $data, ?StockAdjustment $draft = null): StockAdjustment
    {
        if ($draft !== null) {
            $this->assertDraft($draft);
        }

        return DB::transaction(function () use ($user, $data, $draft): StockAdjustment {
            $items = $this->validateItems($data['items'], complete: false);
            if ($draft === null) {
                $location = isset($data['location_id'])
                    ? $this->inventory->locationFor($data['location_id'])
                    : $this->inventory->defaultLocation();
                $draft = StockAdjustment::create([
                    'business_id' => $user->business_id,
                    'location_id' => $location->location_id,
                    'number' => 'ADJ-'.now()->format('YmdHis').'-'.str()->upper(str()->random(4)),
                    'reason' => $data['reason'],
                    'adjusted_at' => $data['adjusted_at'] ?? now(),
                    'status' => StockAdjustment::STATUS_DRAFT,
                    'notes' => $data['notes'] ?? null,
                    'created_by' => $user->id,
                    'completed_at' => null,
                ]);
            } else {
                $draft->update([
                    'reason' => $data['reason'],
                    'notes' => $data['notes'] ?? null,
                    ...(isset($data['adjusted_at']) ? ['adjusted_at' => $data['adjusted_at']] : []),
                ]);
                $draft->items()->delete();
            }

            foreach ($items as $item) {
                $unit = $item['unit'];
                $quantity = $item['quantity'] ?? 0.0;
                $draft->items()->create([
                    'product_id' => $unit->product_id,
                    'product_unit_id' => $unit->id,
                    'quantity' => $quantity,
                    'target_quantity' => $item['target'],
                    'base_quantity' => round($quantity * (float) $unit->conversion_quantity, 4),
                    'old_stock' => null,
                    'new_stock' => null,
                ]);
            }

            return $draft->fresh(['items.product', 'items.unit', 'creator']);
        });
    }

    /** Applies a draft. Counted lines that already match the stock are dropped. */
    public function complete(User $user, StockAdjustment $adjustment): StockAdjustment
    {
        return DB::transaction(function () use ($user, $adjustment): StockAdjustment {
            $locked = StockAdjustment::query()->lockForUpdate()->findOrFail($adjustment->id);
            $this->assertDraft($locked);
            $rows = $locked->items()->orderBy('id')->get();
            $items = $this->validateItems($rows->map(fn (StockAdjustmentItem $row): array => [
                'product_id' => $row->product_id,
                'product_unit_id' => $row->product_unit_id,
                ...($row->target_quantity === null ? ['quantity' => $row->quantity] : ['new_quantity' => $row->target_quantity]),
            ])->all(), complete: true);
            $notes = StockAdjustment::reasonLabel($locked->reason).($locked->notes ? ': '.$locked->notes : '');
            $location = $this->inventory->locationFor($locked->location_id);

            foreach ($items as $index => $item) {
                $unit = $item['unit'];
                $transaction = $item['target'] === null
                    ? $this->inventory->adjustByDelta($user, $unit->product, $location, $unit, (float) $item['quantity'], $notes, $locked)
                    : $this->inventory->adjustToQuantity($user, $unit->product, $location, $unit, $item['target'], $notes, $locked);
                if ($transaction === null) {
                    $rows[$index]->delete();

                    continue;
                }

                $line = $transaction->lines->firstOrFail();
                $rows[$index]->update([
                    'quantity' => $line->quantity,
                    'base_quantity' => $line->base_quantity,
                    'old_stock' => round((float) $line->balance_quantity_after - (float) $line->base_quantity, 4),
                    'new_stock' => $line->balance_quantity_after,
                ]);
            }

            if (! $locked->items()->exists()) {
                throw ValidationException::withMessages(['items' => 'Ubah stok seharusnya untuk minimal satu produk.']);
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

    /**
     * @param  list<AdjustmentLine>  $items
     * @return list<array{unit: ProductUnit, quantity: float|null, target: float|null}>
     */
    private function validateItems(array $items, bool $complete): array
    {
        $normalized = [];
        $seen = [];
        foreach ($items as $index => $item) {
            $unit = ProductUnit::query()->with('product')->available()->find($item['product_unit_id']);
            if (! $unit || $unit->product_id !== (int) $item['product_id']) {
                throw ValidationException::withMessages(["items.$index.product_unit_id" => 'Satuan produk tidak tersedia.']);
            }
            $target = isset($item['new_quantity']) ? round((float) $item['new_quantity'], 4) : null;
            $quantity = $target === null ? round((float) ($item['quantity'] ?? 0), 4) : null;
            if ($target !== null && $target < 0) {
                throw ValidationException::withMessages(["items.$index.new_quantity" => 'Stok seharusnya tidak boleh negatif.']);
            }
            if ($complete && $quantity === 0.0) {
                throw ValidationException::withMessages(["items.$index.quantity" => 'Jumlah penyesuaian tidak boleh nol.']);
            }
            if (isset($seen[$unit->product_id])) {
                throw ValidationException::withMessages(["items.$index.product_unit_id" => 'Produk yang sama tidak boleh dicantumkan dua kali.']);
            }
            $seen[$unit->product_id] = true;
            $normalized[] = ['unit' => $unit, 'quantity' => $quantity, 'target' => $target];
        }
        if ($normalized === []) {
            throw ValidationException::withMessages(['items' => 'Tambahkan minimal satu produk.']);
        }

        return $normalized;
    }
}
