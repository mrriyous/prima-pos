<?php

namespace App\Http\Controllers;

use App\Facades\Timezone;
use App\Models\CashierShift;
use App\Models\Location;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Services\Business\PaymentMethodService;
use App\Services\Business\ReceiptTemplateService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function __construct(
        private readonly PaymentMethodService $paymentMethods,
        private readonly ReceiptTemplateService $receiptTemplates,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'payment_method' => ['nullable', 'string', 'max:40'],
            'location_id' => ['nullable', 'integer'],
        ]);
        $locations = $request->user()->accessibleLocations();
        $locationId = isset($filters['location_id']) ? (int) $filters['location_id'] : null;
        if ($locationId !== null && ! $locations->contains('id', $locationId)) {
            $locationId = null;
        }
        $filters['location_id'] = $locationId;

        $query = Sale::query()->with(['cashier', 'location:id,name', 'payments'])->withCount('items')->latest('completed_at');
        $query->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($inner) => $inner->where('invoice_number', 'like', "%{$search}%")->orWhereHas('items', fn ($items) => $items->where('product_name', 'like', "%{$search}%")->orWhere('barcode', 'like', "%{$search}%"))));
        $query->when($filters['from'] ?? null, function ($q, string $from): void {
            [$start] = Timezone::localDayToUtcRange($from);
            $q->where('completed_at', '>=', $start);
        });
        $query->when($filters['to'] ?? null, function ($q, string $to): void {
            [, $end] = Timezone::localDayToUtcRange($to);
            $q->where('completed_at', '<=', $end);
        });
        $query->when($filters['payment_method'] ?? null, fn ($q, $method) => $q->whereHas('payments', fn ($payments) => $payments->where('method_code', $method)));
        $query->when($locationId, fn ($q) => $q->where('location_id', $locationId));

        $paginator = $query->paginate(20)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (Sale $sale) => [
            'id' => $sale->id, 'invoice_number' => $sale->invoice_number,
            'completed_at' => $sale->presentedLocalTime(),
            'cashier' => $sale->cashier->name, 'location' => $sale->location?->name,
            'items_count' => $sale->items_count,
            'payment_method' => $sale->paymentMethodCode(), 'payment_label' => $sale->payment_label,
            'total' => (float) $sale->total, 'total_formatted' => CashierShift::formatRupiah($sale->total),
            'status' => $sale->status, 'status_label' => $sale->status_label,
            'refunded_amount_formatted' => CashierShift::formatRupiah($sale->refunded_amount),
        ]);

        $sales = [
            'data' => $rows, 'links' => $paginator->linkCollection(),
            'from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total(),
        ];

        $paymentMethodOptions = collect($this->paymentMethods->forSettings())
            ->map(fn (array $method): array => [
                'value' => $method['code'],
                'label' => $method['name'],
            ])
            ->prepend(['value' => 'all', 'label' => 'Semua metode'])
            ->values()
            ->all();

        return Inertia::render('sales/Index', [
            'sales' => $sales,
            'filters' => $filters,
            'locations' => $locations->map(fn (Location $location): array => [
                'id' => $location->id,
                'name' => $location->name,
                'code' => $location->code,
            ])->values(),
            'payment_method_options' => $paymentMethodOptions,
        ]);
    }

    public function show(Sale $sale): Response
    {
        $sale->load(['items.returnItems', 'cashier', 'location', 'payments', 'returns.processor', 'returns.items.saleItem']);
        $canManageReturns = request()->user()?->canManageSaleReturns() ?? false;
        $openShiftId = CashierShift::query()->where('status', CashierShift::STATUS_OPEN)->value('id');
        $hasReturnableItems = $sale->items->contains(fn (SaleItem $item): bool => (float) $item->returnItems->sum('quantity') < (float) $item->quantity
        );

        return Inertia::render('sales/Show', [
            'dispositionOptions' => SaleReturnItem::dispositionOptions(),
            'receipt' => $this->receiptTemplates->resolve($sale->location),
            'sale' => [
                'id' => $sale->id, 'invoice_number' => $sale->invoice_number,
                'completed_at' => $sale->presentedLocalTime('d F Y, H:i'),
                'stored_receipt' => $sale->receipts()->oldest('id')->value('receipt_text'),
                'receipt_date' => $sale->presentedLocalTime('d/m/y'),
                'receipt_time' => $sale->presentedLocalTime('H:i'),
                'cashier' => $sale->cashier->name,
                'location' => $sale->location?->name,
                'payment_method' => $sale->payment_label,
                'payment_method_value' => $sale->paymentMethodCode(),
                'payment_reference' => $sale->paymentReference(),
                'payment_fields' => $sale->paymentFieldEntries(),
                'status' => $sale->status, 'status_label' => $sale->status_label,
                'subtotal' => (float) $sale->subtotal, 'subtotal_formatted' => CashierShift::formatRupiah($sale->subtotal),
                'discount' => (float) $sale->discount, 'discount_formatted' => CashierShift::formatRupiah($sale->discount),
                'item_discount' => (float) $sale->item_discount_amount, 'item_discount_formatted' => CashierShift::formatRupiah($sale->item_discount_amount),                'receipt_discount' => (float) $sale->receipt_discount_amount, 'receipt_discount_formatted' => CashierShift::formatRupiah($sale->receipt_discount_amount),
                'receipt_discount_percentage' => $sale->receipt_discount_percentage === null ? null : (float) $sale->receipt_discount_percentage,
                'discount_reason' => $sale->discount_reason,
                'total' => (float) $sale->total, 'total_formatted' => CashierShift::formatRupiah($sale->total),
                'amount_paid_formatted' => CashierShift::formatRupiah($sale->amountPaid()),
                'change_amount_formatted' => CashierShift::formatRupiah($sale->changeAmount()),
                'refunded_amount' => (float) $sale->refunded_amount,
                'refunded_amount_formatted' => CashierShift::formatRupiah($sale->refunded_amount),
                'refundable_amount_formatted' => CashierShift::formatRupiah((float) $sale->total - (float) $sale->refunded_amount),
                'can_return' => $canManageReturns && $hasReturnableItems && $sale->status !== Sale::STATUS_VOIDED,
                'can_void' => $canManageReturns && $sale->status === Sale::STATUS_COMPLETED && $openShiftId !== null && (int) $openShiftId === $sale->cashier_shift_id,
                'items' => $sale->items->map(fn (SaleItem $item) => [
                    'id' => $item->id,
                    'name' => $item->product_name,
                    'sku' => $item->product_sku,
                    'barcode' => $item->barcode,
                    'unit' => $item->unit_name,
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'unit_price_formatted' => CashierShift::formatRupiah($item->unit_price),
                    'subtotal' => (float) $item->subtotal,
                    'subtotal_formatted' => CashierShift::formatRupiah($item->subtotal),
                    'discount' => (float) $item->discount_amount,
                    'discount_formatted' => CashierShift::formatRupiah($item->discount_amount),
                    'discount_percentage' => $item->discount_percentage === null ? null : (float) $item->discount_percentage,
                    'discount_reason' => $item->discount_reason,
                    'total' => (float) $item->subtotal - (float) $item->discount_amount,
                    'total_formatted' => CashierShift::formatRupiah((float) $item->subtotal - (float) $item->discount_amount),
                    'receipt_discount' => (float) $item->receipt_discount_amount,
                    'receipt_discount_formatted' => CashierShift::formatRupiah($item->receipt_discount_amount),
                    'net_total' => (float) $item->net_subtotal,
                    'net_total_formatted' => CashierShift::formatRupiah($item->net_subtotal),
                    'returned_quantity' => (float) $item->returnItems->sum('quantity'),
                    'returnable_quantity' => round((float) $item->quantity - (float) $item->returnItems->sum('quantity'), 4),
                ]),
                'returns' => $sale->returns->sortByDesc('processed_at')->values()->map(fn (SaleReturn $saleReturn): array => [
                    'id' => $saleReturn->id,
                    'type' => $saleReturn->type,
                    'type_label' => $saleReturn->type_label,
                    'amount_formatted' => CashierShift::formatRupiah($saleReturn->total_amount),
                    'reason' => $saleReturn->reason,
                    'processed_at' => $saleReturn->formatLocalTime('processed_at'),
                    'processor' => $saleReturn->processor->name,
                    'items_summary' => $saleReturn->items_summary,
                ]),
            ]]);
    }
}
