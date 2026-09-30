<?php

namespace App\Services\Sales;

use App\Models\CashierShift;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleReturnService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly SaleStockProcessor $stock,
    ) {}

    /**
     * @param  array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string}>  $requestedItems
     */
    public function refund(User $user, Sale $sale, array $requestedItems, string $reason, ?int $processingShiftId = null): SaleReturn
    {
        return $this->process($user, $sale, $requestedItems, $reason, SaleReturn::TYPE_RETURN, $processingShiftId);
    }

    public function void(User $user, Sale $sale, string $reason): SaleReturn
    {
        return DB::transaction(function () use ($user, $sale, $reason): SaleReturn {
            $lockedSale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $shift = CashierShift::query()
                ->whereKey($lockedSale->cashier_shift_id)
                ->where('status', CashierShift::STATUS_OPEN)
                ->lockForUpdate()
                ->first();

            if (! $shift) {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi hanya dapat dibatalkan saat shift asal masih berjalan.',
                ]);
            }

            if ($lockedSale->returns()->exists()) {
                throw ValidationException::withMessages([
                    'sale' => 'Transaksi yang sudah memiliki pengembalian tidak dapat dibatalkan.',
                ]);
            }

            $items = $lockedSale->items()->get()->map(fn (SaleItem $item): array => [
                'sale_item_id' => $item->id,
                'quantity' => (float) $item->quantity,
                'disposition' => SaleReturnItem::DISPOSITION_SELLABLE,
            ])->all();

            return $this->processLocked($user, $lockedSale, $items, $reason, SaleReturn::TYPE_VOID, $shift);
        });
    }

    /**
     * @param  array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string}>  $requestedItems
     */
    private function process(User $user, Sale $sale, array $requestedItems, string $reason, string $type, ?int $processingShiftId = null): SaleReturn
    {
        return DB::transaction(function () use ($user, $sale, $requestedItems, $reason, $type, $processingShiftId): SaleReturn {
            $lockedSale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $shift = $processingShiftId !== null
                ? $this->lockedOpenShift($processingShiftId)
                : ($lockedSale->paymentMethodCode() === Sale::PAYMENT_CASH
                    ? $this->lockedOpenShift()
                    : CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->lockForUpdate()->first());

            return $this->processLocked($user, $lockedSale, $requestedItems, $reason, $type, $shift);
        });
    }

    /**
     * @param  array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string}>  $requestedItems
     */
    private function processLocked(User $user, Sale $sale, array $requestedItems, string $reason, string $type, ?CashierShift $shift): SaleReturn
    {
        if (in_array($sale->status, [Sale::STATUS_REFUNDED, Sale::STATUS_VOIDED], true)) {
            throw ValidationException::withMessages(['sale' => 'Seluruh transaksi ini sudah dikembalikan.']);
        }

        // Returned stock must first have been deducted, or the return would inflate stock.
        $this->stock->process($sale);
        $sale->load(['items.returnItems', 'payments']);
        $itemsById = $sale->items->keyBy('id');
        $lines = collect($requestedItems)->map(function (array $requested) use ($itemsById): array {
            $item = $itemsById->get((int) $requested['sale_item_id']);
            if (! $item instanceof SaleItem) {
                throw ValidationException::withMessages(['items' => 'Salah satu barang bukan bagian dari transaksi ini.']);
            }

            $returnedQuantity = (float) $item->returnItems->sum('quantity');
            $remainingQuantity = round((float) $item->quantity - $returnedQuantity, 4);
            $quantity = round((float) $requested['quantity'], 4);
            if ($quantity > $remainingQuantity) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah pengembalian {$item->product_name} melebihi sisa yang dapat dikembalikan.",
                ]);
            }

            $alreadyRefunded = (float) $item->returnItems->sum('refund_amount');
            $remainingRefund = round((float) $item->net_subtotal - $alreadyRefunded, 2);
            $refundAmount = abs($quantity - $remainingQuantity) < 0.0001
                ? $remainingRefund
                : round(((float) $item->net_subtotal / (float) $item->quantity) * $quantity, 2);
            $baseQuantity = round((float) $item->unit_conversion * $quantity, 4);

            return [
                'item' => $item,
                'quantity' => $quantity,
                'base_quantity' => $baseQuantity,
                'disposition' => (string) $requested['disposition'],
                'refund_amount' => $refundAmount,
                'cost_total' => round($baseQuantity * (float) $item->unit_cost, 2),
            ];
        });

        $saleReturn = SaleReturn::create([
            'business_id' => $sale->business_id,
            'location_id' => $sale->location_id,
            'sale_id' => $sale->id,
            'cashier_shift_id' => $shift?->id,
            'user_id' => $user->id,
            'type' => $type,
            'refund_method' => $sale->paymentMethodCode(),
            'total_amount' => round((float) $lines->sum('refund_amount'), 2),
            'reason' => $reason,
            'processed_at' => now(),
        ]);
        $saleReturn->update([
            'receipt_number' => $this->returnReceiptNumber($sale, $saleReturn),
        ]);

        foreach ($lines as $line) {
            /** @var SaleItem $item */
            $item = $line['item'];
            $product = Product::query()->withTrashed()->findOrFail($item->product_id);
            $saleReturn->items()->create([
                'sale_item_id' => $item->id,
                'product_id' => $item->product_id,
                'product_unit_id' => $item->product_unit_id,
                'quantity' => $line['quantity'],
                'base_quantity' => $line['base_quantity'],
                'disposition' => $line['disposition'],
                'refund_amount' => $line['refund_amount'],
                'unit_cost' => $item->unit_cost,
                'cost_total' => $line['cost_total'],
            ]);
            if ($line['disposition'] === SaleReturnItem::DISPOSITION_SELLABLE) {
                $this->inventory->restoreSoldStock(
                    $user,
                    $product,
                    $item->product_unit_id,
                    $line['quantity'],
                    $line['base_quantity'],
                    (float) $item->unit_cost,
                    $type === SaleReturn::TYPE_VOID ? 'sale_void' : 'sale_return',
                    ($type === SaleReturn::TYPE_VOID ? 'Pembatalan ' : 'Retur ').$sale->invoice_number,
                    $saleReturn,
                );
            }
        }

        $refundedAmount = round((float) $sale->refunded_amount + (float) $saleReturn->total_amount, 2);
        $sale->load('items.returnItems');
        $fullyRefunded = $sale->items->every(fn (SaleItem $item): bool => (float) $item->returnItems->sum('quantity') >= (float) $item->quantity
        );
        $sale->update([
            'refunded_amount' => $refundedAmount,
            'status' => $type === SaleReturn::TYPE_VOID
                ? Sale::STATUS_VOIDED
                : ($fullyRefunded ? Sale::STATUS_REFUNDED : Sale::STATUS_PARTIALLY_REFUNDED),
        ]);

        activity()->performedOn($sale)->causedBy($user)->withProperties([
            'return_id' => $saleReturn->id,
            'type' => $type,
            'amount' => (float) $saleReturn->total_amount,
            'reason' => $reason,
        ])->log($type === SaleReturn::TYPE_VOID ? 'Penjualan dibatalkan' : 'Pengembalian penjualan diproses');

        return $saleReturn->load(['items', 'processor']);
    }

    private function lockedOpenShift(?int $shiftId = null): CashierShift
    {
        $query = CashierShift::query()->where('status', CashierShift::STATUS_OPEN);
        if ($shiftId !== null) {
            $query->whereKey($shiftId);
        }
        $shift = $query
            ->lockForUpdate()
            ->first();

        if (! $shift) {
            throw ValidationException::withMessages([
                'shift' => 'Buka Shift dulu untuk memproses pengembalian tunai.',
            ]);
        }

        return $shift;
    }

    private function returnReceiptNumber(Sale $sale, SaleReturn $saleReturn): string
    {
        $source = preg_replace('/[^A-Za-z0-9]/', '', $sale->invoice_number);

        return 'RET'.strtoupper((string) $source).str_pad((string) $saleReturn->id, 4, '0', STR_PAD_LEFT);
    }
}
