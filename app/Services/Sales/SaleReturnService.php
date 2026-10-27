<?php

namespace App\Services\Sales;

use App\Models\CashierShift;
use App\Models\Product;
use App\Models\ReturnSequence;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\SaleReturnPayment;
use App\Models\User;
use App\Services\Inventory\CostAllocation;
use App\Services\Inventory\InventoryCostingPolicyService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\LayerCostingEngine;
use App\Services\Inventory\SaleReturnCostService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleReturnService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly SaleStockProcessor $stock,
    ) {}

    /**
     * @param  array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string, reason?: string, notes?: string|null}>  $requestedItems
     */
    public function refund(
        User $cashier,
        Sale $sale,
        array $requestedItems,
        string $notes,
        ?int $processingShiftId = null,
        ?User $approver = null,
        ?string $refundMethod = null,
        ?string $referenceNumber = null,
        ?string $idempotencyKey = null,
        ?string $approvalMethod = null,
    ): SaleReturn {
        return $this->process(
            $cashier,
            $sale,
            $requestedItems,
            $notes,
            SaleReturn::TYPE_RETURN,
            $processingShiftId,
            $approver,
            $refundMethod,
            $referenceNumber,
            $idempotencyKey,
            $approvalMethod,
        );
    }

    public function void(User $user, Sale $sale, string $reason): SaleReturn
    {
        return DB::transaction(function () use ($user, $sale, $reason): SaleReturn {
            app(InventoryCostingPolicyService::class)->lockedCurrent($sale->business_id, $user->id);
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

            return $this->processLocked(
                $user,
                $lockedSale,
                $items,
                $reason,
                SaleReturn::TYPE_VOID,
                $shift,
                $user,
                approvalMethod: SaleReturn::APPROVAL_MANAGER_ACCOUNT,
            );
        });
    }

    /**
     * @param  array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string, reason?: string, notes?: string|null}>  $requestedItems
     */
    private function process(
        User $cashier,
        Sale $sale,
        array $requestedItems,
        string $notes,
        string $type,
        ?int $processingShiftId = null,
        ?User $approver = null,
        ?string $refundMethod = null,
        ?string $referenceNumber = null,
        ?string $idempotencyKey = null,
        ?string $approvalMethod = null,
    ): SaleReturn {
        return DB::transaction(function () use ($cashier, $sale, $requestedItems, $notes, $type, $processingShiftId, $approver, $refundMethod, $referenceNumber, $idempotencyKey, $approvalMethod): SaleReturn {
            app(InventoryCostingPolicyService::class)->lockedCurrent($sale->business_id, $cashier->id);
            $fingerprint = $this->requestFingerprint($sale, $requestedItems, $notes, $refundMethod, $referenceNumber);
            if ($idempotencyKey !== null) {
                $existing = SaleReturn::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->request_fingerprint !== $fingerprint || (int) $existing->cashier_id !== (int) $cashier->id) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Identitas retur sudah digunakan untuk pengembalian yang berbeda.',
                        ]);
                    }

                    return $existing->load(['items', 'payments', 'processor']);
                }
            }

            $lockedSale = Sale::query()->lockForUpdate()->findOrFail($sale->id);
            $shift = $processingShiftId !== null
                ? $this->lockedOpenShift($processingShiftId)
                : ($lockedSale->paymentMethodCode() === Sale::PAYMENT_CASH
                    ? $this->lockedOpenShift()
                    : CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->lockForUpdate()->first());

            return $this->processLocked(
                $cashier,
                $lockedSale,
                $requestedItems,
                $notes,
                $type,
                $shift,
                $approver,
                $refundMethod,
                $referenceNumber,
                $idempotencyKey,
                $fingerprint,
                $approvalMethod,
            );
        });
    }

    /**
     * @param  array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string, reason?: string, notes?: string|null}>  $requestedItems
     */
    private function processLocked(
        User $cashier,
        Sale $sale,
        array $requestedItems,
        string $notes,
        string $type,
        ?CashierShift $shift,
        ?User $approver = null,
        ?string $refundMethod = null,
        ?string $referenceNumber = null,
        ?string $idempotencyKey = null,
        ?string $requestFingerprint = null,
        ?string $approvalMethod = null,
    ): SaleReturn {
        if (! in_array($sale->status, [Sale::STATUS_COMPLETED, Sale::STATUS_PARTIALLY_REFUNDED], true)) {
            throw ValidationException::withMessages(['sale' => 'Transaksi ini tidak dapat diretur.']);
        }

        // Returned stock must first have been deducted, or the return would inflate stock.
        $this->stock->process($sale);
        $sale->load(['items.returnItems', 'payments']);
        $itemsById = $sale->items->keyBy('id');
        $requestedTotals = collect($requestedItems)
            ->groupBy(fn (array $requested): int => (int) $requested['sale_item_id'])
            ->map(fn ($rows): float => round((float) $rows->sum(fn (array $row): float => (float) $row['quantity']), 4));
        foreach ($requestedTotals as $saleItemId => $requestedTotal) {
            $item = $itemsById->get((int) $saleItemId);
            if (! $item instanceof SaleItem) {
                throw ValidationException::withMessages(['items' => 'Salah satu barang bukan bagian dari transaksi ini.']);
            }
            if ($requestedTotal > $item->returnable_quantity) {
                throw ValidationException::withMessages([
                    'items' => "Jumlah pengembalian {$item->product_name} melebihi sisa yang dapat dikembalikan.",
                ]);
            }
        }

        $remainingQuantities = [];
        $remainingBaseQuantities = [];
        $remainingRefunds = [];
        $lines = collect($requestedItems)->map(function (array $requested) use ($itemsById, &$remainingQuantities, &$remainingBaseQuantities, &$remainingRefunds): array {
            $item = $itemsById->get((int) $requested['sale_item_id']);
            if (! $item instanceof SaleItem) {
                throw ValidationException::withMessages(['items' => 'Salah satu barang bukan bagian dari transaksi ini.']);
            }

            $remainingQuantity = $remainingQuantities[$item->id]
                ?? round((float) $item->quantity - (float) $item->returnItems->sum('quantity'), 4);
            $quantity = round((float) $requested['quantity'], 4);
            $remainingRefund = $remainingRefunds[$item->id]
                ?? round((float) $item->net_subtotal - (float) $item->returnItems->sum('refund_amount'), 2);
            $refundAmount = abs($quantity - $remainingQuantity) < 0.0001
                ? $remainingRefund
                : round(((float) $item->net_subtotal / (float) $item->quantity) * $quantity, 2);
            $remainingQuantities[$item->id] = round($remainingQuantity - $quantity, 4);
            $remainingRefunds[$item->id] = round($remainingRefund - $refundAmount, 2);
            $remainingBase = $remainingBaseQuantities[$item->id] ?? round((float) $item->quantity_in_base_unit - (float) $item->returnItems->sum('base_quantity'), 4);
            $baseQuantity = CostAllocation::proportion(
                LayerCostingEngine::quantity($remainingBase),
                LayerCostingEngine::quantity($quantity),
                LayerCostingEngine::quantity($remainingQuantity),
            ) / 10000;
            $remainingBaseQuantities[$item->id] = round($remainingBase - $baseQuantity, 4);

            return [
                'item' => $item,
                'quantity' => $quantity,
                'base_quantity' => $baseQuantity,
                'disposition' => (string) $requested['disposition'],
                'reason' => (string) ($requested['reason'] ?? 'other'),
                'notes' => filled($requested['notes'] ?? null) ? trim((string) $requested['notes']) : null,
                'unit_refund_amount' => round($refundAmount / $quantity, 4),
                'refund_amount' => $refundAmount,
                'cost_total' => round($baseQuantity * (float) $item->unit_cost, 2),
            ];
        });

        $method = $refundMethod ?? $sale->paymentMethodCode();
        $processedAt = now();
        $offset = (int) ($shift?->location?->timezone_offset ?? config('pos.display_timezone_offset', 420));
        $localProcessedAt = $processedAt->copy()->addMinutes($offset);
        $receiptNumber = $this->nextReturnNumber($sale, $shift, $localProcessedAt->toDateString());
        $saleReturn = SaleReturn::create([
            'business_id' => $sale->business_id,
            'location_id' => $sale->location_id,
            'location_name' => $shift?->location_name ?? $sale->location?->name,
            'location_code' => $shift?->location_code ?? $sale->location_code,
            'receipt_number' => $receiptNumber,
            'original_invoice_number' => $sale->invoice_number,
            'sale_id' => $sale->id,
            'cashier_shift_id' => $shift?->id,
            'pos_machine_id' => $shift?->pos_machine_id,
            'pos_machine_name' => $shift?->pos_machine_name,
            'pos_machine_number' => $shift?->pos_machine_code,
            'user_id' => $cashier->id,
            'cashier_id' => $cashier->id,
            'cashier_name' => $cashier->name,
            'cashier_username' => $cashier->username,
            'approved_by' => $approver?->id,
            'approval_method' => $approvalMethod,
            'type' => $type,
            'status' => SaleReturn::STATUS_COMPLETED,
            'idempotency_key' => $idempotencyKey,
            'request_fingerprint' => $requestFingerprint,
            'refund_method' => $method,
            'total_amount' => round((float) $lines->sum('refund_amount'), 2),
            'reason' => trim($notes) === '' ? 'Retur penjualan' : trim($notes),
            'notes' => trim($notes) === '' ? null : trim($notes),
            'processed_at' => $processedAt,
            'local_date' => $localProcessedAt->toDateString(),
            'local_time' => $localProcessedAt->format('H:i:s'),
        ]);
        $location = $this->inventory->locationFor($sale->location_id);
        foreach ($lines as $line) {
            /** @var SaleItem $item */
            $item = $line['item'];
            $product = Product::query()->withTrashed()->findOrFail($item->product_id);
            $cost = app(SaleReturnCostService::class)->calculate($item, $line['base_quantity']);
            $returnItem = $saleReturn->items()->create([
                'sale_item_id' => $item->id,
                'invoice_number' => $sale->invoice_number,
                'return_number' => $saleReturn->receipt_number,
                'product_id' => $item->product_id,
                'product_name' => $item->product_name,
                'product_sku' => $item->product_sku,
                'barcode' => $item->barcode,
                'product_unit_id' => $item->product_unit_id,
                'unit_name' => $item->unit_name,
                'quantity' => $line['quantity'],
                'unit_refund_amount' => $line['unit_refund_amount'],
                'base_quantity' => $line['base_quantity'],
                'disposition' => $line['disposition'],
                'reason' => $line['reason'],
                'notes' => $line['notes'],
                'refund_amount' => $line['refund_amount'],
                'unit_cost' => $line['base_quantity'] > 0 ? round($cost['total'] / $line['base_quantity'], 4) : 0,
                'original_unit_cost' => $item->unit_cost,
                'cost_total' => $cost['total'],
                'costing_method' => $item->costing_method,
                'inventory_costing_policy_id' => $item->inventory_costing_policy_id,
                'merchandise_cost_total' => $cost['merchandise'],
                'delivery_cost_total' => $cost['delivery'],
            ]);
            app(SaleReturnCostService::class)->record($returnItem, $cost);
            if ($line['disposition'] === SaleReturnItem::DISPOSITION_SELLABLE) {
                $this->inventory->restoreSoldStock(
                    $cashier,
                    $product,
                    $location,
                    $item->product_unit_id,
                    $line['quantity'],
                    $line['base_quantity'],
                    $line['base_quantity'] > 0 ? $cost['total'] / $line['base_quantity'] : 0,
                    $type === SaleReturn::TYPE_VOID ? 'sale_void' : 'sale_return',
                    ($type === SaleReturn::TYPE_VOID ? 'Pembatalan ' : 'Retur ').$sale->invoice_number,
                    $saleReturn,
                    $cost['delivery'],
                    $item,
                    $cost['uncovered_quantity'],
                );
            }
        }

        $saleReturn->payments()->create([
            'invoice_number' => $sale->invoice_number,
            'return_number' => $saleReturn->receipt_number,
            'payment_method' => $method,
            'amount' => $saleReturn->total_amount,
            'status' => SaleReturnPayment::STATUS_COMPLETED,
            'reference_number' => filled($referenceNumber) ? trim((string) $referenceNumber) : null,
            'processed_at' => $processedAt,
        ]);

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

        return $saleReturn->load(['items', 'payments', 'processor']);
    }

    /** @param array<int, array<string, mixed>> $requestedItems */
    private function requestFingerprint(Sale $sale, array $requestedItems, string $notes, ?string $refundMethod, ?string $referenceNumber): string
    {
        return hash('sha256', json_encode([
            'sale_id' => $sale->id,
            'items' => array_values($requestedItems),
            'notes' => trim($notes),
            'refund_method' => $refundMethod,
            'reference_number' => trim((string) $referenceNumber),
        ], JSON_THROW_ON_ERROR));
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

    private function nextReturnNumber(Sale $sale, ?CashierShift $processingShift, string $localDate): string
    {
        $numberingShift = $processingShift ?? CashierShift::query()
            ->withTrashed()
            ->find($sale->cashier_shift_id);
        if (! $numberingShift instanceof CashierShift) {
            throw ValidationException::withMessages([
                'sale' => 'Mesin POS transaksi asal tidak ditemukan untuk membuat nomor retur.',
            ]);
        }

        $locationCode = $this->numberPart($processingShift?->location_code ?? $sale->location_code);
        $machineCode = $this->numberPart($numberingShift->pos_machine_code);
        if ($locationCode === '' || $machineCode === '') {
            throw ValidationException::withMessages([
                'sale' => 'Kode lokasi atau mesin POS tidak dapat dipakai untuk nomor retur.',
            ]);
        }

        DB::table('pos_machines')->where('id', $numberingShift->pos_machine_id)->lockForUpdate()->first();
        $sequence = ReturnSequence::withoutGlobalScopes()
            ->where('business_id', $sale->business_id)
            ->where('location_id', $sale->location_id)
            ->where('pos_machine_id', $numberingShift->pos_machine_id)
            ->whereDate('sequence_date', $localDate)
            ->first();
        if (! $sequence) {
            $sequence = ReturnSequence::withoutGlobalScopes()->create([
                'business_id' => $sale->business_id,
                'location_id' => $sale->location_id,
                'pos_machine_id' => $numberingShift->pos_machine_id,
                'sequence_date' => $localDate,
                'current_value' => 0,
            ]);
        }
        $sequence->current_value++;
        $sequence->save();

        $date = str_replace('-', '', substr($localDate, 2));

        return 'R-'.$locationCode.$machineCode.$date.str_pad((string) $sequence->current_value, 4, '0', STR_PAD_LEFT);
    }

    private function numberPart(?string $value): string
    {
        return preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim((string) $value))) ?? '';
    }
}
