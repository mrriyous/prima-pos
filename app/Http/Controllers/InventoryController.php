<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdjustStockRequest;
use App\Http\Requests\InventoryIndexRequest;
use App\Http\Requests\IssueStockRequest;
use App\Http\Resources\InventoryBalanceResource;
use App\Http\Resources\InventoryProductResource;
use App\Http\Resources\InventoryTransactionResource;
use App\Http\Resources\Paginated;
use App\Http\Resources\ProductCategoryOptionResource;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Services\Inventory\InventoryExportService;
use App\Services\Inventory\InventoryOverviewService;
use App\Services\Inventory\InventoryService;
use App\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryController extends Controller
{
    public function __construct(
        private readonly InventoryService $inventory,
        private readonly InventoryOverviewService $overview,
        private readonly InventoryExportService $export,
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
            'can' => [
                'create_receiving' => $request->user()->can(Access::CREATE_STOCK_RECEIVING),
            ],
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
            'type' => ['nullable', 'in:all,receipt,issue,count,sale,sale_return,opening'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $type = $filters['type'] ?? 'all';

        $paginator = InventoryTransaction::query()
            ->with(['lines.product', 'lines.productUnit', 'user'])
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
        ]);

        $term = trim((string) ($data['q'] ?? ''));
        $products = $term === '' ? [] : Product::query()->stockPicker()->search($term)->limit(8)->get();

        return response()->json(['data' => InventoryProductResource::collection($products)->resolve($request)]);
    }

    public function issue(IssueStockRequest $request): RedirectResponse
    {
        $unit = ProductUnit::query()->with('product')->available()->findOrFail($request->integer('product_unit_id'));
        $this->inventory->issue(
            $request->user(),
            $unit->product,
            $unit,
            (float) $request->validated('quantity'),
            'stock_issue',
            $request->validated('notes'),
            quantityErrorKey: 'quantity',
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stok keluar berhasil dicatat.']);

        return to_route('inventory.index');
    }

    public function adjust(AdjustStockRequest $request): RedirectResponse
    {
        $product = Product::query()->active()->findOrFail($request->integer('product_id'));
        $this->inventory->adjustToCount(
            $request->user(),
            $product,
            (float) $request->validated('counted_quantity'),
            (string) $request->validated('reason'),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stok berhasil disesuaikan dengan hasil hitung fisik.']);

        return to_route('inventory.index');
    }
}
