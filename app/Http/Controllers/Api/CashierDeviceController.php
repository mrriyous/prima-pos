<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AssignPosDeviceRequest;
use App\Http\Requests\Api\CashierInvoiceSequenceRequest;
use App\Http\Requests\Api\CashierLoginRequest;
use App\Http\Requests\Api\CashierProductSearchRequest;
use App\Http\Requests\Api\CashierSaleHistoryRequest;
use App\Http\Requests\Api\CloseCashierApiShiftRequest;
use App\Http\Requests\Api\HoldCashierTransactionRequest;
use App\Http\Requests\Api\RefundCashierSaleRequest;
use App\Http\Requests\Api\SyncCashierSaleRequest;
use App\Http\Requests\Api\SyncCashMovementRequest;
use App\Http\Requests\OpenCashierShiftRequest;
use App\Http\Resources\Cashier\BusinessResource;
use App\Http\Resources\Cashier\DeviceResource;
use App\Http\Resources\Cashier\HeldTransactionResource;
use App\Http\Resources\Cashier\LocationResource;
use App\Http\Resources\Cashier\ProductBarcodeResource;
use App\Http\Resources\Cashier\ProductResource;
use App\Http\Resources\Cashier\RecalledTransactionResource;
use App\Http\Resources\Cashier\RefundResource;
use App\Http\Resources\Cashier\SaleResource;
use App\Http\Resources\Cashier\ShiftOverviewResource;
use App\Http\Resources\Cashier\ShiftResource;
use App\Models\CashierShift;
use App\Models\HeldTransaction;
use App\Models\InventoryCostingPolicy;
use App\Models\PosMachine;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;
use App\Services\Auth\AuthenticationRevocationService;
use App\Services\Business\PaymentMethodService;
use App\Services\Business\ReceiptTemplateService;
use App\Services\Pos\CashierApiSessionService;
use App\Services\Pos\CashierSessionService;
use App\Services\Pos\PosDeviceCredentialService;
use App\Services\Sales\CashierHeldTransactionService;
use App\Services\Sales\OfflineSaleSyncService;
use App\Services\Sales\SaleCheckoutService;
use App\Services\Sales\SaleReturnService;
use App\Services\Shifts\StoreOperationService;
use App\Services\Shifts\ZReportService;
use App\Services\Subscription\SubscriptionService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashierDeviceController extends Controller
{
    private const PRODUCT_SEARCH_LIMIT = 8;

    public function assignDevice(AssignPosDeviceRequest $request, PosDeviceCredentialService $credentials): JsonResponse
    {
        $machine = $credentials->assign((string) $request->validated('token'), (string) $request->validated('installation_id'));
        app(TenantContext::class)->set($machine->business, $machine->location);

        return response()->json(DeviceResource::make($machine)->resolve($request));
    }

    public function health(Request $request): JsonResponse
    {
        return response()->json([
            'error' => false,
            ...DeviceResource::make($this->machine($request))->resolve($request),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function bootstrap(Request $request, PaymentMethodService $paymentMethods, SubscriptionService $subscriptions, ReceiptTemplateService $receiptTemplates): JsonResponse
    {
        $machine = $this->machine($request);
        $location = $machine->assignedLocation();
        $methods = $paymentMethods->forCheckout();

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'business' => BusinessResource::make($machine->business)->resolve($request),
            'location' => LocationResource::make($location)->resolve($request),
            'receipt' => $receiptTemplates->resolve($location),
            'inventory_costing' => [
                'method' => InventoryCostingPolicy::query()->where('business_id', $machine->business_id)->whereNull('ended_at')->orderByDesc('id')->value('method') ?? 'mav',
                'receiving_delivery_cost' => true,
            ],
            'pos_machine' => [
                'id' => $machine->id,
                'name' => $machine->name,
                'code' => $machine->code,
                'assigned_at' => $machine->device_assigned_at?->toIso8601String(),
                'supervisor_pin' => $machine->supervisorPinVerifier(),
            ],
            'subscription' => $subscriptions->summary($machine->business),
            'payment_methods' => $methods,
            'payment_methods_version' => $paymentMethods->catalogVersion($methods),
        ]);
    }

    public function paymentMethods(Request $request, PaymentMethodService $paymentMethods): JsonResponse|Response
    {
        $methods = $paymentMethods->forCheckout();
        $version = $paymentMethods->catalogVersion($methods);

        if (in_array('"'.$version.'"', $request->getETags(), true)) {
            return response()->noContent(304)->setEtag($version);
        }

        return response()->json([
            'version' => $version,
            'generated_at' => now()->toIso8601String(),
            'payment_methods' => $methods,
        ])->setEtag($version);
    }

    public function endSessionForDeviceChange(Request $request): JsonResponse
    {
        app(AuthenticationRevocationService::class)->revokeCashier(
            $request->user(),
            'Koneksi perangkat diubah dari aplikasi kasir.',
        );

        return response()->json(['message' => 'Sesi kasir ditutup.']);
    }

    public function login(
        CashierLoginRequest $request,
        CashierSessionService $cashierSessions,
        CashierApiSessionService $apiSessions,
    ): JsonResponse {
        $machine = $this->machine($request);
        $user = $request->authenticate($machine);
        $cashierSessions->assertCanLogin($user, $machine);
        $issued = $apiSessions->issue($user, $machine);
        $openShift = CashierShift::query()->runBy($user, $machine)->open()->first();

        return response()->json([
            'token' => $issued['token'],
            'expires_at' => $issued['session']->expires_at->toIso8601String(),
            'user' => ['id' => $user->id, 'name' => $user->name, 'username' => $user->username],
            'store_code' => $machine->assignedLocation()->code,
            'shift' => $openShift ? ShiftResource::make($openShift)->resolve($request) : null,
        ]);
    }

    public function invoiceSequence(CashierInvoiceSequenceRequest $request): JsonResponse
    {
        $machine = $this->machine($request);
        $date = $request->localDate();
        $prefix = $machine->invoicePrefix($date);

        return response()->json([
            'date' => $date,
            'last_sequence' => Sale::lastSequenceForPrefix($machine->id, $prefix),
            'prefix' => $prefix,
        ]);
    }

    public function exportProducts(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo json_encode(['type' => 'metadata', 'generated_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR)."\n";
            ProductUnit::query()->forCashier()->chunkById(250, function ($units): void {
                foreach ($units as $unit) {
                    echo json_encode(ProductResource::make($unit)->resolve(), JSON_THROW_ON_ERROR)."\n";
                }
            });
        }, 'prima-pos-products-'.now()->format('YmdHis').'.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function exportProductBarcodes(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo json_encode(['type' => 'metadata', 'generated_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR)."\n";
            ProductBarcode::query()
                ->where('is_active', true)
                ->whereIn('product_unit_id', ProductUnit::query()->sellable()->select('id'))
                ->chunkById(500, function ($barcodes): void {
                    foreach ($barcodes as $barcode) {
                        echo json_encode(ProductBarcodeResource::make($barcode)->resolve(), JSON_THROW_ON_ERROR)."\n";
                    }
                });
        }, 'prima-pos-product-barcodes-'.now()->format('YmdHis').'.txt', ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function lookupProduct(CashierProductSearchRequest $request): JsonResponse
    {
        $query = $request->searchTerm();
        $unit = ProductUnit::query()->forCashier()->matchingCode($query)->saleOrdered()->first()
            ?? ProductUnit::query()->forCashier()->matchingText($query)->saleOrdered()->first();

        if (! $unit) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        return response()->json(['product' => ProductResource::make($unit)->resolve($request)]);
    }

    public function searchProducts(CashierProductSearchRequest $request): JsonResponse
    {
        $query = $request->searchTerm();
        $units = ProductUnit::query()->forCashier()->matchingCode($query)->saleOrdered()->limit(self::PRODUCT_SEARCH_LIMIT)->get();
        $remaining = self::PRODUCT_SEARCH_LIMIT - $units->count();
        if ($remaining > 0) {
            $units = $units->concat(ProductUnit::query()
                ->forCashier()
                ->whereNotIn('id', $units->modelKeys())
                ->matchingText($query)
                ->saleOrdered()
                ->limit($remaining)
                ->get());
        }

        return response()->json(['products' => ProductResource::collection($units)->resolve($request)]);
    }

    public function syncSale(SyncCashierSaleRequest $request, SaleCheckoutService $checkout, OfflineSaleSyncService $offlineSync): JsonResponse
    {
        $data = $request->saleData();
        [$shift, $cashier] = $request->origin($this->machine($request));

        if ($data['snapshot'] !== null) {
            $sale = $offlineSync->sync($cashier, $shift, $request->idempotencyKey(), $data);
        } else {
            $receiptPercent = $data['discount']['mode'] === 'percent';
            $sale = $checkout->checkout(
                $cashier,
                $shift,
                $request->idempotencyKey(),
                $request->checkoutItems(),
                $receiptPercent ? 0 : $data['discount']['value'],
                $receiptPercent ? $data['discount']['value'] : null,
                $data['discount']['reason'],
                $data['payments'],
                Carbon::parse($data['occurred_at'])->utc(),
                $data['invoice_number'],
                $data['local_date'],
                $data['local_time'],
            );
        }

        return response()->json([
            'message' => 'Penjualan tersinkron.',
            'sale_id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
        ]);
    }

    public function sales(CashierSaleHistoryRequest $request): JsonResponse
    {
        $sales = Sale::query()
            ->with(['cashier', 'location', 'shift', 'payments', 'items.productUnit', 'items.returnItems', 'returns'])
            ->onMachine($this->machine($request)->id)
            ->invoiceContains($request->validated('invoice_number'))
            ->localDateBetween('completed_at', $request->validated('date_from'), $request->validated('date_to'))
            ->latest('completed_at')
            ->limit(100)
            ->get();

        return response()->json(['sales' => SaleResource::collection($sales)->resolve($request)]);
    }

    public function refundSale(RefundCashierSaleRequest $request, Sale $sale, SaleReturnService $returns): JsonResponse
    {
        $machine = $this->machine($request);
        abort_unless($sale->shift()->onMachine($machine->id)->exists(), 404);
        $processingShift = CashierShift::query()->runBy($request->user(), $machine)->open()->first()
            ?? throw ValidationException::withMessages(['shift' => 'Buka Shift dulu untuk memproses pengembalian.']);

        $saleReturn = $returns->refund(
            $request->user(),
            $sale,
            $request->returnItems(),
            (string) ($request->validated('notes') ?? ''),
            $processingShift->id,
            null,
            (string) $request->validated('refund_method'),
            $request->validated('reference_number'),
            (string) $request->validated('idempotency_key'),
            SaleReturn::APPROVAL_SUPERVISOR_MODE,
        );
        $saleReturn->loadMissing(['sale', 'items.saleItem.productUnit', 'payments']);
        $sale->refresh()->load(['cashier', 'location', 'shift', 'items.productUnit', 'items.returnItems', 'returns']);

        return response()->json([
            'message' => 'Pengembalian berhasil diproses.',
            'refund' => RefundResource::make($saleReturn)->resolve($request),
            'sale' => SaleResource::make($sale)->resolve($request),
        ]);
    }

    public function openShift(OpenCashierShiftRequest $request, StoreOperationService $service): JsonResponse
    {
        $shift = $service->openShift($request->user(), $this->machine($request), (float) $request->validated('opening_balance'));

        return response()->json(['message' => 'Shift berhasil dibuka.', 'shift' => ShiftResource::make($shift)->resolve($request)]);
    }

    public function shiftOverview(Request $request): JsonResponse
    {
        $machine = $this->machine($request);
        $current = CashierShift::query()->withOverview()->runBy($request->user(), $machine)->open()->first();
        $previous = CashierShift::query()->withOverview()->onMachine($machine->id)->closed()->latest('closed_at')->first();

        return response()->json([
            'current_shift' => $current ? ShiftOverviewResource::make($current)->resolve($request) : null,
            'previous_shift' => $previous ? ShiftOverviewResource::make($previous)->resolve($request) : null,
        ]);
    }

    public function storeShiftMovement(SyncCashMovementRequest $request, CashierShift $shift, StoreOperationService $service): JsonResponse
    {
        $machine = $this->machine($request);
        abort_unless($shift->isRunBy($request->user(), $machine) && $shift->status === CashierShift::STATUS_OPEN, 404);

        $movement = $service->addMovement($request->user(), $machine, [
            'client_movement_id' => (string) $request->validated('client_movement_id'),
            'type' => (string) $request->validated('type'),
            'amount' => (float) $request->validated('amount'),
            'reason' => (string) $request->validated('reason'),
            'occurred_at' => (string) $request->validated('occurred_at'),
        ]);

        return response()->json([
            'message' => 'Pergerakan kas berhasil dicatat.',
            'movement_id' => $movement->id,
        ]);
    }

    public function heldTransactions(Request $request, CashierHeldTransactionService $holds): JsonResponse
    {
        $held = $holds->available($request->user(), $this->machine($request));

        return response()->json(['data' => HeldTransactionResource::collection($held)->resolve($request)]);
    }

    public function storeHeldTransaction(HoldCashierTransactionRequest $request, CashierHeldTransactionService $holds): JsonResponse
    {
        $held = $holds->hold($request->user(), $this->machine($request), $request->validated());

        return response()->json([
            'held_transaction' => HeldTransactionResource::make($held)->resolve($request),
        ], $held->wasRecentlyCreated ? 201 : 200);
    }

    public function recallHeldTransaction(Request $request, HeldTransaction $heldTransaction, CashierHeldTransactionService $holds): JsonResponse
    {
        $held = $holds->recall($request->user(), $this->machine($request), $heldTransaction);

        return response()->json(['held_transaction' => RecalledTransactionResource::make($held)->resolve($request)]);
    }

    public function zReports(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role === User::ROLE_ADMIN, 403);
        $reports = CashierShift::query()
            ->onMachine($this->machine($request)->id)
            ->whereNotNull('z_report')
            ->latest('closed_at')
            ->paginate(20);

        return response()->json([
            'reports' => $reports->getCollection()->pluck('z_report'),
            'next_page' => $reports->hasMorePages() ? $reports->currentPage() + 1 : null,
        ]);
    }

    public function zReportPreview(CloseCashierApiShiftRequest $request, CashierShift $shift, ZReportService $reports): JsonResponse
    {
        abort_unless($shift->isRunBy($request->user(), $this->machine($request)) && $shift->status === CashierShift::STATUS_OPEN, 404);

        return response()->json(['report' => $reports->render(
            $reports->snapshot($shift),
            (float) $request->validated('counted_cash'),
            $request->validated('closing_notes'),
            null,
            $request->integer('characters_per_line', 32),
        )]);
    }

    public function closeShift(CloseCashierApiShiftRequest $request, CashierShift $shift, StoreOperationService $service): JsonResponse
    {
        $machine = $this->machine($request);
        abort_unless($shift->isRunBy($request->user(), $machine), 404);

        if ($shift->status === CashierShift::STATUS_CLOSED) {
            abort_unless($shift->z_report !== null, 409);

            return response()->json(['message' => 'Shift sudah ditutup.', 'shift' => ShiftResource::make($shift)->resolve($request), 'report' => $shift->z_report]);
        }
        $closed = $service->closeShift(
            $request->user(),
            $machine,
            (float) $request->validated('counted_cash'),
            $request->validated('closing_notes'),
            $request->validated('report_revision'),
            $request->integer('characters_per_line', 32),
        );

        return response()->json(['message' => 'Shift berhasil ditutup.', 'shift' => ShiftResource::make($closed)->resolve($request), 'report' => $closed->z_report]);
    }

    /** The machine resolved from the device token by the cashier API middleware. */
    private function machine(Request $request): PosMachine
    {
        return $request->attributes->get('pos_machine');
    }
}
