<?php

namespace App\Http\Controllers\Api;

use App\Facades\Timezone;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AssignPosDeviceRequest;
use App\Http\Requests\Api\CashierInvoiceSequenceRequest;
use App\Http\Requests\Api\CashierLoginRequest;
use App\Http\Requests\Api\CashierSaleHistoryRequest;
use App\Http\Requests\Api\CloseCashierApiShiftRequest;
use App\Http\Requests\Api\HoldCashierTransactionRequest;
use App\Http\Requests\Api\RefundCashierSaleRequest;
use App\Http\Requests\Api\SyncCashierSaleRequest;
use App\Http\Requests\Api\SyncCashMovementRequest;
use App\Http\Requests\OpenCashierShiftRequest;
use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\HeldTransaction;
use App\Models\InventoryLocation;
use App\Models\Location;
use App\Models\PosMachine;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\Auth\AuthenticationRevocationService;
use App\Services\Business\PaymentMethodService;
use App\Services\Business\ReceiptTemplateService;
use App\Services\Pos\CashierApiSessionService;
use App\Services\Pos\CashierSessionService;
use App\Services\Sales\CashierHeldTransactionService;
use App\Services\Sales\OfflineSaleSyncService;
use App\Services\Sales\SaleCheckoutService;
use App\Services\Sales\SaleReturnService;
use App\Services\Shifts\StoreOperationService;
use App\Services\Shifts\ZReportService;
use App\Services\Subscription\SubscriptionService;
use App\Support\Access;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashierDeviceController extends Controller
{
    public function assignDevice(AssignPosDeviceRequest $request): JsonResponse
    {
        $tokenHash = hash('sha256', (string) $request->validated('token'));
        $installationHash = hash('sha256', (string) $request->validated('installation_id'));

        $machine = DB::transaction(function () use ($tokenHash, $installationHash): PosMachine {
            $machine = $this->deviceForCredential($tokenHash, $installationHash, lockForUpdate: true);

            if ($machine->device_installation_hash === null || $machine->device_assigned_at === null) {
                $machine->forceFill([
                    'device_installation_hash' => $machine->device_installation_hash === null
                        ? $installationHash
                        : $machine->device_installation_hash,
                    'device_assigned_at' => now(),
                    'device_last_used_at' => now(),
                ])->save();
            }

            return $machine;
        });

        app(TenantContext::class)->set($machine->business, $machine->location);

        return response()->json([
            'pos_machine' => ['id' => $machine->id, 'name' => $machine->name, 'code' => $machine->code],
            'business' => ['id' => $machine->business->id, 'name' => $machine->business->name, 'slug' => $machine->business->slug],
            'location' => $this->locationPayload($this->machineLocation($machine)),
            'assigned_at' => $machine->device_assigned_at?->toIso8601String(),
        ]);
    }

    public function health(Request $request): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');

        return response()->json([
            'status' => 'ok',
            'pos_machine' => ['id' => $machine->id, 'name' => $machine->name, 'code' => $machine->code],
            'business' => ['id' => $machine->business->id, 'name' => $machine->business->name, 'slug' => $machine->business->slug],
            'location' => $this->locationPayload($this->machineLocation($machine)),
            'assigned_at' => $machine->device_assigned_at?->toIso8601String(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    public function bootstrap(Request $request, PaymentMethodService $paymentMethods, SubscriptionService $subscriptions, ReceiptTemplateService $receiptTemplates): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $methods = $paymentMethods->forCheckout();
        $location = $this->machineLocation($machine);

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'business' => ['id' => $machine->business->id, 'name' => $machine->business->name, 'slug' => $machine->business->slug],
            'location' => $this->locationPayload($location),
            'receipt' => $receiptTemplates->resolve($location),
            'pos_machine' => [
                'id' => $machine->id,
                'name' => $machine->name,
                'code' => $machine->code,
                'assigned_at' => $machine->device_assigned_at?->toIso8601String(),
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
        $etag = '"'.$version.'"';

        if (in_array($etag, $request->getETags(), true)) {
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
            $request->user(),
        );

        return response()->json(['message' => 'Sesi kasir ditutup.']);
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
            ->where('location_id', $machine->location_id)
            ->where('role', User::ROLE_CASHIER)
            ->where('is_active', true)
            ->first();

        if (! $user || ! Hash::check((string) $request->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['username' => 'Username atau kata sandi tidak sesuai.']);
        }
        if (! $machine->allowsUser($user)) {
            throw ValidationException::withMessages(['username' => 'Akun ini tidak memiliki akses ke '.$machine->name.'. Hubungi admin toko.']);
        }

        $cashierSessions->assertCanLogin($user, $machine);
        $issued = $apiSessions->issue($user, $machine);
        $openShift = CashierShift::query()
            ->where('user_id', $user->id)
            ->where('pos_machine_id', $machine->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();
        $storeCode = $this->machineLocation($machine)->code;

        return response()->json([
            'token' => $issued['token'],
            'expires_at' => $issued['session']->expires_at->toIso8601String(),
            'user' => ['id' => $user->id, 'name' => $user->name, 'username' => $user->username],
            'store_code' => $storeCode,
            'shift' => $openShift ? $this->shiftPayload($openShift) : null,
        ]);
    }

    public function invoiceSequence(CashierInvoiceSequenceRequest $request): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $validated = $request->validated();
        $date = isset($validated['date'])
            ? (string) $validated['date']
            : Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d');

        $storeCode = $this->machineLocation($machine)->code;

        $prefix = $this->localInvoicePrefix($storeCode, $machine->code, $date);
        $invoices = Sale::query()
            ->whereHas('shift', fn ($query) => $query->where('pos_machine_id', $machine->id))
            ->where('invoice_number', 'like', $prefix.'%')
            ->pluck('invoice_number');

        $lastSequence = 0;
        foreach ($invoices as $invoiceNumber) {
            $suffix = substr((string) $invoiceNumber, strlen($prefix));
            if ($suffix === '' || ! ctype_digit($suffix)) {
                continue;
            }
            $sequence = (int) $suffix;
            if ($sequence > $lastSequence) {
                $lastSequence = $sequence;
            }
        }

        return response()->json([
            'date' => $date,
            'last_sequence' => $lastSequence,
            'prefix' => $prefix,
        ]);
    }

    public function exportProducts(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            echo json_encode(['type' => 'metadata', 'generated_at' => now()->toIso8601String()], JSON_THROW_ON_ERROR)."\n";
            ProductUnit::query()
                ->with(['product.inventoryBalances' => fn ($query) => $query->where('inventory_location_id', $this->inventoryLocationId()), 'barcodes', 'prices'])
                ->where('is_active', true)
                ->whereHas('product', fn ($query) => $query->where('is_active', true))
                ->whereHas('prices', fn ($query) => $query->where('price_type', 'retail')->where('is_active', true))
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
            ->with(['product.inventoryBalances' => fn ($builder) => $builder->where('inventory_location_id', $this->inventoryLocationId()), 'barcodes', 'prices'])
            ->where('is_active', true)
            ->whereHas('product', fn ($builder) => $builder->where('is_active', true))
            ->whereHas('prices', fn ($builder) => $builder->where('price_type', 'retail')->where('is_active', true));
        $unit = (clone $base)
            ->where(function ($builder) use ($query): void {
                $builder->whereHas('barcodes', fn ($barcode) => $barcode->where('barcode', $query)->where('is_active', true))
                    ->orWhereHas('product', fn ($product) => $product->where('sku', $query));
            })
            ->first();

        if (! $unit) {
            $unit = (clone $base)
                ->where(fn (Builder $builder) => $this->matchPartially($builder, $query))
                ->first();
        }

        if (! $unit) {
            return response()->json(['message' => 'Produk tidak ditemukan.'], 404);
        }

        return response()->json(['product' => $this->productPayload($unit, $this->matchingBarcode($unit, $query))]);
    }

    public function searchProducts(Request $request): JsonResponse
    {
        $query = trim((string) $request->query('query'));
        if ($query === '') {
            throw ValidationException::withMessages(['query' => 'Barcode, SKU, atau nama produk wajib diisi.']);
        }

        $base = ProductUnit::query()
            ->with(['product.inventoryBalances' => fn ($builder) => $builder->where('inventory_location_id', $this->inventoryLocationId()), 'barcodes', 'prices'])
            ->where('is_active', true)
            ->whereHas('product', fn ($builder) => $builder->where('is_active', true))
            ->whereHas('prices', fn ($builder) => $builder->where('price_type', 'retail')->where('is_active', true));
        $exact = (clone $base)
            ->where(function ($builder) use ($query): void {
                $builder->whereHas('barcodes', fn ($barcode) => $barcode->where('barcode', $query)->where('is_active', true))
                    ->orWhereHas('product', fn ($product) => $product->where('sku', $query));
            })
            ->limit(8)
            ->get();
        $units = $exact;
        $remaining = 8 - $exact->count();

        if ($remaining > 0) {
            $partial = (clone $base)
                ->whereNotIn('id', $exact->pluck('id'))
                ->where(fn (Builder $builder) => $this->matchPartially($builder, $query))
                ->limit($remaining)
                ->get();
            $units = $units->concat($partial);
        }

        return response()->json([
            'products' => $units
                ->map(fn (ProductUnit $unit) => $this->productPayload($unit, $this->matchingBarcode($unit, $query)))
                ->values(),
        ]);
    }

    public function syncSale(SyncCashierSaleRequest $request, SaleCheckoutService $checkout, OfflineSaleSyncService $offlineSync): JsonResponse
    {
        $data = $request->saleData();
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $originShift = CashierShift::query()
            ->whereKey($data['shift_id'])
            ->where('user_id', $data['cashier_id'])
            ->where('pos_machine_id', $machine->id)
            ->first();
        $originCashier = User::withoutGlobalScopes()->withTrashed()->find($data['cashier_id']);
        if (! $originShift || ! $originCashier) {
            throw ValidationException::withMessages([
                'shift_id' => 'Asal Shift transaksi tidak sesuai dengan perangkat ini.',
            ]);
        }

        $items = collect($data['items'])->map(function (array $item): array {
            $isPercent = $item['discount_mode'] === 'percent';

            return [
                'product_id' => $item['product_id'],
                'product_unit_id' => $item['product_unit_id'],
                'barcode' => $item['barcode'],
                'quantity' => $item['quantity'],
                'discount' => $isPercent ? 0 : $item['discount_value'],
                'discount_percentage' => $isPercent ? $item['discount_value'] : null,
                'discount_reason' => $item['discount_reason'],
            ];
        })->all();
        $receiptDiscount = $data['discount'];
        $receiptPercent = $receiptDiscount['mode'] === 'percent';
        $idempotencyKey = Uuid::uuid5(Uuid::NAMESPACE_URL, 'prima-pos:'.$data['client_receipt_id'])->toString();

        if ($data['snapshot'] !== null) {
            $sale = $offlineSync->sync($originCashier, $originShift, $idempotencyKey, $data);
        } else {
            // Compatibility for receipts queued by app versions predating the
            // immutable offline snapshot contract.
            $sale = $checkout->checkout(
                $originCashier,
                $originShift,
                $idempotencyKey,
                $items,
                $receiptPercent ? 0 : $receiptDiscount['value'],
                $receiptPercent ? $receiptDiscount['value'] : null,
                $receiptDiscount['reason'],
                $data['payments'],
                Carbon::parse($data['occurred_at'])->utc(),
                $data['invoice_number'],
                $data['local_date'] ?? null,
                $data['local_time'] ?? null,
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
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $filters = $request->validated();
        $query = Sale::query()
            ->with(['cashier', 'payments', 'items.returnItems'])
            ->whereHas('shift', fn ($query) => $query->where('pos_machine_id', $machine->id));
        if (isset($filters['invoice_number']) && trim((string) $filters['invoice_number']) !== '') {
            $invoiceNumber = trim((string) $filters['invoice_number']);
            $query->where('invoice_number', 'like', '%'.$invoiceNumber.'%');
        }
        if (isset($filters['date_from'])) {
            [$start] = Timezone::localDayToUtcRange((string) $filters['date_from']);
            $query->where('completed_at', '>=', $start);
        }
        if (isset($filters['date_to'])) {
            [, $end] = Timezone::localDayToUtcRange((string) $filters['date_to']);
            $query->where('completed_at', '<=', $end);
        }
        $sales = $query
            ->latest('completed_at')
            ->limit(100)
            ->get()
            ->map(fn (Sale $sale): array => $this->salePayload($sale))
            ->values();

        return response()->json(['sales' => $sales]);
    }

    public function refundSale(
        RefundCashierSaleRequest $request,
        Sale $sale,
        SaleReturnService $returns,
    ): JsonResponse {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $belongsToMachine = $sale->shift()->where('pos_machine_id', $machine->id)->exists();
        if (! $belongsToMachine) {
            abort(404);
        }
        $processingShift = CashierShift::query()
            ->where('user_id', $request->user()->id)
            ->where('pos_machine_id', $machine->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();
        if (! $processingShift) {
            throw ValidationException::withMessages([
                'shift' => 'Buka Shift dulu untuk memproses pengembalian.',
            ]);
        }

        $manager = User::query()
            ->whereRaw('LOWER(username) = ?', [Str::lower((string) $request->validated('manager_username'))])
            ->where(function ($query) use ($machine): void {
                $query->where('role', User::ROLE_ADMIN)->orWhere('location_id', $machine->location_id);
            })
            ->where('is_active', true)
            ->first();
        if (! $manager
            || ! Access::allows($manager, Access::MANAGE_RETURNS)
            || ! Hash::check((string) $request->validated('manager_password'), $manager->password)) {
            throw ValidationException::withMessages([
                'manager_username' => 'Persetujuan manager tidak berhasil. Periksa username dan kata sandi.',
            ]);
        }

        /** @var array<int, array{sale_item_id: int, quantity: int|float|string, disposition: string}> $items */
        $items = $request->validated('items');
        $saleReturn = $returns->refund(
            $manager,
            $sale,
            $items,
            (string) $request->validated('reason'),
            $processingShift->id,
        );
        $sale->refresh();
        $sale->load(['cashier', 'items.returnItems']);

        return response()->json([
            'message' => 'Pengembalian berhasil diproses.',
            'refund' => [
                'id' => $saleReturn->id,
                'receipt_number' => $saleReturn->receipt_number,
                'amount' => (float) $saleReturn->total_amount,
                'method' => $saleReturn->refund_method,
            ],
            'sale' => $this->salePayload($sale),
        ]);
    }

    public function openShift(OpenCashierShiftRequest $request, StoreOperationService $service): JsonResponse
    {
        $shift = $service->openShift($request->user(), (float) $request->validated('opening_balance'));

        return response()->json(['message' => 'Shift berhasil dibuka.', 'shift' => $this->shiftPayload($shift)]);
    }

    public function shiftOverview(Request $request): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $relations = [
            'cashier',
            'posMachine',
            'movements' => fn ($query) => $query
                ->with('user')
                ->latest('occurred_at')
                ->limit(5),
            'sales' => fn ($query) => $query
                ->where('status', '!=', Sale::STATUS_VOIDED)
                ->with(['items', 'payments'])
                ->latest('completed_at')
                ->limit(5),
        ];
        $base = CashierShift::query()
            ->where('pos_machine_id', $machine->id)
            ->with($relations)
            ->withCashTotals();
        $current = (clone $base)
            ->where('user_id', $request->user()->id)
            ->where('status', CashierShift::STATUS_OPEN)
            ->first();
        $previous = (clone $base)
            ->where('status', CashierShift::STATUS_CLOSED)
            ->latest('closed_at')
            ->first();

        return response()->json([
            'current_shift' => $current ? $this->shiftOverviewPayload($current) : null,
            'previous_shift' => $previous ? $this->shiftOverviewPayload($previous) : null,
        ]);
    }

    public function storeShiftMovement(
        SyncCashMovementRequest $request,
        CashierShift $shift,
        StoreOperationService $service,
    ): JsonResponse {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        if ((int) $shift->user_id !== (int) $request->user()->id
            || (int) $shift->pos_machine_id !== (int) $machine->id
            || $shift->status !== CashierShift::STATUS_OPEN) {
            abort(404);
        }
        $movement = $service->addMovement($request->user(), [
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
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');

        return response()->json([
            'data' => $holds->available($request->user(), $machine)
                ->map(fn (HeldTransaction $held): array => $holds->summary($held))
                ->values(),
        ]);
    }

    public function storeHeldTransaction(HoldCashierTransactionRequest $request, CashierHeldTransactionService $holds): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $held = $holds->hold($request->user(), $machine, $request->validated());

        return response()->json([
            'held_transaction' => $holds->summary($held),
        ], $held->wasRecentlyCreated ? 201 : 200);
    }

    public function recallHeldTransaction(Request $request, HeldTransaction $heldTransaction, CashierHeldTransactionService $holds): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        $held = $holds->recall($request->user(), $machine, $heldTransaction);

        return response()->json([
            'held_transaction' => [
                ...$holds->summary($held),
                'cart_state' => $held->cart_state,
            ],
        ]);
    }

    public function zReports(Request $request): JsonResponse
    {
        abort_unless($request->user()?->role === User::ROLE_ADMIN, 403);
        $machine = $request->attributes->get('pos_machine');
        $reports = CashierShift::query()->where('pos_machine_id', $machine->id)
            ->whereNotNull('z_report')->latest('closed_at')->paginate(20);

        return response()->json(['reports' => $reports->map(fn ($shift) => $shift->z_report)->values(), 'next_page' => $reports->hasMorePages() ? $reports->currentPage() + 1 : null]);
    }

    public function zReportPreview(CloseCashierApiShiftRequest $request, CashierShift $shift): JsonResponse
    {
        $machine = $request->attributes->get('pos_machine');
        abort_unless((int) $shift->user_id === (int) $request->user()->id && (int) $shift->pos_machine_id === (int) $machine->id && $shift->status === CashierShift::STATUS_OPEN, 404);
        $reports = app(ZReportService::class);
        $width = $request->integer('characters_per_line', 32);

        return response()->json(['report' => $reports->render($reports->snapshot($shift), (float) $request->validated('counted_cash'), $request->validated('closing_notes'), null, $width)]);
    }

    public function closeShift(CloseCashierApiShiftRequest $request, CashierShift $shift, StoreOperationService $service): JsonResponse
    {
        /** @var PosMachine $machine */
        $machine = $request->attributes->get('pos_machine');
        if ((int) $shift->user_id !== (int) $request->user()->id
            || (int) $shift->pos_machine_id !== (int) $machine->id) {
            abort(404);
        }
        if ($shift->status === CashierShift::STATUS_CLOSED) {
            abort_unless($shift->z_report !== null, 409);

            return response()->json(['message' => 'Shift sudah ditutup.', 'shift' => $this->shiftPayload($shift), 'report' => $shift->z_report]);
        }
        $closed = $service->closeShift(
            $request->user(),
            (float) $request->validated('counted_cash'),
            $request->validated('closing_notes'),
            $request->validated('report_revision'),
            $request->integer('characters_per_line', 32),
        );

        return response()->json(['message' => 'Shift berhasil ditutup.', 'shift' => $this->shiftPayload($closed), 'report' => $closed->z_report]);
    }

    private function machineLocation(PosMachine $machine): Location
    {
        $location = $machine->location;
        if (! $location instanceof Location) {
            throw ValidationException::withMessages([
                'pos_machine' => 'Mesin POS belum terikat ke lokasi.',
            ]);
        }

        return $location;
    }

    private function deviceForCredential(
        string $tokenHash,
        string $installationHash,
        bool $lockForUpdate = false,
    ): PosMachine {
        $query = PosMachine::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('device_token_hash', $tokenHash)
            ->where('is_active', true)
            ->with(['business', 'location']);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }
        $machine = $query->first();

        if (! $machine) {
            throw new HttpResponseException(response()->json([
                'code' => 'device_assignment_invalid',
                'message' => 'Kode perangkat tidak valid atau sudah dicabut.',
            ], 401));
        }
        if (! $machine->business || ! app(SubscriptionService::class)->permitsPosOperations($machine->business)) {
            throw new HttpResponseException(response()->json([
                'code' => 'subscription_required',
                'message' => 'Masa trial atau langganan bisnis sudah berakhir. Hubungi admin bisnis.',
            ], 402));
        }
        if ($machine->device_installation_hash !== null
            && ! hash_equals($machine->device_installation_hash, $installationHash)) {
            throw new HttpResponseException(response()->json([
                'code' => 'device_already_assigned',
                'message' => 'Kode perangkat sudah digunakan pada perangkat lain.',
            ], 409));
        }

        return $machine;
    }

    /** @return array<string, mixed> */
    private function locationPayload(Location $location): array
    {
        return [
            'id' => $location->id,
            'name' => $location->name,
            'code' => $location->code,
            'address' => $location->formattedAddress(),
            'phone' => $location->phone,
            'email' => $location->email,
            'receipt_footer' => $this->receiptFooterText($location),
            'timezone' => $location->timezone,
            'timezone_offset' => $location->timezone_offset,
        ];
    }

    private function receiptFooterText(Location $location): ?string
    {
        $footer = collect(app(ReceiptTemplateService::class)->resolve($location)['footer'])
            ->pluck('text')
            ->implode("\n");

        return trim($footer) === '' ? null : $footer;
    }

    private function inventoryLocationId(): ?int
    {
        $locationId = app(TenantContext::class)->locationId();
        if ($locationId === null) {
            return null;
        }

        return InventoryLocation::query()
            ->where('location_id', $locationId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->value('id');
    }

    /** @return array<string, mixed> */
    private function productPayload(ProductUnit $unit, ?string $matchedBarcode = null): array
    {
        $product = $unit->product;
        $activePrice = $unit->activeRetailPrice();
        if ($activePrice === null) {
            throw ValidationException::withMessages([
                'product' => 'Harga jual satuan tidak tersedia.',
            ]);
        }
        $price = (float) $activePrice->amount;
        $balance = $product->inventoryBalances->first();
        $baseStock = $balance === null ? 0.0 : (float) $balance->quantity;
        $barcode = $matchedBarcode;
        if ($barcode === null) {
            $activeBarcode = $unit->activeBarcode();
            $barcode = $activeBarcode ? $activeBarcode->barcode : null;
        }

        return [
            'product_id' => $product->id,
            'product_unit_id' => $unit->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit_name' => $unit->name,
            'unit_abbreviation' => $unit->abbreviation,
            'unit_conversion' => (float) $unit->conversion_quantity,
            'barcode' => $barcode,
            'price' => $price,
            'stock' => floor($baseStock / (float) $unit->conversion_quantity),
            'updated_at' => ($product->updated_at->greaterThan($unit->updated_at) ? $product->updated_at : $unit->updated_at)->toIso8601String(),
        ];
    }

    /**
     * Barcode and SKU match the whole query; the name must contain every word
     * in any order, so "beras premium" finds "Beras Ramos Premium".
     */
    private function matchPartially(Builder $builder, string $query): void
    {
        $words = preg_split('/\s+/', $query, -1, PREG_SPLIT_NO_EMPTY);

        $builder->whereHas('barcodes', fn ($barcode) => $barcode->where('barcode', 'like', '%'.$query.'%')->where('is_active', true))
            ->orWhereHas('product', fn ($product) => $product
                ->where('sku', 'like', '%'.$query.'%')
                ->orWhere(function ($name) use ($words): void {
                    foreach ($words as $word) {
                        $name->where('name', 'like', '%'.$word.'%');
                    }
                }));
    }

    private function matchingBarcode(ProductUnit $unit, string $query): ?string
    {
        foreach ($unit->barcodes as $barcode) {
            if ($barcode->is_active && str_contains($barcode->barcode, $query)) {
                return $barcode->barcode;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function salePayload(Sale $sale): array
    {
        $hasReturnableItems = $sale->items->contains(
            fn (SaleItem $item): bool => (float) $item->returnItems->sum('quantity') < (float) $item->quantity,
        );

        return [
            'id' => $sale->id,
            'invoice_number' => $sale->invoice_number,
            'completed_at' => $sale->completed_at->toIso8601String(),
            'local_date' => $sale->local_date?->format('Y-m-d'),
            'local_time' => $sale->local_time,
            'cashier' => $sale->cashier->name,
            'items_count' => $sale->items->count(),
            'payment_method' => $sale->paymentMethodCode(),
            'payment_label' => $sale->payment_label,
            'payment_reference' => $sale->paymentReference(),
            'payment_fields' => $sale->paymentFieldEntries(),
            'subtotal' => (float) $sale->subtotal,
            'item_discount' => (float) $sale->item_discount_amount,
            'receipt_discount' => (float) $sale->receipt_discount_amount,
            'receipt_discount_percentage' => $sale->receipt_discount_percentage === null ? null : (float) $sale->receipt_discount_percentage,
            'total' => (float) $sale->total,
            'amount_paid' => $sale->amountPaid(),
            'change' => $sale->changeAmount(),
            'refunded_amount' => (float) $sale->refunded_amount,
            'status' => $sale->status,
            'status_label' => $sale->status_label,
            'can_refund' => $hasReturnableItems && $sale->status !== Sale::STATUS_VOIDED,
            'items' => $sale->items->map(function (SaleItem $item): array {
                $returnedQuantity = (float) $item->returnItems->sum('quantity');

                return [
                    'id' => $item->id,
                    'name' => $item->product_name,
                    'unit' => $item->unit_name,
                    'quantity' => (float) $item->quantity,
                    'returned_quantity' => $returnedQuantity,
                    'returnable_quantity' => round((float) $item->quantity - $returnedQuantity, 4),
                    'subtotal' => (float) $item->subtotal,
                    'discount' => (float) $item->discount_amount,
                    'discount_percentage' => $item->discount_percentage === null ? null : (float) $item->discount_percentage,
                    'unit_price' => (float) $item->unit_price,
                    'net_subtotal' => (float) $item->net_subtotal,
                ];
            })->values(),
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

    /** @return array<string, mixed> */
    private function shiftOverviewPayload(CashierShift $shift): array
    {
        $cashSales = (float) ($shift->cash_sales_total ?? 0);
        $totalSales = max(0, (float) ($shift->sales_total ?? 0) - (float) ($shift->refunded_total ?? 0));

        return [
            'id' => $shift->id,
            'status' => $shift->status,
            'cashier_name' => $shift->cashier?->name ?? '',
            'pos_machine_name' => $shift->posMachine?->name ?? '',
            'opened_at' => $shift->opened_at->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'opening_cash' => (float) $shift->opening_balance,
            'transaction_count' => (int) ($shift->sale_count ?? 0),
            'total_sales' => $totalSales,
            'cash_sales' => $cashSales,
            'non_cash_sales' => max(0, $totalSales - $cashSales),
            'cash_in' => (float) ($shift->cash_in_total ?? 0),
            'cash_out' => (float) ($shift->cash_out_total ?? 0),
            'cash_refunds' => (float) ($shift->cash_returns_total ?? 0),
            'expected_cash' => $shift->expected_balance,
            'actual_closing_cash' => $shift->closing_counted_balance === null ? null : (float) $shift->closing_counted_balance,
            'closing_difference' => $shift->difference === null ? null : (float) $shift->difference,
            'closing_note' => $shift->closing_notes,
            'recent_transactions' => $shift->sales->map(fn (Sale $sale): array => [
                'receipt_number' => $sale->invoice_number,
                'occurred_at' => $sale->completed_at->toIso8601String(),
                'item_count' => $sale->items->count(),
                'total' => (float) $sale->total,
                'payment_method' => $sale->payment_label,
            ])->values(),
            'movements' => $shift->movements->map(fn (CashMovement $movement): array => [
                'id' => $movement->id,
                'type' => $movement->type,
                'amount' => (float) $movement->amount,
                'reason' => $movement->reason,
                'occurred_at' => $movement->occurred_at->toIso8601String(),
                'user_name' => $movement->user?->name ?? '',
            ])->values(),
        ];
    }

    private function localInvoicePrefix(string $storeCode, string $machineCode, string $localDate): string
    {
        $store = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($storeCode))) ?? '';
        $machine = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($machineCode))) ?? '';
        if ($store === '' || $machine === '') {
            throw ValidationException::withMessages([
                'invoice_number' => 'Kode lokasi atau mesin POS tidak dapat dipakai untuk nomor struk.',
            ]);
        }
        $day = Carbon::createFromFormat('Y-m-d', $localDate)->startOfDay();

        return $store.$machine.$day->format('ymd');
    }
}
