<?php

namespace App\Http\Controllers;

use App\Facades\Timezone;
use App\Http\Requests\StockReceiving\StoreStockReceivingRequest;
use App\Http\Requests\StockReceiving\UpdateStockReceivingRequest;
use App\Models\InventoryLocation;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Services\StockReceivingService;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockReceivingController extends Controller
{
    public function __construct(private readonly StockReceivingService $receivings) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,draft,completed'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $status = $filters['status'] ?? 'all';
        $location = InventoryLocation::query()->where('is_default', true)->first();

        $query = StockReceiving::query()
            ->with(['creator'])
            ->withCount('items')
            ->latest('received_at')
            ->latest('id');

        $query->when($filters['search'] ?? null, function ($query, string $search): void {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($inner) use ($like): void {
                $inner->where('number', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhereHas('creator', fn ($user) => $user->where('name', 'like', $like))
                    ->orWhereHas('items.product', fn ($product) => $product
                        ->where('name', 'like', $like)
                        ->orWhere('sku', 'like', $like));
            });
        });

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $query->when($filters['from'] ?? null, function ($query, string $from): void {
            [$start] = Timezone::localDayToUtcRange($from);
            $query->where('received_at', '>=', $start);
        });
        $query->when($filters['to'] ?? null, function ($query, string $to): void {
            [, $end] = Timezone::localDayToUtcRange($to);
            $query->where('received_at', '<=', $end);
        });

        $paginator = $query->paginate(15)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (StockReceiving $receiving): array => $this->presentListRow($receiving, $location));

        return Inertia::render('stock-receivings/Index', [
            'receivings' => [
                'data' => $rows,
                'links' => $paginator->linkCollection(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'total' => $paginator->total(),
            ],
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $status,
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
            'can' => [
                'create' => $request->user()?->can(Access::CREATE_STOCK_RECEIVING) ?? false,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('stock-receivings/Form', [
            'receiving' => null,
            'reasonOptions' => $this->reasonOptions(),
            'defaultLocation' => $this->defaultLocationPayload(),
            'defaults' => [
                'received_at' => Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d'),
            ],
            'can' => [
                'complete' => $request->user()?->can(Access::COMPLETE_STOCK_RECEIVING) ?? false,
            ],
        ]);
    }

    public function store(StoreStockReceivingRequest $request): RedirectResponse
    {
        $receiving = $this->receivings->createDraft($request->user(), $this->payload($request->validated()));

        if ($request->boolean('complete')) {
            return $this->completeAndRedirect($request, $receiving);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft penerimaan stok disimpan.']);

        return to_route('stock-receivings.edit', $receiving);
    }

    public function edit(Request $request, StockReceiving $stockReceiving): Response|RedirectResponse
    {
        if (! $stockReceiving->isDraft()) {
            return to_route('stock-receivings.show', $stockReceiving);
        }

        $stockReceiving->load(['items.product.units', 'items.unit', 'creator']);

        return Inertia::render('stock-receivings/Form', [
            'receiving' => $this->presentDetail($stockReceiving),
            'reasonOptions' => $this->reasonOptions(),
            'defaultLocation' => $this->defaultLocationPayload(),
            'defaults' => null,
            'can' => [
                'complete' => $request->user()?->can(Access::COMPLETE_STOCK_RECEIVING) ?? false,
            ],
        ]);
    }

    public function update(UpdateStockReceivingRequest $request, StockReceiving $stockReceiving): RedirectResponse
    {
        $receiving = $this->receivings->updateDraft($stockReceiving, $this->payload($request->validated()));

        if ($request->boolean('complete')) {
            return $this->completeAndRedirect($request, $receiving);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft penerimaan stok diperbarui.']);

        return to_route('stock-receivings.edit', $receiving);
    }

    public function show(Request $request, StockReceiving $stockReceiving): Response
    {
        $stockReceiving->load([
            'items.product.units',
            'items.unit',
            'creator',
            'completedBy',
            'inventoryTransactions.lines',
        ]);

        return Inertia::render('stock-receivings/Show', [
            'receiving' => $this->presentDetail($stockReceiving),
            'can' => [
                'edit' => $stockReceiving->isDraft() && ($request->user()?->can(Access::CREATE_STOCK_RECEIVING) ?? false),
                'delete' => $stockReceiving->isDraft() && ($request->user()?->can(Access::CREATE_STOCK_RECEIVING) ?? false),
            ],
        ]);
    }

    public function complete(Request $request, StockReceiving $stockReceiving): RedirectResponse
    {
        abort_unless($request->user()?->can(Access::COMPLETE_STOCK_RECEIVING), 403);

        $receiving = $this->receivings->complete($request->user(), $stockReceiving);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penerimaan berhasil diselesaikan']);

        return to_route('stock-receivings.show', $receiving);
    }

    public function destroy(Request $request, StockReceiving $stockReceiving): RedirectResponse
    {
        abort_unless($request->user()?->can(Access::CREATE_STOCK_RECEIVING), 403);
        $this->receivings->deleteDraft($stockReceiving);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft penerimaan dihapus.']);

        return to_route('stock-receivings.index');
    }

    public function searchProducts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $query = trim((string) ($data['q'] ?? ''));
        if ($query === '') {
            return response()->json(['data' => []]);
        }

        $like = '%'.addcslashes($query, '%_\\').'%';
        $products = Product::query()
            ->with([
                'inventoryBalances',
                'units' => fn ($units) => $units
                    ->where('is_active', true)
                    ->orderByDesc('is_base_unit')
                    ->orderBy('conversion_quantity')
                    ->orderBy('name'),
            ])
            ->where('is_active', true)
            ->where(function ($inner) use ($like): void {
                $inner->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhere('barcode', 'like', $like)
                    ->orWhereHas('barcodes', fn ($barcodes) => $barcodes->where('barcode', 'like', $like));
            })
            ->orderBy('name')
            ->limit(12)
            ->get()
            ->map(fn (Product $product): array => $this->presentProduct($product));

        return response()->json(['data' => $products]);
    }

    private function completeAndRedirect(Request $request, StockReceiving $receiving): RedirectResponse
    {
        abort_unless($request->user()?->can(Access::COMPLETE_STOCK_RECEIVING), 403);
        $completed = $this->receivings->complete($request->user(), $receiving);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Penerimaan berhasil diselesaikan']);

        return to_route('stock-receivings.show', $completed);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{received_at: string, reason: string, notes: ?string, items: list<array<string, mixed>>}
     */
    private function payload(array $validated): array
    {
        [$start] = Timezone::localDayToUtcRange($validated['received_at']);

        return [
            'received_at' => $start->toDateTimeString(),
            'reason' => $validated['reason'],
            'notes' => $validated['notes'] ?? null,
            'items' => $validated['items'],
        ];
    }

    /** @return array<string, mixed> */
    private function presentListRow(StockReceiving $receiving, ?InventoryLocation $location): array
    {
        $offset = Timezone::getCurrentBusinessTimeoffset();

        return [
            'id' => $receiving->id,
            'number' => $receiving->number,
            'received_at' => Timezone::convertToLocalTime($receiving->received_at, $offset, 'd/m/Y'),
            'received_at_raw' => Timezone::convertToLocalTime($receiving->received_at, $offset, 'Y-m-d'),
            'branch' => $location?->name ?? 'Toko utama',
            'reason' => $receiving->reason,
            'reason_label' => StockReceiving::reasonLabel($receiving->reason),
            'items_count' => (int) $receiving->items_count,
            'status' => $receiving->status,
            'status_label' => StockReceiving::statusLabel($receiving->status),
            'created_by' => $receiving->creator?->name ?? '—',
        ];
    }

    /** @return array<string, mixed> */
    private function presentDetail(StockReceiving $receiving): array
    {
        $offset = Timezone::getCurrentBusinessTimeoffset();
        $location = InventoryLocation::query()->where('is_default', true)->first();

        return [
            'id' => $receiving->id,
            'number' => $receiving->number,
            'received_at' => Timezone::convertToLocalTime($receiving->received_at, $offset, 'Y-m-d'),
            'received_at_display' => Timezone::convertToLocalTime($receiving->received_at, $offset, 'd/m/Y'),
            'branch' => $location?->name ?? 'Toko utama',
            'reason' => $receiving->reason,
            'reason_label' => StockReceiving::reasonLabel($receiving->reason),
            'notes' => $receiving->notes,
            'status' => $receiving->status,
            'status_label' => StockReceiving::statusLabel($receiving->status),
            'created_by' => $receiving->creator?->name ?? '—',
            'completed_by' => $receiving->completedBy?->name,
            'completed_at' => $receiving->completed_at
                ? Timezone::convertToLocalTime($receiving->completed_at, $offset, 'd/m/Y H:i')
                : null,
            'items' => $receiving->items->map(fn (StockReceivingItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name ?? 'Produk dihapus',
                'sku' => $item->product?->sku,
                'base_unit' => $item->product?->unit ?? '',
                'unit_id' => $item->unit_id,
                'unit_name' => $item->unit?->name ?? '—',
                'unit_abbreviation' => $item->unit?->abbreviation ?? '',
                'conversion_quantity' => (float) ($item->unit?->conversion_quantity ?? 1),
                'quantity' => (float) $item->quantity,
                'base_quantity' => (float) $item->base_quantity,
                'old_stock' => $item->old_stock !== null ? (float) $item->old_stock : null,
                'new_stock' => $item->new_stock !== null ? (float) $item->new_stock : null,
                'unit_cost' => $item->unit_cost !== null ? (float) $item->unit_cost : null,
                'notes' => $item->notes,
                'units' => $item->product?->units
                    ? $item->product->units->where('is_active', true)->values()->map(fn (ProductUnit $unit): array => [
                        'id' => $unit->id,
                        'name' => $unit->name,
                        'abbreviation' => $unit->abbreviation,
                        'conversion_quantity' => (float) $unit->conversion_quantity,
                        'is_base_unit' => $unit->is_base_unit,
                        'is_default_purchase_unit' => $unit->is_default_purchase_unit,
                        'is_default_sale_unit' => $unit->is_default_sale_unit,
                    ])->all()
                    : ($item->unit ? [[
                        'id' => $item->unit->id,
                        'name' => $item->unit->name,
                        'abbreviation' => $item->unit->abbreviation,
                        'conversion_quantity' => (float) $item->unit->conversion_quantity,
                        'is_base_unit' => $item->unit->is_base_unit,
                        'is_default_purchase_unit' => $item->unit->is_default_purchase_unit,
                        'is_default_sale_unit' => $item->unit->is_default_sale_unit,
                    ]] : []),
            ])->values(),
            'movements' => $receiving->relationLoaded('inventoryTransactions')
                ? $receiving->inventoryTransactions->map(fn (InventoryTransaction $transaction): array => [
                    'id' => $transaction->id,
                    'number' => $transaction->transaction_number,
                    'type' => $transaction->type,
                    'occurred_at' => Timezone::convertToLocalTime($transaction->occurred_at, $offset, 'd/m/Y H:i'),
                ])->values()
                : [],
        ];
    }

    /** @return array<string, mixed> */
    private function presentProduct(Product $product): array
    {
        $balance = $product->inventoryBalances->first();
        $stock = (float) ($balance?->quantity ?? 0);

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'unit' => $product->unit,
            'stock' => $stock,
            'average_cost' => (float) ($balance?->average_cost ?? $product->cost_price),
            'minimum_stock' => (float) $product->minimum_stock,
            'is_low_stock' => $stock <= (float) $product->minimum_stock,
            'units' => $product->units->map(fn (ProductUnit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'abbreviation' => $unit->abbreviation,
                'conversion_quantity' => (float) $unit->conversion_quantity,
                'is_base_unit' => $unit->is_base_unit,
                'is_default_purchase_unit' => $unit->is_default_purchase_unit,
                'is_default_sale_unit' => $unit->is_default_sale_unit,
            ])->values(),
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function reasonOptions(): array
    {
        return collect(StockReceiving::reasons())
            ->map(fn (string $reason): array => [
                'value' => $reason,
                'label' => StockReceiving::reasonLabel($reason),
            ])
            ->values()
            ->all();
    }

    /** @return array{name: string} */
    private function defaultLocationPayload(): array
    {
        $location = InventoryLocation::query()->where('is_default', true)->first();

        return ['name' => $location?->name ?? 'Toko utama'];
    }
}
