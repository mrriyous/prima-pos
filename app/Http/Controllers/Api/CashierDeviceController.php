<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CashierLoginRequest;
use App\Http\Requests\Api\CloseCashierApiShiftRequest;
use App\Http\Requests\Api\SyncCashierSaleRequest;
use App\Http\Requests\OpenCashierShiftRequest;
use App\Models\CashierShift;
use App\Models\PosMachine;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\CashierApiSessionService;
use App\Services\CashierSessionService;
use App\Services\SaleCheckoutService;
use App\Services\StoreOperationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashierDeviceController extends Controller
{
    public function health(Request $request): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');

        return response()->json([
            'status' => 'ok',
            'pos_machine' => ['id' => $machine->id, 'name' => $machine->name, 'code' => $machine->code],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function login(
        CashierLoginRequest $request,
        CashierSessionService $cashierSessions,
        CashierApiSessionService $apiSessions,
    ): JsonResponse {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        if (Str::upper((string) $request->validated('pos_machine_number')) !== $machine->code) {
            throw ValidationException::withMessages(['pos_machine_number' => 'Nomor Mesin POS tidak sesuai dengan token perangkat.']);
        }

        $user = User::query()
            ->whereRaw('LOWER(username) = ?', [Str::lower((string) $request->validated('username'))])
            ->where('role', User::ROLE_CASHIER)
            ->where('is_active', true)
            ->first();

        if (! $user || ! Hash::check((string) $request->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['username' => 'Username atau kata sandi tidak sesuai.']);
        }

        $cashierSessions->assertCanLogin($user, $machine);
        $issued = $apiSessions->issue($user, $machine);
        $openShift = CashierShift::query()
            ->where('user_id', $user->id)
            ->where('pos_machine_id', $machine->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();

        return response()->json([
            'token' => $issued['token'],
            'expires_at' => $issued['session']->expires_at->toIso8601String(),
            'user' => ['id' => $user->id, 'name' => $user->name, 'username' => $user->username],
            'shift' => $openShift ? $this->shiftPayload($openShift) : null,
        ]);
    }

    public function exportProducts(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo json_encode(['type' => 'metadata', 'generated_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR)."\n";
            ProductUnit::query()
                ->with(['product.inventoryBalances', 'barcodes', 'prices'])
                ->where('is_active', true)
                ->whereHas('product', fn ($query) => $query->where('is_active', true))
                ->orderBy('id')
                ->chunkById(250, function ($units): void {
                    foreach ($units as $unit) {
                        echo json_encode($this->productPayload($unit), JSON_THROW_ON_ERROR)."\n";
                    }
                });
        }, 'prima-pos-products-'.now()->format('YmdHis').'.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function lookupProduct(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('query'));
        if ($query === '') {
            throw ValidationException::withMessages(['query' => 'Barcode, SKU, atau nama produk wajib diisi.']);
        }

        $base = ProductUnit::query()
            ->with(['product.inventoryBalances', 'barcodes', 'prices'])
            ->where('is_active', true)
            ->whereHas('product', fn ($builder) => $builder->where('is_active', true));
        $unit = (clone $base)
            ->where(function ($builder) use ($query): void {
                $builder->whereHas('barcodes', fn ($barcode) => $barcode->where('barcode', $query)->where('is_active', true))
                    ->orWhereHas('product', fn ($product) => $product->where('sku', $query));
            })
            ->first()
            ?? (clone $base)->whereHas('product', fn ($product) => $product->where('name', 'like', '%'.$query.'%'))->first();

        if (! $unit) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        return response()->json(['product' => $this->productPayload($unit)]);
    }

    public function syncSale(SyncCashierSaleRequest $request, SaleCheckoutService $checkout): JsonResponse
    {
        $data = $request->saleData();
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $shiftMatchesDevice = CashierShift::query()
            ->whereKey($data['shift_id'])
            ->where('user_id', $request->user()->id)
            ->where('pos_machine_id', $machine->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->exists();
        if (! $shiftMatchesDevice) {
            throw ValidationException::withMessages([
                'shift_id' => 'Shift transaksi tidak lagi aktif pada perangkat ini.',
            ]);
        }

        $items = collect($data['items'])->map(function (array $item): array {
            $isPercent = $item['discount_mode'] === 'percent';

            return [
                'product_id' => $item['product_id'],
                'product_unit_id' => $item['product_unit_id'],
                'barcode' => $item['barcode'] ?? null,
                'quantity' => $item['quantity'],
                'discount' => $isPercent ? 0 : $item['discount_value'],
                'discount_percentage' => $isPercent ? $item['discount_value'] : null,
                'discount_reason' => $item['discount_reason'] ?? null,
            ];
        })->all();
        $receiptDiscount = $data['discount'];
        $receiptPercent = $receiptDiscount['mode'] === 'percent';
        $payment = $data['payment'];
        $idempotencyKey = Uuid::uuid5(Uuid::NAMESPACE_URL, 'prima-pos:'.$data['client_receipt_id'])->toString();

        $sale = $checkout->checkout(
            $request->user(),
            $idempotencyKey,
            $items,
            $receiptPercent ? 0 : $receiptDiscount['value'],
            $receiptPercent ? $receiptDiscount['value'] : null,
            $receiptDiscount['reason'] ?? null,
            (string) $payment['method'],
            $payment['reference'] ?? null,
            (float) $payment['amount_received'],
            Carbon::parse($data['occurred_at'])->utc(),
        );

        return response()->json([
            'message' => 'Penjualan tersinkron.',
            'sale_id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
        ]);
    }

    public function openShift(OpenCashierShiftRequest $request, StoreOperationService $service): JsonResponse
    {
        $shift = $service->openShift($request->user(), (float) $request->validated('opening_balance'));

        return response()->json(['message' => 'Shift berhasil dibuka.', 'shift' => $this->shiftPayload($shift)]);
    }

    public function closeShift(CloseCashierApiShiftRequest $request, CashierShift $shift, StoreOperationService $service): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        if ((int) $shift->user_id !== (int) $request->user()->id
            || (int) $shift->pos_machine_id !== (int) $machine->id
            || $shift->status !== CashierShift::STATUS_OPEN) {
            abort(404);
        }
        $closed = $service->closeShift(
            $request->user(),
            (float) $request->validated('counted_cash'),
            $request->validated('closing_notes'),
        );

        return response()->json(['message' => 'Shift berhasil ditutup.', 'shift' => $this->shiftPayload($closed)]);
    }

    /** @return array<string, mixed> */
    private function productPayload(ProductUnit $unit): array
    {
        $product = $unit->product;
        $activePrice = $unit->activeRetailPrice();
        $price = (float) ($activePrice ? $activePrice->amount : $product->selling_price);
        $balance = $product->inventoryBalances->first();
        $baseStock = (float) ($balance ? $balance->quantity : $product->stock_quantity);

        return [
            'product_id' => $product->id,
            'product_unit_id' => $unit->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit_name' => $unit->name,
            'unit_abbreviation' => $unit->abbreviation,
            'barcode' => $unit->activeBarcode()?->barcode,
            'price' => $price,
            'stock' => floor($baseStock / (float) $unit->conversion_quantity),
            'updated_at' => ($product->updated_at->greaterThan($unit->updated_at) ? $product->updated_at : $unit->updated_at)->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function shiftPayload(CashierShift $shift): array
    {
        return [
            'id' => $shift->id,
            'opened_at' => $shift->opened_at->toIso8601String(),
            'opening_balance' => (float) $shift->opening_balance,
            'status' => $shift->status,
        ];
    }
}
