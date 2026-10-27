<?php

namespace App\Http\Controllers\Api;

use App\Facades\Timezone;
use App\Http\Controllers\Controller;
use App\Http\Resources\InventoryProductResource;
use App\Http\Resources\ProductUnitOptionResource;
use App\Http\Resources\StockAdjustmentItemResource;
use App\Http\Resources\StockReceivingItemResource;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockAdjustment;
use App\Models\StockReceiving;
use App\Services\Inventory\StockAdjustmentService;
use App\Services\Inventory\StockReceivingService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CashierInventoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['receiving', 'adjustment'])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $type = $data['type'];
        $search = trim((string) ($data['search'] ?? ''));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $userId = $request->user()->id;

        $rows = match ($type) {
            'receiving' => StockReceiving::query()
                ->where('created_by', $userId)
                ->when($search !== '', fn ($query) => $query->search($search))
                ->with(['items:id,stock_receiving_id,quantity,unit_cost', 'location', 'creator'])
                ->withCount('items')->latest('received_at')->latest('id')->paginate(20),
            'adjustment' => StockAdjustment::query()
                ->where('created_by', $userId)
                ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                    ->where('number', 'like', $like)
                    ->orWhere('reason', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereHas('items.product', fn ($product) => $product->where('name', 'like', $like)->orWhere('sku', 'like', $like))))
                ->with(['location', 'creator'])
                ->withCount('items')->latest('adjusted_at')->latest('id')->paginate(20),
        };

        $operations = $rows->getCollection()->map(fn ($row): array => match ($type) {
            'receiving' => $this->receiving($row),
            'adjustment' => $this->adjustment($row),
        })->values();

        return response()->json([
            'operations' => $operations,
            'pagination' => [
                'page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    /**
     * Picker for inventory work: stock and cost are in the base unit, and each
     * unit lists its active barcodes so a scan picks that exact unit.
     */
    public function products(Request $request): JsonResponse
    {
        $data = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $term = trim((string) ($data['q'] ?? ''));
        $products = $term === ''
            ? new EloquentCollection
            : Product::query()->stockPicker()->search($term)->limit(20)->get();
        $products->loadMissing(['units.barcodes' => fn ($barcodes) => $barcodes->where('is_active', true)->ordered()]);

        return response()->json([
            'products' => $products
                ->filter(fn (Product $product): bool => $product->units->isNotEmpty())
                ->map(fn (Product $product): array => $this->pickerProduct($request, $product))
                ->values(),
        ]);
    }

    /** Saves a receiving; `complete: false` keeps it as a draft without moving stock. */
    public function receive(Request $request, StockReceivingService $receivings): JsonResponse
    {
        $data = $this->receivingInput($request);
        $receiving = DB::transaction(fn (): StockReceiving => $this->finishReceiving(
            $request,
            $receivings,
            $receivings->createDraft($request->user(), $data),
        ));

        return $this->receivingResponse($receiving, 201);
    }

    public function showReceiving(Request $request, StockReceiving $stockReceiving): JsonResponse
    {
        $this->assertCreator($request, $stockReceiving->created_by);
        $lines = $stockReceiving->items()->with(['product', 'unit'])->orderBy('id')->get();
        $stockReceiving->setRelation('items', $lines);
        $stockReceiving->load(['location', 'creator', 'completedBy']);
        $displayLines = StockReceivingItemResource::collection($lines)->resolve($request);
        $totalCostLabel = $stockReceiving->total_cost_label;
        $stockReceiving->load([
            'items' => fn ($items) => $items->orderBy('id'),
            'items.product' => fn ($product) => $product->stockPicker(),
        ]);

        return response()->json(['draft' => [
            'id' => $stockReceiving->id, 'type' => 'receiving', 'number' => $stockReceiving->number,
            'status' => $stockReceiving->status, 'supplier_name' => $stockReceiving->supplier_name,
            'status_label' => $stockReceiving->status_label, 'notes' => $stockReceiving->notes,
            'reason' => $stockReceiving->reason, 'reason_label' => $stockReceiving->reason_label,
            'received_at' => $stockReceiving->received_at->toIso8601String(),
            'received_at_display' => $stockReceiving->getLocalTime('received_at', format: 'd/m/Y H:i'),
            'received_date_formatted' => $stockReceiving->received_date_formatted,
            'location_name' => $stockReceiving->location?->name,
            'created_by' => $stockReceiving->creator?->name,
            'completed_by' => $stockReceiving->completedBy?->name,
            'completed_at_label' => $stockReceiving->completed_at_label,
            'total_cost_label' => $totalCostLabel,
            'delivery_cost' => (float) $stockReceiving->delivery_cost,
            'delivery_cost_label' => $stockReceiving->delivery_cost_label,
            'landed_total_label' => $stockReceiving->landed_total_label,
            'lines' => $displayLines,
            'items' => $this->draftItems($request, $stockReceiving->items->map(fn ($item): array => [
                'product' => $item->product, 'product_unit_id' => $item->unit_id, 'quantity' => (float) $item->quantity,
                'unit_cost' => $item->unit_cost === null ? null : (float) $item->unit_cost,
            ])->all()),
        ]]);
    }

    public function updateReceiving(Request $request, StockReceiving $stockReceiving, StockReceivingService $receivings): JsonResponse
    {
        $this->assertCreator($request, $stockReceiving->created_by);
        $data = $this->receivingInput($request);
        $receiving = DB::transaction(fn (): StockReceiving => $this->finishReceiving(
            $request,
            $receivings,
            $receivings->updateDraft($stockReceiving, $data),
        ));

        return $this->receivingResponse($receiving, 200);
    }

    public function deleteReceiving(Request $request, StockReceiving $stockReceiving, StockReceivingService $receivings): JsonResponse
    {
        $this->assertCreator($request, $stockReceiving->created_by);
        $receivings->deleteDraft($stockReceiving);

        return response()->json(['message' => 'Draft penerimaan stok dihapus.']);
    }

    /** Saves an adjustment; `complete: false` keeps it as a draft without moving stock. */
    public function adjust(Request $request, StockAdjustmentService $adjustments): JsonResponse
    {
        $data = $this->adjustmentInput($request);
        $adjustment = DB::transaction(fn (): StockAdjustment => $this->finishAdjustment(
            $request,
            $adjustments,
            $adjustments->saveDraft($request->user(), $data),
        ));

        return $this->adjustmentResponse($adjustment, 201);
    }

    public function showAdjustment(Request $request, StockAdjustment $stockAdjustment): JsonResponse
    {
        $this->assertCreator($request, $stockAdjustment->created_by);
        $stockAdjustment->load(['location', 'creator']);
        $displayLines = StockAdjustmentItemResource::collection(
            $stockAdjustment->items()->with(['product', 'unit'])->orderBy('id')->get(),
        )->resolve($request);
        $stockAdjustment->load([
            'items' => fn ($items) => $items->orderBy('id'),
            'items.product' => fn ($product) => $product->stockPicker(),
        ]);

        return response()->json(['draft' => [
            'id' => $stockAdjustment->id, 'type' => 'adjustment', 'number' => $stockAdjustment->number,
            'status' => $stockAdjustment->status, 'status_label' => $stockAdjustment->status_label,
            'supplier_name' => null, 'notes' => $stockAdjustment->notes,
            'reason' => $stockAdjustment->reason, 'reason_label' => $stockAdjustment->reason_label,
            'adjusted_at' => $stockAdjustment->getLocalTime('adjusted_at', format: 'Y-m-d'),
            'adjusted_date_formatted' => $stockAdjustment->adjusted_date_formatted,
            'location_name' => $stockAdjustment->location?->name,
            'created_by' => $stockAdjustment->creator?->name,
            'created_at_label' => $stockAdjustment->created_at_label,
            'completed_at_label' => $stockAdjustment->completed_at_label,
            'lines' => $displayLines,
            'items' => $this->draftItems($request, $stockAdjustment->items->map(fn ($item): array => [
                'product' => $item->product, 'product_unit_id' => $item->product_unit_id,
                'quantity' => (float) $item->quantity, 'unit_cost' => null, 'new_quantity' => $item->target_quantity,
            ])->all()),
        ]]);
    }

    public function updateAdjustment(Request $request, StockAdjustment $stockAdjustment, StockAdjustmentService $adjustments): JsonResponse
    {
        $this->assertCreator($request, $stockAdjustment->created_by);
        $data = $this->adjustmentInput($request);
        $adjustment = DB::transaction(fn (): StockAdjustment => $this->finishAdjustment(
            $request,
            $adjustments,
            $adjustments->saveDraft($request->user(), $data, $stockAdjustment),
        ));

        return $this->adjustmentResponse($adjustment, 200);
    }

    public function deleteAdjustment(Request $request, StockAdjustment $stockAdjustment, StockAdjustmentService $adjustments): JsonResponse
    {
        $this->assertCreator($request, $stockAdjustment->created_by);
        $adjustments->deleteDraft($stockAdjustment);

        return response()->json(['message' => 'Draft penyesuaian stok dihapus.']);
    }

    private function forRequestHost(Request $request, ?string $url): ?string
    {
        if ($url === null) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);

        return is_string($path) && $path !== ''
            ? $request->getSchemeAndHttpHost().$path
            : $url;
    }

    private function assertCreator(Request $request, int|string|null $createdBy): void
    {
        abort_unless((int) $createdBy === (int) $request->user()->id, 404);
    }

    /**
     * Drafts may leave harga empty; completing requires every value. App
     * versions that predate the reason picker omit `reason`, so it defaults
     * to a supplier purchase.
     *
     * @return array{received_at: string, reason: string, supplier_name: string|null, notes: string|null, items: list<array{product_id: int, unit_id: int, quantity: float|int|string, unit_cost: float|int|string|null}>}
     */
    private function receivingInput(Request $request): array
    {
        $complete = $request->boolean('complete', true);
        $data = $request->validate([
            'complete' => ['sometimes', 'boolean'],
            'delivery_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'reason' => ['sometimes', 'string', Rule::in(StockReceiving::reasons())],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => $complete ? ['required', 'numeric', 'min:0'] : ['nullable', 'numeric', 'min:0'],
        ]);

        return [
            'received_at' => now()->toDateTimeString(),
            ...(array_key_exists('delivery_cost', $data) ? ['delivery_cost' => $data['delivery_cost'] ?? 0] : []),
            'reason' => $data['reason'] ?? StockReceiving::REASON_SUPPLIER_PURCHASE,
            'supplier_name' => $data['supplier_name'] ?? null,
            'notes' => $data['notes'] ?? null,
            'items' => collect($data['items'])->map(fn (array $item): array => [
                'product_id' => $item['product_id'], 'unit_id' => $item['product_unit_id'], 'quantity' => $item['quantity'],
                'unit_cost' => $item['unit_cost'] ?? null,
            ])->all(),
        ];
    }

    private function finishReceiving(Request $request, StockReceivingService $receivings, StockReceiving $receiving): StockReceiving
    {
        return $request->boolean('complete', true) ? $receivings->complete($request->user(), $receiving) : $receiving;
    }

    private function receivingResponse(StockReceiving $receiving, int $status): JsonResponse
    {
        $message = $receiving->isDraft() ? 'Draft penerimaan stok disimpan.' : 'Penerimaan stok berhasil disimpan.';

        return response()->json(['message' => $message, 'operation' => $this->receiving($receiving)], $status);
    }

    /**
     * Lines send the counted stock as `new_quantity`; app builds that predate it
     * send a signed `quantity` change, which may still be zero on a draft. The
     * date is a local calendar day and defaults to now when omitted.
     *
     * @return array{adjusted_at?: string, reason: string, notes?: string|null, items: list<array{product_id: int, product_unit_id: int, quantity?: float|int|string, new_quantity?: float|int|string}>}
     */
    private function adjustmentInput(Request $request): array
    {
        $complete = $request->boolean('complete', true);
        $today = Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d');
        $data = $request->validate([
            'complete' => ['sometimes', 'boolean'],
            'adjusted_at' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:'.$today],
            'reason' => ['required', Rule::in(StockAdjustment::reasons())],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.new_quantity' => ['sometimes', 'numeric', 'min:0'],
            'items.*.quantity' => $complete
                ? ['required_without:items.*.new_quantity', 'numeric', 'not_in:0']
                : ['required_without:items.*.new_quantity', 'numeric'],
        ], ['adjusted_at.before_or_equal' => 'Tanggal penyesuaian tidak boleh melewati hari ini.']);
        unset($data['complete']);
        if (isset($data['adjusted_at'])) {
            $data['adjusted_at'] = Timezone::localDayToUtcRange($data['adjusted_at'])[0]->toDateTimeString();
        }

        return $data;
    }

    private function finishAdjustment(Request $request, StockAdjustmentService $adjustments, StockAdjustment $adjustment): StockAdjustment
    {
        return $request->boolean('complete', true) ? $adjustments->complete($request->user(), $adjustment) : $adjustment;
    }

    private function adjustmentResponse(StockAdjustment $adjustment, int $status): JsonResponse
    {
        $message = $adjustment->isDraft() ? 'Draft penyesuaian stok disimpan.' : 'Penyesuaian stok berhasil disimpan.';

        return response()->json(['message' => $message, 'operation' => $this->adjustment($adjustment)], $status);
    }

    /**
     * Same shape as the picker, so a resumed draft line behaves like a fresh pick.
     *
     * @return array<string, mixed>
     */
    private function pickerProduct(Request $request, Product $product): array
    {
        return [
            ...InventoryProductResource::make($product)->resolve($request),
            'units' => $product->units->map(fn (ProductUnit $unit): array => [
                ...ProductUnitOptionResource::make($unit)->resolve($request),
                'barcodes' => $unit->barcodes->pluck('barcode')->values()->all(),
            ])->values()->all(),
            'image_key' => $product->image_key,
            'image_url' => $this->forRequestHost($request, $product->image_thumb_url),
        ];
    }

    /**
     * Lines whose product is no longer available are left out.
     *
     * @param  list<array{product: Product|null, product_unit_id: int, quantity: float, unit_cost: float|null, new_quantity?: float|null}>  $lines
     * @return list<array<string, mixed>>
     */
    private function draftItems(Request $request, array $lines): array
    {
        $products = new EloquentCollection(collect($lines)->pluck('product')->filter()->unique('id')->values()->all());
        $products->loadMissing(['units.barcodes' => fn ($barcodes) => $barcodes->where('is_active', true)->ordered()]);

        return collect($lines)
            ->filter(fn (array $line): bool => $line['product'] instanceof Product && $line['product']->units->isNotEmpty())
            ->map(fn (array $line): array => [
                'product' => $this->pickerProduct($request, $line['product']),
                'product_unit_id' => $line['product_unit_id'],
                'quantity' => $line['quantity'],
                'unit_cost' => $line['unit_cost'],
                ...(array_key_exists('new_quantity', $line) ? ['new_quantity' => $line['new_quantity']] : []),
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function receiving(StockReceiving $row): array
    {
        return [
            'id' => $row->id, 'type' => 'receiving', 'number' => $row->number, 'status' => $row->status,
            'status_label' => $row->status_label, 'reason_label' => $row->reason_label,
            'supplier_name' => $row->supplier_name, 'item_count' => $row->items_count ?? $row->items()->count(),
            'total_price' => $this->receivingTotal($row),
            'received_at' => $row->received_at->toIso8601String(),
            'received_at_display' => $row->getLocalTime('received_at', format: 'd/m/Y H:i'),
            'received_date_formatted' => $row->received_date_formatted,
            ...$this->listColumns($row),
        ];
    }

    /**
     * The columns every inventory operation list shows, in the web's format.
     *
     * @return array<string, mixed>
     */
    private function listColumns(StockReceiving|StockAdjustment $row): array
    {
        $row->loadMissing(['location', 'creator']);

        return [
            'location_name' => $row->location?->name,
            'location_code' => $row->location?->code,
            'created_by' => $row->creator?->name,
            'created_at' => $row->created_at->toIso8601String(),
            'created_date_formatted' => $row->created_date_formatted,
            'created_time_formatted' => $row->created_time_formatted,
        ];
    }

    private function receivingTotal(StockReceiving $row): ?float
    {
        $row->loadMissing('items:id,stock_receiving_id,quantity,unit_cost');
        if ($row->items->contains(fn ($item): bool => $item->unit_cost === null)) {
            return null;
        }

        return (float) $row->items->sum(
            fn ($item): float => (float) $item->quantity * (float) $item->unit_cost,
        );
    }

    /** @return array<string, mixed> */
    private function adjustment(StockAdjustment $row): array
    {
        return [
            'id' => $row->id, 'type' => 'adjustment', 'number' => $row->number, 'status' => $row->status,
            'status_label' => $row->status_label, 'reason_label' => $row->reason_label,
            'item_count' => $row->items_count ?? $row->items()->count(),
            'adjusted_date_formatted' => $row->adjusted_date_formatted,
            ...$this->listColumns($row),
        ];
    }
}
