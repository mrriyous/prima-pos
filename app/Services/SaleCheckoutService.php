<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\InvoiceSequence;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleCheckoutService
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly StoreOperationService $storeOperations,
    ) {}

    /**
     * @param  array<int, array{product_id: int, product_unit_id?: int|null, barcode?: string|null, quantity: int, discount?: float|int|null, discount_percentage?: float|int|null, discount_reason?: string|null}>  $items
     */
    public function checkout(User $user, string $idempotencyKey, array $items, float $discount, ?float $discountPercentage, ?string $discountReason, string $paymentMethod, ?string $paymentReference, float $amountReceived, ?Carbon $completedAt = null): Sale
    {
        $fingerprint = hash('sha256', json_encode([
            'user_id' => $user->id,
            'items' => $items,
            'discount' => $discount,
            'discount_percentage' => $discountPercentage,
            'discount_reason' => $discountReason,
            'payment_method' => $paymentMethod,
            'payment_reference' => $paymentReference,
            'amount_received' => $amountReceived,
            'completed_at' => $completedAt?->toIso8601String(),
        ], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($user, $idempotencyKey, $fingerprint, $items, $discount, $discountPercentage, $discountReason, $paymentMethod, $paymentReference, $amountReceived, $completedAt): Sale {
                $existing = Sale::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->checkout_fingerprint !== $fingerprint || $existing->user_id !== $user->id) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Identitas transaksi sudah digunakan untuk pembayaran yang berbeda.',
                        ]);
                    }

                    return $this->loadReceiptRelations($existing);
                }

                $machine = $this->storeOperations->currentPosMachine();
                $shift = CashierShift::query()
                    ->where('status', CashierShift::STATUS_OPEN)
                    ->where('user_id', $user->id)
                    ->where('pos_machine_id', $machine->id)
                    ->lockForUpdate()
                    ->first();

                if (! $shift) {
                    throw ValidationException::withMessages(['shift' => 'Buka Shift dulu.']);
                }

                $productIds = collect($items)->pluck('product_id');
                $products = Product::query()
                    ->with(['units.prices', 'units.barcodes'])
                    ->whereIn('id', $productIds)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                if ($products->count() !== $productIds->unique()->count()) {
                    throw ValidationException::withMessages(['items' => 'Salah satu produk tidak tersedia.']);
                }

                $lines = collect($items)->map(function (array $item) use ($products): array {
                    $product = $products->get($item['product_id']);
                    $unit = $product?->units->firstWhere('id', $item['product_unit_id'] ?? null)
                        ?? $product?->units->firstWhere('is_default_sale_unit', true)
                        ?? $product?->units->firstWhere('is_base_unit', true);
                    if (! $product instanceof Product || ! $unit instanceof ProductUnit) {
                        throw ValidationException::withMessages(['items' => 'Satuan produk tidak tersedia.']);
                    }
                    $activePrice = $unit->activeRetailPrice();
                    $price = (float) ($activePrice ? $activePrice->amount : $product->selling_price);
                    $baseQuantity = (float) $unit->conversion_quantity * $item['quantity'];
                    if ($product->stock_quantity < $baseQuantity) {
                        throw ValidationException::withMessages(['items' => 'Stok produk tidak mencukupi untuk menyelesaikan transaksi.']);
                    }
                    $barcode = isset($item['barcode']) ? trim((string) $item['barcode']) : '';
                    $discountReason = isset($item['discount_reason']) ? trim((string) $item['discount_reason']) : '';
                    $discountPercentage = isset($item['discount_percentage']) ? (float) $item['discount_percentage'] : null;
                    $subtotal = $price * $item['quantity'];
                    $discountAmount = $discountPercentage === null
                        ? (float) ($item['discount'] ?? 0)
                        : round($subtotal * $discountPercentage / 100);

                    return [
                        'product' => $product,
                        'unit' => $unit,
                        'quantity' => $item['quantity'],
                        'unit_price' => $price,
                        'subtotal' => $subtotal,
                        'discount_percentage' => $discountPercentage,
                        'manual_discount' => $discountAmount,
                        'discount_reason' => $discountReason === '' ? null : $discountReason,
                        'barcode' => $barcode === '' ? null : $barcode,
                    ];
                })->values();

                $subtotal = (float) $lines->sum('subtotal');
                foreach ($lines as $index => $line) {
                    if ($line['manual_discount'] > $line['subtotal']) {
                        throw ValidationException::withMessages([
                            "items.$index.discount" => 'Diskon item tidak boleh melebihi subtotal item.',
                        ]);
                    }
                }
                $itemDiscount = (float) $lines->sum('manual_discount');
                $receiptDiscountBase = $subtotal - $itemDiscount;
                if ($discountPercentage !== null) {
                    $discount = round($receiptDiscountBase * $discountPercentage / 100);
                }
                if ($discount > $receiptDiscountBase) {
                    throw ValidationException::withMessages(['discount' => 'Diskon struk tidak boleh melebihi total setelah diskon item.']);
                }

                $totalDiscount = $itemDiscount + $discount;

                $total = $subtotal - $totalDiscount;
                $paid = $paymentMethod === Sale::PAYMENT_CASH ? $amountReceived : $total;
                if ($paid < $total) {
                    throw ValidationException::withMessages(['amount_received' => 'Uang diterima masih kurang.']);
                }

                $sale = Sale::create([
                    'invoice_number' => $this->nextInvoiceNumber(),
                    'idempotency_key' => $idempotencyKey,
                    'checkout_fingerprint' => $fingerprint,
                    'cashier_shift_id' => $shift->id,
                    'user_id' => $user->id,
                    'status' => Sale::STATUS_COMPLETED,
                    'subtotal' => $subtotal,
                    'discount' => $totalDiscount,
                    'item_discount_amount' => $itemDiscount,
                    'receipt_discount_amount' => $discount,
                    'receipt_discount_percentage' => $discountPercentage,
                    'discount_reason' => $discount > 0 && filled($discountReason) ? trim($discountReason) : null,
                    'total' => $total,
                    'payment_method' => $paymentMethod,
                    'payment_reference' => $paymentMethod === Sale::PAYMENT_CASH ? null : $paymentReference,
                    'amount_paid' => $paid,
                    'change_amount' => $paid - $total,
                    'completed_at' => $completedAt ?? now(),
                ]);

                $remainingReceiptDiscount = $discount;
                $remainingReceiptBase = $receiptDiscountBase;
                foreach ($lines as $line) {
                    $product = $line['product'];
                    $unit = $line['unit'];
                    $lineAfterManualDiscount = $line['subtotal'] - $line['manual_discount'];
                    $isLastDiscountableLine = $lineAfterManualDiscount >= $remainingReceiptBase;
                    $receiptDiscountShare = $isLastDiscountableLine
                        ? round($remainingReceiptDiscount, 2)
                        : ($remainingReceiptBase > 0 ? round($remainingReceiptDiscount * ($lineAfterManualDiscount / $remainingReceiptBase), 2) : 0);
                    $remainingReceiptDiscount = round($remainingReceiptDiscount - $receiptDiscountShare, 2);
                    $remainingReceiptBase = round($remainingReceiptBase - $lineAfterManualDiscount, 2);
                    $lineDiscount = round($line['manual_discount'] + $receiptDiscountShare, 2);
                    $netSubtotal = round($line['subtotal'] - $lineDiscount, 2);
                    $issued = $this->inventory->issue($user, $product, $unit, $line['quantity'], 'sale', 'Penjualan '.$sale->invoice_number, $sale);
                    $catalogBarcode = $unit->barcodes->firstWhere('is_primary', true) ?? $unit->barcodes->first();
                    $sale->items()->create([
                        'product_id' => $product->id,
                        'product_unit_id' => $unit->id,
                        'product_name' => $product->name,
                        'product_sku' => $product->sku,
                        'barcode' => $line['barcode'] ?: ($catalogBarcode ? $catalogBarcode->barcode : null),
                        'unit_name' => $unit->name,
                        'conversion_quantity' => $unit->conversion_quantity,
                        'unit_price' => $line['unit_price'],
                        'quantity' => $line['quantity'],
                        'base_quantity' => $issued['base_quantity'],
                        'subtotal' => $line['subtotal'],
                        'gross_subtotal' => $line['subtotal'],
                        'discount_percentage' => $line['discount_percentage'],
                        'discount_amount' => $line['manual_discount'],
                        'manual_discount_amount' => $line['manual_discount'],
                        'discount_reason' => $line['manual_discount'] > 0 ? $line['discount_reason'] : null,
                        'receipt_discount_amount' => $receiptDiscountShare,
                        'total_discount_amount' => $lineDiscount,
                        'net_subtotal' => $netSubtotal,
                        'unit_cost' => $issued['unit_cost'],
                        'cost_total' => $issued['total_cost'],
                        'gross_profit' => $netSubtotal - $issued['total_cost'],
                    ]);
                }

                activity()->performedOn($sale)->causedBy($user)->withProperties([
                    'invoice_number' => $sale->invoice_number,
                    'payment_method' => $paymentMethod,
                    'payment_reference' => $paymentReference,
                    'discount' => $totalDiscount,
                    'item_discount' => $itemDiscount,
                    'receipt_discount' => $discount,
                    'discount_reason' => $discount > 0 && filled($discountReason) ? trim($discountReason) : null,
                    'total' => $total,
                ])->log('Penjualan diselesaikan');

                return $this->loadReceiptRelations($sale);
            });
        } catch (QueryException $exception) {
            $existing = Sale::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing && $existing->checkout_fingerprint === $fingerprint && $existing->user_id === $user->id) {
                return $this->loadReceiptRelations($existing);
            }

            throw $exception;
        }
    }

    public function peekNextInvoiceNumber(): string
    {
        $current = (int) InvoiceSequence::query()
            ->where('sequence_date', now()->toDateString())
            ->value('current_value');

        return $this->formatInvoiceNumber($current + 1);
    }

    private function nextInvoiceNumber(): string
    {
        $date = now()->toDateString();
        DB::table('invoice_sequences')->insertOrIgnore([
            'sequence_date' => $date,
            'current_value' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sequence = InvoiceSequence::query()
            ->where('sequence_date', $date)
            ->lockForUpdate()
            ->firstOrFail();
        $sequence->current_value++;
        $sequence->save();

        return $this->formatInvoiceNumber($sequence->current_value);
    }

    private function formatInvoiceNumber(int $sequence): string
    {
        return 'INV-'.now()->format('ymd').'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    private function loadReceiptRelations(Sale $sale): Sale
    {
        return $sale->load(['items', 'cashier', 'shift.posMachine']);
    }
}
