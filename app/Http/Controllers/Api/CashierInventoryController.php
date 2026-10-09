<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\InventoryProductResource;
use App\Http\Resources\ProductUnitOptionResource;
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
                ->withCount('items')->latest()->paginate(20),
            'adjustment' => StockAdjustment::query()
                ->where('created_by', $userId)
                ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                    ->where('number', 'like', $like)
                    ->orWhere('reason', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereHas('items.product', fn ($product) => $product->where('name', 'like', $like)->orWhere('sku', 'like', $like))))
                ->withCount('items')->latest()->paginate(20),
        };

        $operations = $rows->getCollection()->map(fn ($row): array => match ($type) {
            'receiving' => [
                'id' => $row->id, 'type' => 'receiving', 'number' => $row->number, 'status' => $row->status,
                'status_label' => $row->status_label, 'reason_label' => $row->supplier_name ?: $row->reason_label,
                'item_count' => $row->items_count, 'created_at' => $row->created_at->toIso8601String(),
            ],
            'adjustment' => [
                'id' => $row->id, 'type' => 'adjustment', 'number' => $row->number, 'status' => $row->status,
                'status_label' => $row->status_label, 'reason_label' => StockAdjustment::reasonLabel($row->reason),
                'item_count' => $row->items_count, 'created_at' => $row->created_at->toIso8601String(),
            ],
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
        $stockReceiving->load([
            'items' => fn ($items) => $items->orderBy('id'),
            'items.product' => fn ($product) => $product->stockPicker(),
        ]);

        return response()->json(['draft' => [
            'id' => $stockReceiving->id, 'type' => 'receiving', 'number' => $stockReceiving->number,
            'status' => $stockReceiving->status, 'supplier_name' => $stockReceiving->supplier_name,
            'notes' => $stockReceiving->notes, 'reason' => null,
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
        $stockAdjustment->load([
            'items' => fn ($items) => $items->orderBy('id'),
            'items.product' => fn ($product) => $product->stockPicker(),
        ]);

        return response()->json(['draft' => [
            'id' => $stockAdjustment->id, 'type' => 'adjustment', 'number' => $stockAdjustment->number,
            'status' => $stockAdjustment->status, 'supplier_name' => null,
            'notes' => $stockAdjustment->notes, 'reason' => $stockAdjustment->reason,
            'items' => $this->draftItems($request, $stockAdjustment->items->map(fn ($item): array => [
                'product' => $item->product, 'product_unit_id' => $item->product_unit_id,
                'quantity' => (float) $item->quantity, 'unit_cost' => null,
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
     * Drafts may leave harga empty; completing requires every value.
     *
     * @return array{received_at: string, reason: string, supplier_name: string|null, notes: string|null, items: list<array{product_id: int, unit_id: int, quantity: float|int|string, unit_cost: float|int|string|null}>}
     */
    private function receivingInput(Request $request): array
    {
        $complete = $request->boolean('complete', true);
        $data = $request->validate([
            'complete' => ['sometimes', 'boolean'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
            'items.*.unit_cost' => $complete ? ['required', 'numeric', 'gt:0'] : ['nullable', 'numeric', 'min:0'],
        ]);

        return [
            'received_at' => now()->toDateTimeString(),
            'reason' => StockReceiving::REASON_SUPPLIER_PURCHASE,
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
     * Draft lines may still have a zero quantity; completing rejects them.
     *
     * @return array{reason: string, notes?: string|null, items: list<array{product_id: int, product_unit_id: int, quantity: float|int|string}>}
     */
    private function adjustmentInput(Request $request): array
    {
        $complete = $request->boolean('complete', true);

        return $request->validate([
            'complete' => ['sometimes', 'boolean'],
            'reason' => ['required', Rule::in(StockAdjustment::reasons())],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.product_unit_id' => ['required', 'integer'],
            'items.*.quantity' => $complete ? ['required', 'numeric', 'not_in:0'] : ['required', 'numeric'],
        ]);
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
     * @param  list<array{product: Product|null, product_unit_id: int, quantity: float, unit_cost: float|null}>  $lines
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
            ])
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function receiving(StockReceiving $row): array
    {
        return ['id' => $row->id, 'type' => 'receiving', 'number' => $row->number, 'status' => $row->status, 'status_label' => $row->status_label, 'reason_label' => $row->supplier_name ?: $row->reason_label, 'item_count' => $row->items()->count(), 'created_at' => $row->created_at->toIso8601String()];
    }

    /** @return array<string, mixed> */
    private function adjustment(StockAdjustment $row): array
    {
        return ['id' => $row->id, 'type' => 'adjustment', 'number' => $row->number, 'status' => $row->status, 'status_label' => $row->status_label, 'reason_label' => StockAdjustment::reasonLabel($row->reason), 'item_count' => $row->items()->count(), 'created_at' => $row->created_at->toIso8601String()];
    }
}
