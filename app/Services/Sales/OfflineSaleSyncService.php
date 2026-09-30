<?php

namespace App\Services\Sales;

use App\Models\CashierShift;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Persists the immutable commercial snapshot captured by an offline POS.
 * Catalog prices and unit conversions may have changed by delivery time, so
 * they are used only to verify product ownership, never to rebuild the sale.
 */
class OfflineSaleSyncService
{
    /** @param array<string, mixed> $data */
    public function sync(User $user, CashierShift $shift, string $idempotencyKey, array $data): Sale
    {
        $completedAt = Carbon::parse((string) $data['occurred_at'])->utc();
        $fingerprint = hash('sha256', json_encode([
            'user_id' => $user->id,
            'shift_id' => $shift->id,
            'receipt' => $data,
        ], JSON_THROW_ON_ERROR));

        try {
            return DB::transaction(function () use ($user, $shift, $idempotencyKey, $fingerprint, $data, $completedAt): Sale {
                // Serialize delivery with shift closing so the closing snapshot
                // cannot include only part of an in-flight sale.
                $shift = CashierShift::query()->lockForUpdate()->findOrFail($shift->id);
                $existing = Sale::query()->where('idempotency_key', $idempotencyKey)->lockForUpdate()->first();
                if ($existing) {
                    if ($existing->checkout_fingerprint !== $fingerprint || (int) $existing->user_id !== (int) $user->id) {
                        throw ValidationException::withMessages([
                            'client_receipt_id' => 'Identitas transaksi sudah digunakan untuk pembayaran yang berbeda.',
                        ]);
                    }

                    return $this->loadReceiptRelations($existing);
                }

                $items = $this->verifiedItems((array) $data['items']);
                $snapshot = (array) $data['snapshot'];
                $this->validateTotals($items, $snapshot);
                $paymentRows = $this->verifiedPayments((array) $data['payments'], (float) $snapshot['total']);
                $discount = (array) $data['discount'];
                $localClock = $this->localClock(
                    $shift,
                    $completedAt,
                    $data['local_date'] ?? null,
                    $data['local_time'] ?? null,
                );

                $sale = Sale::create([
                    'business_id' => $shift->business_id,
                    'location_id' => $shift->location_id,
                    'location_code' => $shift->location?->code,
                    'invoice_number' => $data['invoice_number'],
                    'idempotency_key' => $idempotencyKey,
                    'checkout_fingerprint' => $fingerprint,
                    'cashier_shift_id' => $shift->id,
                    'user_id' => $user->id,
                    'cashier_username' => $user->username,
                    'status' => Sale::STATUS_COMPLETED,
                    'subtotal' => $snapshot['subtotal'],
                    'discount' => (float) $snapshot['item_discount'] + (float) $snapshot['receipt_discount'],
                    'item_discount_amount' => $snapshot['item_discount'],
                    'receipt_discount_amount' => $snapshot['receipt_discount'],
                    'receipt_discount_percentage' => $discount['mode'] === 'percent' ? $discount['value'] : null,
                    'discount_reason' => (float) $snapshot['receipt_discount'] > 0 && filled($discount['reason'])
                        ? trim((string) $discount['reason'])
                        : null,
                    'total' => $snapshot['total'],
                    'completed_at' => $completedAt,
                    'local_date' => $localClock['date'],
                    'local_time' => $localClock['time'],
                ]);
                $sale->payments()->createMany($paymentRows);
                $sale->items()->createMany(array_map(fn (array $item): array => [
                    'product_id' => $item['product_id'],
                    'product_unit_id' => $item['product_unit_id'],
                    'product_name' => $item['product_name'],
                    'product_sku' => $item['sku'],
                    'barcode' => $item['barcode'],
                    'unit_name' => $item['unit'],
                    'unit_conversion' => $item['unit_conversion'],
                    'unit_price' => $item['unit_price'],
                    'quantity' => $item['quantity'],
                    'quantity_in_base_unit' => $item['quantity_in_base_unit'],
                    'subtotal' => $item['gross_subtotal'],
                    'gross_subtotal' => $item['gross_subtotal'],
                    'discount_percentage' => $item['discount_mode'] === 'percent' ? $item['discount_value'] : null,
                    'discount_amount' => $item['discount_amount'],
                    'manual_discount_amount' => $item['discount_amount'],
                    'discount_reason' => (float) $item['discount_amount'] > 0 && filled($item['discount_reason'])
                        ? trim((string) $item['discount_reason'])
                        : null,
                    'receipt_discount_amount' => $item['receipt_discount_amount'],
                    'total_discount_amount' => $item['total_discount_amount'],
                    'net_subtotal' => $item['net_subtotal'],
                    'stock_processed' => false,
                ], $items));

                $sale->receipts()->create([
                    'invoice_number' => $sale->invoice_number,
                    'receipt_text' => $data['receipt_text'],
                ]);

                if ($shift->status === CashierShift::STATUS_CLOSED && $shift->closing_counted_balance !== null) {
                    $shift->refresh();
                    $expected = $shift->expected_balance;
                    $shift->update([
                        'expected_closing_balance' => $expected,
                        'difference' => (float) $shift->closing_counted_balance - $expected,
                    ]);
                }

                activity()->performedOn($sale)->causedBy($user)->withProperties([
                    'invoice_number' => $sale->invoice_number,
                    'payments' => array_map(fn (array $row): array => [
                        'method' => $row['method_code'],
                        'amount' => $row['amount'],
                        'reference' => $row['reference'],
                    ], $paymentRows),
                    'discount' => $sale->discount,
                    'item_discount' => $sale->item_discount_amount,
                    'receipt_discount' => $sale->receipt_discount_amount,
                    'discount_reason' => $sale->discount_reason,
                    'total' => $sale->total,
                    'source' => 'offline_pos_snapshot',
                ])->log('Penjualan disinkronkan');

                return $this->loadReceiptRelations($sale);
            });
        } catch (QueryException $exception) {
            $existing = Sale::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing && $existing->checkout_fingerprint === $fingerprint && (int) $existing->user_id === (int) $user->id) {
                return $this->loadReceiptRelations($existing);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function verifiedItems(array $items): array
    {
        $productIds = collect($items)->pluck('product_id')->map(fn (mixed $id): int => (int) $id)->unique();
        $unitIds = collect($items)->pluck('product_unit_id')->map(fn (mixed $id): int => (int) $id)->unique();
        $products = Product::withTrashed()->whereIn('id', $productIds)->get()->keyBy('id');
        $units = ProductUnit::withTrashed()->whereIn('id', $unitIds)->get()->keyBy('id');

        return collect($items)->values()->map(function (array $item, int $index) use ($products, $units): array {
            $product = $products->get((int) $item['product_id']);
            $unit = $units->get((int) $item['product_unit_id']);
            if (! $product instanceof Product || ! $unit instanceof ProductUnit || (int) $unit->product_id !== (int) $product->id) {
                throw ValidationException::withMessages([
                    "items.$index.product_id" => 'Produk atau satuan pada struk tidak sesuai dengan perangkat ini.',
                ]);
            }

            $gross = $this->money((float) $item['gross_subtotal']);
            $itemDiscount = $this->money((float) $item['discount_amount']);
            $receiptDiscount = $this->money((float) $item['receipt_discount_amount']);
            $totalDiscount = $this->money((float) $item['total_discount_amount']);
            $expectedItemDiscount = $item['discount_mode'] === 'percent'
                ? $this->money($gross * min(100, (float) $item['discount_value']) / 100)
                : $this->money(min($gross, (float) $item['discount_value']));

            $this->assertAmount("items.$index.gross_subtotal", $gross, (float) $item['unit_price'] * (int) $item['quantity']);
            $this->assertQuantity("items.$index.quantity_in_base_unit", (float) $item['quantity_in_base_unit'], (int) $item['quantity'] * (float) $item['unit_conversion']);
            $this->assertAmount("items.$index.discount_amount", $itemDiscount, $expectedItemDiscount);
            $this->assertAmount("items.$index.total_discount_amount", $totalDiscount, $itemDiscount + $receiptDiscount);
            $this->assertAmount("items.$index.net_subtotal", (float) $item['net_subtotal'], $gross - $totalDiscount);

            return $item;
        })->all();
    }

    /** @param list<array<string, mixed>> $items @param array<string, mixed> $snapshot */
    private function validateTotals(array $items, array $snapshot): void
    {
        $subtotal = collect($items)->sum(fn (array $item): float => (float) $item['gross_subtotal']);
        $itemDiscount = collect($items)->sum(fn (array $item): float => (float) $item['discount_amount']);
        $receiptDiscount = collect($items)->sum(fn (array $item): float => (float) $item['receipt_discount_amount']);
        $this->assertAmount('subtotal', (float) $snapshot['subtotal'], $subtotal);
        $this->assertAmount('item_discount', (float) $snapshot['item_discount'], $itemDiscount);
        $this->assertAmount('discount.amount', (float) $snapshot['receipt_discount'], $receiptDiscount);
        $this->assertAmount(
            'total',
            (float) $snapshot['total'],
            (float) $snapshot['subtotal'] - (float) $snapshot['item_discount'] - (float) $snapshot['receipt_discount'],
        );
    }

    /** @param list<array<string, mixed>> $payments @return list<array<string, mixed>> */
    private function verifiedPayments(array $payments, float $total): array
    {
        $methods = PaymentMethod::query()->whereIn('code', collect($payments)->pluck('method'))->get()->keyBy('code');
        $rows = [];
        $settled = 0.0;
        foreach ($payments as $index => $payment) {
            $amount = $this->money((float) $payment['amount']);
            $received = $this->money((float) $payment['amount_received']);
            $change = $this->money((float) $payment['change']);
            $this->assertAmount("payments.$index.change", $change, max(0, $received - $amount));
            $settled += $amount;
            $method = $methods->get((string) $payment['method']);
            $rows[] = [
                'payment_method_id' => $method?->id,
                'method_code' => $payment['method'],
                'method_name' => $payment['name'],
                'affects_cash_drawer' => $payment['affects_cash_drawer'],
                'amount' => $amount,
                'amount_received' => $received,
                'change_amount' => $change,
                'reference' => $payment['reference'],
                'fields' => $payment['field_snapshot'] === [] ? null : $payment['field_snapshot'],
            ];
        }
        $this->assertAmount('payments', $settled, $total);

        return $rows;
    }

    private function assertAmount(string $key, float $submitted, float $expected): void
    {
        if (abs($this->money($submitted) - $this->money($expected)) > 0.001) {
            throw ValidationException::withMessages([$key => 'Nilai transaksi pada struk tidak konsisten.']);
        }
    }

    private function assertQuantity(string $key, float $submitted, float $expected): void
    {
        if (abs(round($submitted, 4) - round($expected, 4)) > 0.00001) {
            throw ValidationException::withMessages([$key => 'Jumlah satuan pada struk tidak konsisten.']);
        }
    }

    private function money(float $value): float
    {
        return round($value, 2);
    }

    /** @return array{date: string, time: string} */
    private function localClock(CashierShift $shift, Carbon $completedAt, ?string $localDate, ?string $localTime): array
    {
        if (filled($localDate) && filled($localTime)) {
            return ['date' => $localDate, 'time' => strlen($localTime) === 5 ? $localTime.':00' : $localTime];
        }
        $offset = (int) ($shift->location?->timezone_offset ?? config('pos.display_timezone_offset', 420));
        $local = $completedAt->copy()->utc()->addMinutes($offset);

        return ['date' => $local->toDateString(), 'time' => $local->format('H:i:s')];
    }

    private function loadReceiptRelations(Sale $sale): Sale
    {
        return $sale->load(['items', 'payments', 'cashier', 'shift.posMachine']);
    }
}
