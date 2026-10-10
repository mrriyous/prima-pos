<?php

namespace App\Http\Controllers;

use App\Facades\Timezone;
use App\Http\Requests\StockReceiving\SaveStockReceivingRequest;
use App\Http\Resources\InventoryProductResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\StockReceivingDetailResource;
use App\Http\Resources\StockReceivingListResource;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\StockReceivingService;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockReceivingController extends Controller
{
    private const DETAIL_RELATIONS = ['location', 'creator', 'completedBy', 'items.product.units', 'items.unit'];

    public function __construct(
        private readonly StockReceivingService $receivings,
        private readonly InventoryService $inventory,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,draft,completed'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $status = $filters['status'] ?? 'all';

        $paginator = StockReceiving::query()
            ->with(['creator', 'location'])
            ->withCount('items')
            ->search($filters['search'] ?? null)
            ->withStatus($status)
            ->localDateBetween('received_at', $filters['from'] ?? null, $filters['to'] ?? null)
            ->latest('received_at')
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('stock-receivings/Index', [
            'receivings' => Paginated::make($paginator, StockReceivingListResource::class),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $status,
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
            'can' => [
                'create' => $request->user()->can(Access::CREATE_STOCK_RECEIVING),
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('stock-receivings/Form', [
            'receiving' => null,
            'reasonOptions' => StockReceiving::reasonOptions(),
            'defaultLocation' => ['name' => $this->inventory->defaultLocation()->name],
            'defaults' => [
                'received_at' => Timezone::convertToLocalTime(now(), Timezone::getCurrentBusinessTimeoffset(), 'Y-m-d'),
            ],
            'can' => [
                'complete' => $request->user()->can(Access::COMPLETE_STOCK_RECEIVING),
            ],
        ]);
    }

    public function store(SaveStockReceivingRequest $request): RedirectResponse
    {
        $receiving = $this->receivings->createDraft($request->user(), $request->receivingData());

        if ($request->boolean('complete')) {
            return $this->completeAndRedirect($request, $receiving);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft Stock Receiving disimpan.']);

        return to_route('stock-receivings.edit', $receiving);
    }

    public function edit(Request $request, StockReceiving $stockReceiving): Response|RedirectResponse
    {
        if (! $stockReceiving->isDraft()) {
            return to_route('stock-receivings.show', $stockReceiving);
        }

        $stockReceiving->load(self::DETAIL_RELATIONS);

        return Inertia::render('stock-receivings/Form', [
            'receiving' => StockReceivingDetailResource::make($stockReceiving)->resolve($request),
            'reasonOptions' => StockReceiving::reasonOptions(),
            'defaultLocation' => ['name' => $this->inventory->locationFor($stockReceiving->location_id)->name],
            'defaults' => null,
            'can' => [
                'complete' => $request->user()->can(Access::COMPLETE_STOCK_RECEIVING),
            ],
        ]);
    }

    public function update(SaveStockReceivingRequest $request, StockReceiving $stockReceiving): RedirectResponse
    {
        $receiving = $this->receivings->updateDraft($stockReceiving, $request->receivingData());

        if ($request->boolean('complete')) {
            return $this->completeAndRedirect($request, $receiving);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft Stock Receiving diperbarui.']);

        return to_route('stock-receivings.edit', $receiving);
    }

    public function show(Request $request, StockReceiving $stockReceiving): Response
    {
        $stockReceiving->load([...self::DETAIL_RELATIONS, 'inventoryTransactions']);
        $canEditDraft = $stockReceiving->isDraft() && $request->user()->can(Access::CREATE_STOCK_RECEIVING);

        return Inertia::render('stock-receivings/Show', [
            'receiving' => StockReceivingDetailResource::make($stockReceiving)->resolve($request),
            'can' => [
                'edit' => $canEditDraft,
                'delete' => $canEditDraft,
            ],
        ]);
    }

    public function complete(Request $request, StockReceiving $stockReceiving): RedirectResponse
    {
        abort_unless($request->user()->can(Access::COMPLETE_STOCK_RECEIVING), 403);

        $receiving = $this->receivings->complete($request->user(), $stockReceiving);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stock Receiving berhasil diselesaikan']);

        return to_route('stock-receivings.show', $receiving);
    }

    public function destroy(Request $request, StockReceiving $stockReceiving): RedirectResponse
    {
        abort_unless($request->user()->can(Access::CREATE_STOCK_RECEIVING), 403);
        $this->receivings->deleteDraft($stockReceiving);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Draft penerimaan dihapus.']);

        return to_route('stock-receivings.index');
    }

    public function searchProducts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $term = trim((string) ($data['q'] ?? ''));
        $products = $term === '' ? [] : Product::query()->stockPicker()->search($term)->limit(12)->get();

        return response()->json(['data' => InventoryProductResource::collection($products)->resolve($request)]);
    }

    private function completeAndRedirect(Request $request, StockReceiving $receiving): RedirectResponse
    {
        abort_unless($request->user()->can(Access::COMPLETE_STOCK_RECEIVING), 403);
        $completed = $this->receivings->complete($request->user(), $receiving);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stock Receiving berhasil diselesaikan']);

        return to_route('stock-receivings.show', $completed);
    }
}
