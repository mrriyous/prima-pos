<?php

namespace App\Services\Sales;

use App\Models\CashierShift;
use App\Models\HeldTransaction;
use App\Models\PosMachine;
use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashierHeldTransactionService
{
    /** @return Collection<int, HeldTransaction> */
    public function available(User $user, PosMachine $machine): Collection
    {
        $this->openShift($user, $machine->id);

        return HeldTransaction::query()
            ->with('heldBy')
            ->where('pos_machine_id', $machine->id)
            ->where('status', HeldTransaction::STATUS_HELD)
            ->where('cart_state->version', 1)
            ->latest('held_at')
            ->get();
    }

    /** @param array<string, mixed> $draft */
    public function hold(User $user, PosMachine $machine, array $draft): HeldTransaction
    {
        return DB::transaction(function () use ($user, $machine, $draft): HeldTransaction {
            $shift = $this->openShift($user, $machine->id, true);
            $clientHoldId = trim((string) $draft['client_hold_id']);
            $existing = HeldTransaction::query()
                ->where('pos_machine_id', $machine->id)
                ->where('client_hold_id', $clientHoldId)
                ->lockForUpdate()
                ->first();
            if ($existing instanceof HeldTransaction) {
                return $existing->load('heldBy');
            }

            $state = $this->snapshot($draft);
            $heldTransaction = HeldTransaction::create([
                'business_id' => $machine->business_id,
                'location_id' => $machine->location_id,
                'pos_machine_id' => $machine->id,
                'cashier_shift_id' => $shift->id,
                'held_by_user_id' => $user->id,
                'client_hold_id' => $clientHoldId,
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

    public function recall(User $user, PosMachine $machine, HeldTransaction $heldTransaction): HeldTransaction
    {
        return DB::transaction(function () use ($user, $machine, $heldTransaction): HeldTransaction {
            $this->openShift($user, $machine->id, true);
            $locked = HeldTransaction::query()->lockForUpdate()->findOrFail($heldTransaction->id);
            if ((int) $locked->pos_machine_id !== (int) $machine->id) {
                abort(404);
            }
            if ((int) ($locked->cart_state['version'] ?? 0) !== 1) {
                throw ValidationException::withMessages([
                    'held_transaction' => 'Transaksi Hold tidak dapat dibuka.',
                ]);
            }
            if ($locked->status === HeldTransaction::STATUS_RECALLED) {
                if ((int) $locked->recalled_by_user_id === (int) $user->id) {
                    return $locked->load('heldBy');
                }
                throw ValidationException::withMessages([
                    'held_transaction' => 'Transaksi ini sudah di-Recall oleh kasir lain.',
                ]);
            }
            if ($locked->status !== HeldTransaction::STATUS_HELD) {
                throw ValidationException::withMessages([
                    'held_transaction' => 'Transaksi Hold tidak dapat dibuka.',
                ]);
            }

            $this->assertUnitsActive($locked->cart_state);
            $locked->update([
                'status' => HeldTransaction::STATUS_RECALLED,
                'recalled_by_user_id' => $user->id,
                'recalled_at' => now(),
            ]);
            activity()->performedOn($locked)->causedBy($user)->log('Transaksi di-Recall');

            return $locked->load('heldBy');
        });
    }

    /** @return array<string, mixed> */
    public function summary(HeldTransaction $held): array
    {
        $state = is_array($held->cart_state) ? $held->cart_state : [];
        $names = collect($state['items'] ?? [])
            ->map(function (mixed $item): ?string {
                if (! is_array($item)) {
                    return null;
                }
                $product = $item['product'] ?? null;
                if (is_array($product) && filled($product['name'] ?? null)) {
                    return trim((string) $product['name']);
                }
                if (filled($item['name'] ?? null)) {
                    return trim((string) $item['name']);
                }

                return null;
            })
            ->filter()
            ->take(3)
            ->values();

        return [
            'id' => $held->id,
            'status' => $held->status,
            'held_by' => $held->relationLoaded('heldBy') ? $held->heldBy?->name : null,
            'item_count' => $held->item_count,
            'item_names' => $names,
            'total' => (float) $held->total,
            'held_at' => $held->held_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function snapshot(array $draft): array
    {
        $unitIds = collect($draft['items'])->map(
            fn (array $item): int => (int) $item['product']['product_unit_id'],
        );
        $units = ProductUnit::query()
            ->with('product')
            ->whereIn('id', $unitIds)
            ->get()
            ->keyBy('id');
        if ($units->count() !== $unitIds->unique()->count()) {
            throw ValidationException::withMessages(['items' => 'Salah satu produk tidak tersedia.']);
        }

        $items = collect($draft['items'])->map(function (array $item) use ($units): array {
            $product = $item['product'];
            $unit = $units->get((int) $product['product_unit_id']);
            if (! $unit instanceof ProductUnit || ! $unit->is_active || ! $unit->product?->is_active) {
                throw ValidationException::withMessages(['items' => 'Salah satu produk tidak tersedia.']);
            }
            if ((int) $unit->product_id !== (int) $product['product_id']) {
                throw ValidationException::withMessages(['items' => 'Satuan produk tidak sesuai.']);
            }

            $abbreviation = filled($product['unit_abbreviation'] ?? null)
                ? trim((string) $product['unit_abbreviation'])
                : trim((string) $product['unit_name']);
            $conversion = isset($product['unit_conversion']) ? (float) $product['unit_conversion'] : 1.0;
            if ($conversion <= 0) {
                $conversion = 1;
            }

            return [
                'product' => [
                    'product_id' => (int) $product['product_id'],
                    'product_unit_id' => (int) $product['product_unit_id'],
                    'name' => trim((string) $product['name']),
                    'sku' => trim((string) $product['sku']),
                    'unit_name' => trim((string) $product['unit_name']),
                    'unit_abbreviation' => $abbreviation,
                    'barcode' => filled($product['barcode'] ?? null) ? trim((string) $product['barcode']) : null,
                    'price' => (float) $product['price'],
                    'stock' => (float) $product['stock'],
                    'updated_at' => filled($product['updated_at'] ?? null) ? trim((string) $product['updated_at']) : '',
                    'unit_conversion' => $conversion,
                ],
                'quantity' => (int) $item['quantity'],
                'discount_mode' => $item['discount_mode'],
                'discount_value' => (float) $item['discount_value'],
                'discount_reason' => filled($item['discount_reason'] ?? null) ? trim((string) $item['discount_reason']) : '',
            ];
        })->values();

        $receipt = $draft['receipt_discount'];
        $total = $this->total($items->all(), $receipt);

        return [
            'version' => 1,
            'items' => $items->all(),
            'receipt_discount' => [
                'mode' => $receipt['mode'],
                'value' => (float) $receipt['value'],
                'reason' => filled($receipt['reason'] ?? null) ? trim((string) $receipt['reason']) : '',
            ],
            'summary' => ['total' => round($total, 2)],
        ];
    }

    /** @param array<string, mixed> $state */
    private function assertUnitsActive(array $state): void
    {
        $unitIds = collect($state['items'] ?? [])->map(function (mixed $item): int {
            if (! is_array($item)) {
                return 0;
            }
            $product = $item['product'] ?? null;
            if (! is_array($product)) {
                return 0;
            }

            return (int) ($product['product_unit_id'] ?? 0);
        })->filter(fn (int $id): bool => $id > 0);
        $available = ProductUnit::query()
            ->whereIn('id', $unitIds)
            ->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->where('is_active', true))
            ->count();
        if ($available !== $unitIds->unique()->count()) {
            throw ValidationException::withMessages([
                'held_transaction' => 'Salah satu produk dalam transaksi Hold sudah tidak tersedia.',
            ]);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, mixed>  $receipt
     */
    private function total(array $items, array $receipt): float
    {
        $subtotal = 0.0;
        $itemDiscount = 0.0;
        foreach ($items as $item) {
            $gross = (float) $item['product']['price'] * (int) $item['quantity'];
            $value = (float) $item['discount_value'];
            $discount = $item['discount_mode'] === 'percent'
                ? $gross * min(100, max(0, $value)) / 100
                : min($gross, max(0, $value));
            $subtotal += $gross;
            $itemDiscount += $discount;
        }
        $base = max(0, $subtotal - $itemDiscount);
        $value = (float) $receipt['value'];
        $receiptDiscount = $receipt['mode'] === 'percent'
            ? $base * min(100, max(0, $value)) / 100
            : min($base, max(0, $value));

        return max(0, $base - $receiptDiscount);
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
