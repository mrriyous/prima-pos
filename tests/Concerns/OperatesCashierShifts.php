<?php

namespace Tests\Concerns;

use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Services\Sales\SaleCheckoutService;
use App\Services\Shifts\StoreOperationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

trait OperatesCashierShifts
{
    protected function openShift(User $cashier, float $openingBalance = 100000, ?PosMachine $machine = null): CashierShift
    {
        $this->actingAs($cashier);

        return app(StoreOperationService::class)->openShift($cashier, $machine ?? $this->posMachine(), $openingBalance);
    }

    protected function posMachine(): PosMachine
    {
        return PosMachine::query()->firstOrCreate(['code' => 'POS-01'], ['name' => 'Mesin POS 01', 'is_active' => true]);
    }

    protected function checkout(
        CashierShift $shift,
        Product $product,
        int $quantity,
        float $amountReceived = 0,
        string $method = Sale::PAYMENT_CASH,
        ?string $idempotencyKey = null,
        ?string $reference = null,
    ): Sale {
        return app(SaleCheckoutService::class)->checkout(
            $shift->cashier,
            $shift,
            $idempotencyKey ?? (string) Str::uuid(),
            [['product_id' => $product->id, 'product_unit_id' => (int) $product->units()->value('id'), 'quantity' => $quantity, 'discount' => 0]],
            0,
            null,
            null,
            [['method' => $method, 'reference' => $reference, 'fields' => [], 'amount_received' => $amountReceived]],
            Carbon::now(),
        );
    }

    protected function assertRejected(string $field, callable $action): void
    {
        try {
            $action();
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());

            return;
        }

        $this->fail("Expected a validation error for [{$field}].");
    }
}
