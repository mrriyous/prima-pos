<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdjustStockRequest;
use App\Http\Requests\IssueStockRequest;
use App\Http\Resources\InventoryBalanceResource;
use App\Http\Resources\InventoryProductResource;
use App\Http\Resources\InventoryTransactionResource;
use App\Http\Resources\Paginated;
use App\Models\InventoryBalance;
use App\Models\InventoryTransaction;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function __construct(private readonly InventoryService $inventory) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'stock' => ['nullable', 'in:all,low,out'],
        ]);
        $stockFilter = $filters['stock'] ?? 'all';

        $paginator = InventoryBalance::query()
            ->with(['location', 'product.units' => fn ($units) => $units->active()->ordered()])
            ->forProducts($filters['search'] ?? null)
            ->withStockStatus($stockFilter)
            ->orderByProductName()
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('inventory/Index', [
            'balances' => Paginated::make($paginator, InventoryBalanceResource::class),
            'filters' => [
                'search' => $filters['search'] ?? '',
                'stock' => $stockFilter,
            ],
            'stats' => [
                'product_count' => InventoryBalance::query()->count(),
                'total_value' => (float) InventoryBalance::query()->sum('stock_value'),
                'low_stock_count' => InventoryBalance::query()->needsRestock()->count(),
            ],
        ]);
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
