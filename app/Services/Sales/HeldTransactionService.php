<?php

namespace App\Services\Sales;

use App\Models\CashierShift;
use App\Models\HeldTransaction;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\Shifts\StoreOperationService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HeldTransactionService
{
    public function __construct(private readonly StoreOperationService $storeOperations) {}

    /** @return Collection<int, HeldTransaction> */
    public function available(User $user): Collection
    {
        $machine = $this->storeOperations->currentPosMachine();
        $this->openShift($user, $machine->id);

        return HeldTransaction::query()
            ->with('heldBy')
            ->where('pos_machine_id', $machine->id)
            ->where('status', HeldTransaction::STATUS_HELD)
            ->latest('held_at')
            ->get();
    }

    /** @param array<string, mixed> $draft */
    public function hold(User $user, array $draft): HeldTransaction
    {
        return DB::transaction(function () use ($user, $draft): HeldTransaction {
            $machine = $this->storeOperations->currentPosMachine();
            $shift = $this->openShift($user, $machine->id, true);
            $state = $this->canonicalState($draft);

            $heldTransaction = HeldTransaction::create([
                'business_id' => $machine->business_id,
                'location_id' => $machine->location_id,
                'pos_machine_id' => $machine->id,
                'cashier_shift_id' => $shift->id,
                'held_by_user_id' => $user->id,
                'status' => HeldTransaction::STATUS_HELD,
                'cart_state' => $state,
                'item_count' => collect($state['items'])->sum('quantity'),
                'total' => $state['summary']['total'],
                'held_at' => now(),
            ]);

            activity()->performedOn($heldTransaction)->causedBy($user)->withProperties([
                'item_count' => $heldTransaction->item_count,
                'total' => $heldTransaction->total,
            ])->log('Transaksi di-Hold');

            return $heldTransaction->load('heldBy');
        });
    }

    public function recall(User $user, HeldTransaction $heldTransaction): HeldTransaction
    {
        return DB::transaction(function () use ($user, $heldTransaction): HeldTransaction {
            $machine = $this->storeOperations->currentPosMachine();
            $this->openShift($user, $machine->id, true);

            $locked = HeldTransaction::query()->lockForUpdate()->findOrFail($heldTransaction->id);
            if ($locked->pos_machine_id !== $machine->id) {
                throw ValidationException::withMessages(['held_transaction' => 'Transaksi Hold berasal dari mesin POS lain.']);
            }
            if ($locked->status !== HeldTransaction::STATUS_HELD) {
                throw ValidationException::withMessages(['held_transaction' => 'Transaksi ini sudah di-Recall oleh kasir lain.']);
            }

            $unitIds = collect($locked->cart_state['items'] ?? [])->pluck('product_unit_id');
            $availableUnitCount = ProductUnit::query()
                ->whereIn('id', $unitIds)
                ->where('is_active', true)
                ->whereHas('product', fn ($query) => $query->where('is_active', true))
                ->count();
            if ($availableUnitCount !== $unitIds->unique()->count()) {
                throw ValidationException::withMessages(['held_transaction' => 'Salah satu produk dalam transaksi Hold sudah tidak tersedia.']);
            }

            $locked->update([
                'status' => HeldTransaction::STATUS_RECALLED,
                'recalled_by_user_id' => $user->id,
                'recalled_at' => now(),
            ]);

            activity()->performedOn($locked)->causedBy($user)->log('Transaksi di-Recall');

            return $locked->load('heldBy');
        });
    }

    /** @param array<string, mixed> $draft
     * @return array<string, mixed>
     */
    private function canonicalState(array $draft): array
    {
        $unitIds = collect($draft['items'])->pluck('product_unit_id');
        $units = ProductUnit::query()
            ->with(['product', 'prices'])
            ->whereIn('id', $unitIds)
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->get()
            ->keyBy('id');

        if ($units->count() !== $unitIds->unique()->count()) {
            throw ValidationException::withMessages(['items' => 'Salah satu produk tidak tersedia.']);
        }

        $items = collect($draft['items'])->map(function (array $item) use ($units): array {
            $unit = $units->get($item['product_unit_id']);
            if (! $unit instanceof ProductUnit || $unit->product_id !== (int) $item['product_id']) {
                throw ValidationException::withMessages(['items' => 'Satuan produk tidak sesuai.']);
            }

            $activePrice = $unit->activeRetailPrice();
            if ($activePrice === null) {
                throw ValidationException::withMessages(['items' => 'Harga jual satuan tidak tersedia.']);
            }
            $price = (float) $activePrice->amount;

            return [
                'product_id' => $unit->product_id,
                'product_unit_id' => $unit->id,
                'name' => $unit->product->name,
                'unit' => $unit->name,
                'selling_price' => $price,
                'barcode' => filled($item['barcode'] ?? null) ? trim((string) $item['barcode']) : null,
                'quantity' => (int) $item['quantity'],
                'discount_mode' => $item['discount_mode'],
                'discount_value' => (float) $item['discount_value'],
                'discount_reason' => filled($item['discount_reason'] ?? null) ? trim((string) $item['discount_reason']) : null,
            ];
        })->values();

        $subtotal = (float) $items->sum(fn (array $item): float => $item['selling_price'] * $item['quantity']);
        $itemDiscount = (float) $items->sum(function (array $item): float {
            $base = $item['selling_price'] * $item['quantity'];
            $discount = $item['discount_mode'] === 'percent'
                ? round($base * $item['discount_value'] / 100)
                : $item['discount_value'];

            return min($base, $discount);
        });
        $receiptBase = max(0, $subtotal - $itemDiscount);
        $receipt = $draft['receipt_discount'];
        $receiptDiscount = $receipt['mode'] === 'percent'
            ? round($receiptBase * (float) $receipt['value'] / 100)
            : (float) $receipt['value'];
        $receiptDiscount = min($receiptBase, $receiptDiscount);

        return [
            'items' => $items->all(),
            'receipt_discount' => [
                'mode' => $receipt['mode'],
                'value' => (float) $receipt['value'],
                'reason' => filled($receipt['reason'] ?? null) ? trim((string) $receipt['reason']) : null,
            ],
            'payment' => [
                'method' => $draft['payment']['method'],
                'reference' => filled($draft['payment']['reference'] ?? null) ? trim((string) $draft['payment']['reference']) : null,
                'amount_received' => isset($draft['payment']['amount_received']) ? (float) $draft['payment']['amount_received'] : null,
            ],
            'summary' => [
                'subtotal' => $subtotal,
                'item_discount' => $itemDiscount,
                'receipt_discount' => $receiptDiscount,
                'total' => max(0, $receiptBase - $receiptDiscount),
            ],
        ];
    }

    private function openShift(User $user, int $machineId, bool $lock = false): CashierShift
    {
        $query = CashierShift::query()
            ->where('pos_machine_id', $machineId)
            ->where('user_id', $user->id)
            ->where('status', CashierShift::STATUS_OPEN);
        if ($lock) {
            $query->lockForUpdate();
        }
        $shift = $query->first();
        if (! $shift) {
            throw ValidationException::withMessages(['shift' => 'Buka Shift dulu.']);
        }

        return $shift;
    }
}
