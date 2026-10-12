<?php

namespace App\Services\Sales;

use App\Models\Business;
use App\Models\CashierShift;
use App\Models\InvoiceSequence;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Business\PaymentMethodService;
use App\Services\Inventory\InventoryService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a sale as fast as possible. Stock is deducted later by
 * {@see SaleStockProcessor}, so items are saved with stock_processed = false.
 */
class SaleCheckoutService
{
    public function __construct(
        private readonly PaymentMethodService $paymentMethods,
        private readonly InventoryService $inventory,
    ) {}

    /**
     * @param  array<int, array{product_id: int, product_unit_id?: int|null, barcode?: string|null, expected_unit_price?: float|int|null, is_price_override?: bool, override_unit_price?: float|int|null, quantity: int|float, discount?: float|int|null, discount_percentage?: float|int|null, discount_reason?: string|null, price_type?: string}>  $items
     * @param  list<array{method: string, reference: string|null, fields: array<string, string>, amount_received: float}>  $payments  as submitted by the device
     */
    public function checkout(User $user, CashierShift $shift, string $idempotencyKey, array $items, float $discount, ?float $discountPercentage, ?string $discountReason, array $payments, Carbon $completedAt, ?string $invoiceNumber = null, ?string $localDate = null, ?string $localTime = null): Sale
    {
        if ($payments === []) {
            throw ValidationException::withMessages(['payments' => 'Metode pembayaran wajib diisi.']);
        }

        $resolvedPayments = [];
        foreach ($payments as $payment) {
            $resolved = $this->paymentMethods->resolveCheckoutPayment(
                $payment['method'],
                $payment['fields'],
                $payment['reference'],
                $completedAt,
            );
            $resolvedPayments[] = [
                'method' => $resolved['method'],
                'fields' => $resolved['fields'],
                'reference' => $resolved['reference'],
                'amount_received' => (float) $payment['amount_received'],
                'submitted_fields' => $payment['fields'],
                'submitted_reference' => $payment['reference'],
            ];
        }
        $fingerprint = $this->fingerprint($user, $items, $discount, $discountPercentage, $discountReason, $resolvedPayments, $completedAt, $invoiceNumber);

        try {
            return DB::transaction(function () use ($user, $shift, $idempotencyKey, $fingerprint, $items, $discount, $discountPercentage, $discountReason, $resolvedPayments, $completedAt, $invoiceNumber, $localDate, $localTime): Sale {
                $existing = Sale::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->checkout_fingerprint !== $fingerprint || $existing->user_id !== $user->id) {
                        throw ValidationException::withMessages([
                            'idempotency_key' => 'Identitas transaksi sudah digunakan untuk pembayaran yang berbeda.',
                        ]);
                    }

                    return $this->loadReceiptRelations($existing);
                }

                $productIds = collect($items)->pluck('product_id');
                $products = Product::query()
                    ->with(['units.resolvablePrices', 'units.barcodes'])
                    ->whereIn('id', $productIds)
                    ->where('is_active', true)
                    ->get()
                    ->keyBy('id');

                if ($products->count() !== $productIds->unique()->count()) {
                    throw ValidationException::withMessages(['items' => 'Salah satu produk tidak tersedia.']);
                }

                $lines = collect($items)->map(function (array $item, int $index) use ($products, $shift): array {
                    $product = $products->get($item['product_id']);
                    $unit = $product instanceof Product
                        ? $product->units->firstWhere('id', (int) $item['product_unit_id'])
                        : null;
                    if (! $product instanceof Product || ! $unit instanceof ProductUnit || ! $unit->is_active) {
                        throw ValidationException::withMessages(['items' => 'Satuan produk tidak tersedia.']);
                    }
                    if (! is_int(SaleItem::normalizeQuantity($item['quantity'])) && ! $unit->allows_decimal_quantity) {
                        throw ValidationException::withMessages([
                            "items.$index.quantity" => "Jumlah {$product->name} ({$unit->abbreviation}) harus bilangan bulat.",
                        ]);
                    }
                    $activePrice = $unit->retailPriceForLocation((int) $shift->location_id);
                    if ($activePrice === null) {
                        throw ValidationException::withMessages(['items' => 'Harga jual satuan tidak tersedia.']);
                    }
                    $priceType = $item['price_type'] ?? SaleItem::PRICE_RETAIL;
                    $price = $activePrice->amountFor($priceType);
                    $expectedPrice = isset($item['expected_unit_price']) ? (float) $item['expected_unit_price'] : null;
                    if ($expectedPrice !== null && round($expectedPrice, 2) !== round($price, 2)) {
                        throw ValidationException::withMessages([
                            "items.$index.unit_price" => "Harga {$product->name} berubah dari ".CashierShift::formatRupiah($expectedPrice).' menjadi '.CashierShift::formatRupiah($price).'. Perbarui keranjang sebelum melanjutkan pembayaran.',
                        ]);
                    }
                    $isPriceOverride = array_key_exists('is_price_override', $item) && (bool) $item['is_price_override'];
                    $chargedPrice = $isPriceOverride && array_key_exists('override_unit_price', $item)
                        ? (float) $item['override_unit_price']
                        : $price;
                    if ($isPriceOverride && $chargedPrice <= 0) {
                        throw ValidationException::withMessages([
                            "items.$index.unit_price" => 'Harga khusus harus lebih dari Rp0.',
                        ]);
                    }
                    $barcode = isset($item['barcode']) ? trim((string) $item['barcode']) : '';
                    $discountReason = isset($item['discount_reason']) ? trim((string) $item['discount_reason']) : '';
                    $discountPercentage = isset($item['discount_percentage']) ? (float) $item['discount_percentage'] : null;
                    $subtotal = SaleItem::grossFor($chargedPrice, $item['quantity']);
                    $discountAmount = $discountPercentage === null
                        ? (float) $item['discount']
                        : round($subtotal * $discountPercentage / 100);

                    return [
                        'product' => $product,
                        'unit' => $unit,
                        'quantity' => $item['quantity'],
                        'unit_price' => $chargedPrice,
                        'real_price' => $price,
                        'is_price_override' => $isPriceOverride,
                        'product_price_id' => $activePrice->id,
                        'price_type' => $priceType,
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
                    throw ValidationException::withMessages(['discount' => 'Diskon tidak boleh melebihi total belanja.']);
                }

                $totalDiscount = $itemDiscount + $discount;
                $total = $subtotal - $totalDiscount;
                $paymentRows = $this->allocatePayments($resolvedPayments, $total);

                $localClock = $this->localClock($shift, $completedAt, $localDate, $localTime);
                $sale = Sale::create([
                    'business_id' => $shift->business_id,
                    'location_id' => $shift->location_id,
                    'location_code' => $shift->location?->code,
                    'invoice_number' => $invoiceNumber ?: $this->nextInvoiceNumber($shift->business_id),
                    'idempotency_key' => $idempotencyKey,
                    'checkout_fingerprint' => $fingerprint,
                    'cashier_shift_id' => $shift->id,
                    'user_id' => $user->id,
                    'cashier_username' => $user->username,
                    'status' => Sale::STATUS_COMPLETED,
                    'gross_subtotal' => $subtotal,
                    'subtotal' => $receiptDiscountBase,
                    'discount' => $totalDiscount,
                    'item_discount_amount' => $itemDiscount,
                    'receipt_discount_amount' => $discount,
                    'receipt_discount_percentage' => $discountPercentage,
                    'discount_reason' => $discount > 0 && filled($discountReason) ? trim($discountReason) : null,
                    'total' => $total,
                    'completed_at' => $completedAt,
                    'local_date' => $localClock['date'],
                    'local_time' => $localClock['time'],
                ]);
                $sale->payments()->createMany($paymentRows);

                $remainingReceiptDiscount = $discount;
                $remainingReceiptBase = $receiptDiscountBase;
                $costs = $products->map(fn (Product $product): float => $this->inventory->saleCost($product, $shift->location_id, $completedAt));
                $itemRows = [];
                foreach ($lines as $line) {
                    $product = $line['product'];
                    $unit = $line['unit'];
                    $baseQuantity = round($line['quantity'] * (float) $unit->conversion_quantity, 4);
                    $lineAfterManualDiscount = $line['subtotal'] - $line['manual_discount'];
                    $isLastDiscountableLine = $lineAfterManualDiscount >= $remainingReceiptBase;
                    $receiptDiscountShare = $isLastDiscountableLine
                        ? round($remainingReceiptDiscount, 2)
                        : ($remainingReceiptBase > 0 ? round($remainingReceiptDiscount * ($lineAfterManualDiscount / $remainingReceiptBase), 2) : 0);
                    $remainingReceiptDiscount = round($remainingReceiptDiscount - $receiptDiscountShare, 2);
                    $remainingReceiptBase = round($remainingReceiptBase - $lineAfterManualDiscount, 2);
                    $lineDiscount = round($line['manual_discount'] + $receiptDiscountShare, 2);
                    $netSubtotal = round($line['subtotal'] - $lineDiscount, 2);
                    $itemRows[] = [
                        'product_id' => $product->id,
                        'product_unit_id' => $unit->id,
                        'product_price_id' => $line['product_price_id'],
                        'price_type' => $line['price_type'],
                        'product_name' => $product->name,
                        'product_sku' => $product->sku,
                        'barcode' => $line['barcode'] ?: $unit->activeBarcode()?->barcode,
                        'unit_name' => $unit->name,
                        'unit_conversion' => $unit->conversion_quantity,
                        'unit_price' => $line['unit_price'],
                        'real_price' => $line['real_price'],
                        'is_price_override' => $line['is_price_override'],
                        'quantity' => $line['quantity'],
                        'quantity_in_base_unit' => $baseQuantity,
                        'subtotal' => $line['subtotal'],
                        'gross_subtotal' => $line['subtotal'],
                        'discount_percentage' => $line['discount_percentage'],
                        'discount_amount' => $line['manual_discount'],
                        'manual_discount_amount' => $line['manual_discount'],
                        'discount_reason' => $line['manual_discount'] > 0 ? $line['discount_reason'] : null,
                        'receipt_discount_amount' => $receiptDiscountShare,
                        'total_discount_amount' => $lineDiscount,
                        'net_subtotal' => $netSubtotal,
                        ...SaleItem::costSnapshot($baseQuantity, $costs->get($product->id), $netSubtotal),
                        'stock_processed' => false,
                    ];
                }
                $sale->items()->createMany($itemRows);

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

    /**
     * Non-cash payments are applied first; cash covers the rest and is the only
     * source of change. A single non-cash payment always settles the exact total.
     *
     * @param  list<array{amount_received: float, method: PaymentMethod, fields: list<array{key: string, label: string, value: string}>, reference: string|null}>  $payments
     * @return list<array<string, mixed>>
     */
    private function allocatePayments(array $payments, float $total): array
    {
        $remaining = $total;
        $rows = [];
        foreach ($payments as $index => $payment) {
            if ($payment['method']->isCash()) {
                continue;
            }
            $received = count($payments) === 1 ? $total : round((float) $payment['amount_received'], 2);
            if ($received > $remaining + 0.001) {
                throw ValidationException::withMessages([
                    "payments.$index.amount_received" => 'Pembayaran non-tunai melebihi sisa tagihan.',
                ]);
            }
            $remaining = round($remaining - $received, 2);
            $rows[$index] = $this->paymentRow($payment, $received, $received, 0);
        }
        foreach ($payments as $index => $payment) {
            if (! $payment['method']->isCash()) {
                continue;
            }
            $received = round((float) $payment['amount_received'], 2);
            $amount = min($received, $remaining);
            $remaining = round($remaining - $amount, 2);
            $rows[$index] = $this->paymentRow($payment, $amount, $received, round($received - $amount, 2));
        }
        if ($remaining > 0.001) {
            throw ValidationException::withMessages(['amount_received' => 'Uang diterima masih kurang.']);
        }
        ksort($rows);

        return array_values($rows);
    }

    /**
     * @param  array{method: PaymentMethod, fields: list<array{key: string, label: string, value: string}>, reference: string|null}  $payment
     * @return array<string, mixed>
     */
    private function paymentRow(array $payment, float $amount, float $received, float $change): array
    {
        $method = $payment['method'];
        $isCash = $method->isCash();

        return [
            'payment_method_id' => $method->id,
            'method_code' => $method->code,
            'method_name' => $method->name,
            'affects_cash_drawer' => $isCash,
            'amount' => $amount,
            'amount_received' => $received,
            'change_amount' => $change,
            'reference' => $isCash ? null : $payment['reference'],
            'fields' => $isCash || $payment['fields'] === [] ? null : $payment['fields'],
        ];
    }

    /**
     * Retried syncs must match what the device sent the first time. A single
     * payment keeps the original fingerprint shape so sales synced before
     * sale_payments existed still match when re-sent.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  list<array{method: PaymentMethod, amount_received: float, submitted_fields: array<string, string>, submitted_reference: string|null}>  $payments
     */
    private function fingerprint(User $user, array $items, float $discount, ?float $discountPercentage, ?string $discountReason, array $payments, Carbon $completedAt, ?string $invoiceNumber): string
    {
        $submitted = array_map(fn (array $payment): array => [
            'payment_method' => $payment['method']->code,
            'payment_reference' => $payment['submitted_reference'],
            'payment_fields' => collect($payment['submitted_fields'])
                ->map(fn (mixed $value): string => is_scalar($value) ? trim((string) $value) : '')
                ->filter(fn (string $value): bool => $value !== '')
                ->sortKeys()
                ->all(),
            'amount_received' => $payment['amount_received'],
        ], $payments);

        $data = [
            'user_id' => $user->id,
            'items' => $items,
            'discount' => $discount,
            'discount_percentage' => $discountPercentage,
            'discount_reason' => $discountReason,
        ];
        if (count($submitted) === 1) {
            $data = [...$data, ...$submitted[0]];
        } else {
            $data['payments'] = $submitted;
        }
        $data['completed_at'] = $completedAt->toIso8601String();
        if ($invoiceNumber !== null) {
            $data['invoice_number'] = $invoiceNumber;
        }

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }

    private function nextInvoiceNumber(?int $businessId): string
    {
        $date = now()->toDateString();
        if ($businessId !== null) {
            Business::query()->whereKey($businessId)->lockForUpdate()->firstOrFail();
        }
        $sequence = InvoiceSequence::withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->whereDate('sequence_date', $date)
            ->first();
        if (! $sequence) {
            $sequence = InvoiceSequence::withoutGlobalScopes()->create([
                'business_id' => $businessId,
                'sequence_date' => $date,
                'current_value' => 0,
            ]);
        }
        $sequence->current_value++;
        $sequence->save();

        return $this->formatInvoiceNumber($sequence->current_value);
    }

    private function formatInvoiceNumber(int $sequence): string
    {
        return 'INV-'.now()->format('ymd').'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }

    /** @return array{date: string, time: string} */
    private function localClock(CashierShift $shift, Carbon $completedAt, ?string $localDate, ?string $localTime): array
    {
        if (filled($localDate) && filled($localTime)) {
            $time = strlen($localTime) === 5 ? $localTime.':00' : $localTime;

            return ['date' => $localDate, 'time' => $time];
        }

        $offset = (int) ($shift->location?->timezone_offset ?? config('pos.display_timezone_offset', 420));
        $local = $completedAt->copy()->utc()->addMinutes($offset);

        return ['date' => $local->toDateString(), 'time' => $local->format('H:i:s')];
    }

    private function loadReceiptRelations(Sale $sale): Sale
    {
        return $sale->load(['items', 'payments', 'cashier', 'shift']);
    }
}
