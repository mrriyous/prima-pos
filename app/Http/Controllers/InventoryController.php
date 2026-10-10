<?php

namespace App\Http\Controllers;

use App\Http\Requests\InventoryIndexRequest;
use App\Http\Resources\InventoryBalanceResource;
use App\Http\Resources\InventoryProductResource;
use App\Http\Resources\InventoryTransactionResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\ProductCategoryOptionResource;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\SaleReturn;
use App\Models\Scopes\LocationScope;
use App\Models\StockOpnameLocation;
use App\Services\Inventory\InventoryExportService;
use App\Services\Inventory\InventoryOverviewService;
use App\Services\Inventory\InventoryService;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryOverviewService $overview,
        private readonly InventoryExportService $export,
        private readonly InventoryService $inventory,
    ) {}

    public function index(InventoryIndexRequest $request): Response
    {
        $filters = $request->filters();

        $paginator = InventoryBalance::query()
            ->listed($filters)
            ->with(['product.units' => fn ($units) => $units->active()->ordered()])
            ->paginate($request->perPage())
            ->withQueryString();

        return Inertia::render('inventory/Index', [
            'balances' => Paginated::make($paginator, InventoryBalanceResource::class),
            'filters' => [...$filters, 'per_page' => $request->perPage()],
            'stats' => $this->overview->stats(),
            'statusTabs' => $this->overview->statusTabs($filters['search'], $filters['category']),
            'categories' => ProductCategoryOptionResource::collection(ProductCategory::query()->active()->ordered()->get())->resolve(),
            'perPageOptions' => InventoryBalance::PER_PAGE_OPTIONS,
            'idleDays' => InventoryBalance::IDLE_DAYS,
        ]);
    }

    public function export(InventoryIndexRequest $request): StreamedResponse
    {
        return $this->export->download($request->filters());
    }

    public function movements(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:all,'.implode(',', array_keys(InventoryTransaction::FILTERS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $type = $filters['type'] ?? 'all';

        $paginator = InventoryTransaction::query()
            ->with([
                'lines.product',
                'lines.productUnit',
                'user',
                'reference' => fn (MorphTo $reference) => $reference->withTrashed()->morphWith([
                    SaleReturn::class => ['sale'],
                    StockOpnameLocation::class => ['stockOpname'],
                ]),
            ])
            ->search($filters['search'] ?? null)
            ->inFilter($type)
            ->localDateBetween('occurred_at', $filters['from'] ?? null, $filters['to'] ?? null)
            ->latest('occurred_at')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('inventory/Movements', [
            'movements' => Paginated::make($paginator, InventoryTransactionResource::class),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'type' => $type,
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
            ],
            'typeOptions' => InventoryTransaction::filterOptions(),
        ]);
    }

    public function searchProducts(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'location_id' => ['nullable', 'integer', Rule::in($request->user()->postableLocations()->modelKeys())],
            'ids' => ['nullable', 'array', 'max:200'],
            'ids.*' => ['integer'],
        ]);

        $term = trim((string) ($data['q'] ?? ''));
        $ids = $data['ids'] ?? [];
        $query = Product::query()->stockPicker();
        if (isset($data['location_id'])) {
            $stockLocationId = $this->inventory->locationFor((int) $data['location_id'])->id;
            $query->with(['inventoryBalance' => fn ($balance) => $balance->withoutGlobalScope(LocationScope::class)->where('inventory_location_id', $stockLocationId)]);
        }
        $products = match (true) {
            $ids !== [] => $query->whereKey($ids)->get(),
            $term !== '' => $query->search($term)->limit(8)->get(),
            default => [],
        };

        return response()->json(['data' => InventoryProductResource::collection($products)->resolve($request)]);
    }
}
